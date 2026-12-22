<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Enums\HeartbeatScenario;
use App\Enums\SentryScenario;
use App\Http\Application;
use App\Http\Middleware\CsrfProtectionMiddleware;
use App\Http\Middleware\ErrorHandlerMiddleware;
use App\Http\Middleware\RateLimiterMiddleware;
use App\Http\Middleware\RequestIdMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Pipeline;
use App\Http\Request;
use App\Http\Requests\AiFailoverRequest;
use App\Http\Requests\AiModelSwapRequest;
use App\Http\Requests\HeartbeatFailRequest;
use App\Http\Requests\HeartbeatRecoverRequest;
use App\Http\Requests\RequestValidator;
use App\Http\Requests\ResetSimulationRequest;
use App\Http\Requests\SentryTriggerRequest;
use App\Http\Responses\Response;
use App\Http\Responses\ViewRenderer;
use App\Http\Router;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteConnection;
use App\Repositories\Sqlite\SqliteRateLimitRepository;
use App\Security\CsrfTokenManager;
use App\Security\PiiRedactor;
use App\Security\SessionManager;
use App\Support\Clock;
use App\Support\Config;
use App\Support\StructuredLogger;
use PDO;
use Tests\TestCase;

final class CsrfAndRateLimiterTest extends TestCase
{
    private string $tempLogPath = '';

    protected function setUp(): void
    {
        $this->tempLogPath = sys_get_temp_dir() . '/dsrpt_p4_csrf_' . bin2hex(random_bytes(8)) . '.log';
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempLogPath)) {
            unlink($this->tempLogPath);
        }
    }

    public function testCsrfAndFetchMetadataProtectMutatingRoutes(): void
    {
        [$app, $csrf] = $this->buildHarness(40);
        $validToken = $csrf->token();
        $jsonHeaders = ['Content-Type' => 'application/json'];

        $noToken = $app->handle(Request::fake('POST', '/api/simulations/heartbeat/fail', $jsonHeaders, '{"scenario":"timeout_partial"}'));
        $this->assertSame(403, $noToken->status);

        $badToken = $app->handle(Request::fake('POST', '/api/simulations/heartbeat/fail', $jsonHeaders + ['X-CSRF-Token' => str_repeat('a', 64)], '{"scenario":"timeout_partial"}'));
        $this->assertSame(403, $badToken->status);

        $crossSite = $app->handle(Request::fake('POST', '/api/simulations/heartbeat/fail', $jsonHeaders + [
            'X-CSRF-Token' => $validToken,
            'Sec-Fetch-Site' => 'cross-site',
        ], '{"scenario":"timeout_partial"}'));
        $this->assertSame(403, $crossSite->status);

        $foreignOrigin = $app->handle(Request::fake('POST', '/api/simulations/heartbeat/fail', $jsonHeaders + [
            'X-CSRF-Token' => $validToken,
            'Sec-Fetch-Site' => 'same-origin',
            'Origin' => 'https://attacker.example',
        ], '{"scenario":"timeout_partial"}'));
        $this->assertSame(403, $foreignOrigin->status);

        $ok = $app->handle(Request::fake('POST', '/api/simulations/heartbeat/fail', $jsonHeaders + [
            'X-CSRF-Token' => $validToken,
            'Sec-Fetch-Site' => 'same-origin',
            'Origin' => 'http://127.0.0.1:8080',
        ], '{"scenario":"timeout_partial"}'));
        $this->assertSame(200, $ok->status);
    }

    public function testRequestValidatorEnforcesContentTypeSizeJsonAndStrictAllowlists(): void
    {
        [$app, $csrf] = $this->buildHarness(40);
        $auth = ['X-CSRF-Token' => $csrf->token()];
        $jsonAuth = $auth + ['Content-Type' => 'application/json'];

        $wrongType = $app->handle(Request::fake('POST', '/api/simulations/heartbeat/fail', $auth + ['Content-Type' => 'text/plain'], '{}'));
        $this->assertSame(415, $wrongType->status);

        $tooLarge = $app->handle(Request::fake('POST', '/api/simulations/heartbeat/fail', $jsonAuth, str_repeat('a', 17000)));
        $this->assertSame(413, $tooLarge->status);

        $malformed = $app->handle(Request::fake('POST', '/api/simulations/heartbeat/fail', $jsonAuth, '{broken'));
        $this->assertSame(400, $malformed->status);

        $unknownKey = $app->handle(Request::fake('POST', '/api/simulations/heartbeat/fail', $jsonAuth, '{"scenario":"timeout_partial","admin":true}'));
        $this->assertSame(422, $unknownKey->status);

        $escapedNull = $app->handle(Request::fake('POST', '/api/simulations/heartbeat/fail', $jsonAuth, '{"scenario":"timeout_partial\u0000"}'));
        $this->assertSame(400, $escapedNull->status);

        $badCl = $app->handle(Request::fake('POST', '/api/simulations/reset', $jsonAuth + ['Content-Length' => '-5'], '{}'));
        $this->assertSame(400, $badCl->status);

        $resetWithKey = $app->handle(Request::fake('POST', '/api/simulations/reset', $jsonAuth, '{"force":true}'));
        $this->assertSame(422, $resetWithKey->status);

        $resetOk = $app->handle(Request::fake('POST', '/api/simulations/reset', $jsonAuth, '{}'));
        $this->assertSame(200, $resetOk->status);
    }

    public function testTypedRequestDtosValidateDomainEnumsAndConfigAllowlists(): void
    {
        $config = Config::fromDirectory(dirname(__DIR__, 2) . '/config');
        $validator = new RequestValidator($config);
        $hdr = ['Content-Type' => 'application/json'];

        $hbFail = HeartbeatFailRequest::fromRequest(Request::fake('POST', '/x', $hdr, '{"scenario":"missed_heartbeat"}'), $validator);
        $this->assertSame(HeartbeatScenario::MissedHeartbeat, $hbFail->scenario);

        $hbRec = HeartbeatRecoverRequest::fromRequest(Request::fake('POST', '/x', $hdr, '{"service_slug":"master-papers-sheet"}'), $validator);
        $this->assertSame('master-papers-sheet', $hbRec->serviceSlug);

        $sentry = SentryTriggerRequest::fromRequest(Request::fake('POST', '/x', $hdr, '{"scenario":"ojs_reviewer_crash"}'), $validator);
        $this->assertSame(SentryScenario::OjsReviewerCrash, $sentry->scenario);

        $aiFail = AiFailoverRequest::fromRequest(Request::fake('POST', '/x', $hdr, '{"tool_id":"netlify-paper-check"}'), $validator, $config);
        $this->assertSame('netlify-paper-check', $aiFail->toolId);

        $aiSwap = AiModelSwapRequest::fromRequest(Request::fake('POST', '/x', $hdr, '{"model_id":"gpt-4.1-eu"}'), $validator, $config);
        $this->assertSame('gpt-4.1-eu', $aiSwap->modelId);
    }

    public function testRateLimiterReturns429WithRetryAfterAndNeverStoresRawClientIp(): void
    {
        [$app, , $conn] = $this->buildHarness(2);
        $probeIp = '198.51.100.42';

        $r1 = $app->handle(Request::fake('GET', '/health')->withNetworkContext($probeIp, false, '127.0.0.1:8080'));
        $r2 = $app->handle(Request::fake('GET', '/health')->withNetworkContext($probeIp, false, '127.0.0.1:8080'));
        $r3 = $app->handle(Request::fake('GET', '/health')->withNetworkContext($probeIp, false, '127.0.0.1:8080'));

        $this->assertSame(200, $r1->status);
        $this->assertSame('1', $r1->header('X-RateLimit-Remaining'));
        $this->assertSame(200, $r2->status);
        $this->assertSame(429, $r3->status);
        $this->assertNotNull($r3->header('Retry-After'));
        $this->assertNotNull($r3->header('Content-Security-Policy'));

        $stmt = $conn->pdo()->query('SELECT bucket_key FROM rate_limits');
        if ($stmt === false) {
            $this->fail('Failed to query rate_limits table.');
        }
        $keys = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $this->assertCount(1, $keys);
        $storedKey = is_string($keys[0] ?? null) ? $keys[0] : '';
        $this->assertStringNotContainsString($probeIp, $storedKey);
        $this->assertTrue(preg_match('/^[a-f0-9]{64}$/', $storedKey) === 1);
    }

    /**
     * @return array{0: Application, 1: CsrfTokenManager, 2: SqliteConnection}
     */
    private function buildHarness(int $limit): array
    {
        $root = dirname(__DIR__, 2);
        $config = $this->buildConfigWithLimit($root, $limit);
        $clock = Clock::fixed(1766323200, 'UTC');
        $conn = new SqliteConnection(':memory:');
        (new MigrationRunner($conn, $clock, $root . '/database/migrations'))->migrate();

        $sessions = new SessionManager($config, $clock, true);
        $csrf = new CsrfTokenManager($sessions);
        $validator = new RequestValidator($config);
        $logger = new StructuredLogger($this->tempLogPath, new PiiRedactor(), $clock);

        $pipeline = new Pipeline([
            new RequestIdMiddleware(),
            new SecurityHeadersMiddleware($config),
            new ErrorHandlerMiddleware($logger, new ViewRenderer($config->string('app.paths.views_path'))),
            new RateLimiterMiddleware(new SqliteRateLimitRepository($conn), $config, $clock),
            new CsrfProtectionMiddleware($sessions, $csrf),
        ]);

        $router = $this->buildRoutes($validator, $config);

        return [new Application($pipeline, $router, $config), $csrf, $conn];
    }

    private function buildConfigWithLimit(string $root, int $limit): Config
    {
        $base = Config::fromDirectory($root . '/config');
        /** @var array<string, mixed> $sec */
        $sec = $base->array('security');
        /** @var array<string, mixed> $rl */
        $rl = is_array($sec['rate_limit'] ?? null) ? $sec['rate_limit'] : [];
        $rl['buckets'] = [
            'web_read' => ['limit' => $limit, 'window_seconds' => 60],
            'health_read' => ['limit' => $limit, 'window_seconds' => 60],
            'api_read' => ['limit' => $limit, 'window_seconds' => 60],
            'api_write' => ['limit' => $limit, 'window_seconds' => 60],
            'api_reset' => ['limit' => $limit, 'window_seconds' => 60],
        ];
        $sec['rate_limit'] = $rl;

        /** @var array<string, mixed> $appCfg */
        $appCfg = $base->array('app');
        /** @var array<string, mixed> $svcCfg */
        $svcCfg = $base->array('services');
        /** @var array<string, mixed> $gwCfg */
        $gwCfg = $base->array('ai_gateway');

        return new Config(['app' => $appCfg, 'security' => $sec, 'services' => $svcCfg, 'ai_gateway' => $gwCfg]);
    }

    private function buildRoutes(RequestValidator $validator, Config $config): Router
    {
        $router = new Router();
        $router->get('/health', static fn (Request $req): Response => Response::json(['status' => 'ok']));
        $router->post('/api/simulations/heartbeat/fail', static function (Request $req) use ($validator): Response {
            $dto = HeartbeatFailRequest::fromRequest($req, $validator);
            return Response::json(['scenario' => $dto->scenario->value]);
        });
        $router->post('/api/simulations/reset', static function (Request $req) use ($validator, $config): Response {
            ResetSimulationRequest::fromRequest($req, $validator, $config);
            return Response::json(['reset' => true]);
        });

        return $router;
    }
}
