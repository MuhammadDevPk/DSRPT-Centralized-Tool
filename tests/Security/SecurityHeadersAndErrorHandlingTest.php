<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Exceptions\ValidationException;
use App\Http\Application;
use App\Http\Middleware\CsrfProtectionMiddleware;
use App\Http\Middleware\ErrorHandlerMiddleware;
use App\Http\Middleware\RateLimiterMiddleware;
use App\Http\Middleware\RequestIdMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Pipeline;
use App\Http\Request;
use App\Http\Responses\Response;
use App\Http\Responses\ViewRenderer;
use App\Http\Router;
use App\Http\StaticAssetResponder;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteConnection;
use App\Repositories\Sqlite\SqliteRateLimitRepository;
use App\Security\CsrfTokenManager;
use App\Security\PiiRedactor;
use App\Security\SessionManager;
use App\Support\Clock;
use App\Support\Config;
use App\Support\StructuredLogger;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;

final class SecurityHeadersAndErrorHandlingTest extends TestCase
{
    private string $tempLogPath = '';

    protected function setUp(): void
    {
        $this->tempLogPath = sys_get_temp_dir() . '/dsrpt_p4_hdr_' . bin2hex(random_bytes(8)) . '.log';
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempLogPath)) {
            unlink($this->tempLogPath);
        }
    }

    public function testHtmlAndJsonResponsesEmitAsvsL2HeadersAndUniqueCspNonces(): void
    {
        [$app] = $this->buildTestApp();
        $r1 = $app->handle(Request::fake('GET', '/'));
        $r2 = $app->handle(Request::fake('GET', '/'));

        $this->assertSame(200, $r1->status);
        $this->assertAsvsBaselineHeaders($r1, false);
        $csp1 = $r1->header('Content-Security-Policy') ?? '';
        $csp2 = $r2->header('Content-Security-Policy') ?? '';
        $this->assertStringContainsString("'nonce-", $csp1);
        $this->assertStringNotContainsString('unsafe-inline', $csp1);
        $this->assertStringNotContainsString('unsafe-eval', $csp1);
        $this->assertTrue($csp1 !== $csp2, 'Expected unique CSP nonce per request.');

        $https = $app->handle(Request::fake('GET', '/')->withNetworkContext('127.0.0.1', true, 'demo.dsrpt.eu'));
        $this->assertAsvsBaselineHeaders($https, true);
        $this->assertStringContainsString('upgrade-insecure-requests', $https->header('Content-Security-Policy') ?? '');

        $json = $app->handle(Request::fake('GET', '/health'));
        $this->assertSame(200, $json->status);
        $this->assertSame("default-src 'none'; frame-ancestors 'none'", $json->header('Content-Security-Policy'));
    }

    public function testErrorResponsesKeepSecurityHeadersAndNeverLeakInternals(): void
    {
        [$app, $csrf] = $this->buildTestApp();

        $notFound = $app->handle(Request::fake('GET', '/api/missing'));
        $this->assertSame(404, $notFound->status);
        $this->assertAsvsBaselineHeaders($notFound, false);

        $methodNotAllowed = $app->handle(Request::fake('DELETE', '/health', ['X-CSRF-Token' => $csrf->token()]));
        $this->assertSame(405, $methodNotAllowed->status);
        $this->assertSame('GET, HEAD', $methodNotAllowed->header('Allow'));
        $this->assertAsvsBaselineHeaders($methodNotAllowed, false);

        $validationErr = $app->handle(Request::fake('GET', '/api/fail-validation'));
        $this->assertSame(422, $validationErr->status);
        $this->assertStringContainsString('VALIDATION_FAILED', $validationErr->body);
        $this->assertAsvsBaselineHeaders($validationErr, false);

        $boom = $app->handle(Request::fake('GET', '/api/boom'));
        $this->assertSame(500, $boom->status);
        $this->assertAsvsBaselineHeaders($boom, false);
        $this->assertStringContainsString('INTERNAL_ERROR', $boom->body);
        $this->assertStringNotContainsString('SECRET_SQL_TRACE', $boom->body);
        $this->assertStringNotContainsString('.php', $boom->body);

        $head404 = $app->handle(Request::fake('HEAD', '/api/missing'));
        $this->assertSame(404, $head404->status);
        $this->assertSame('', $head404->body);
        $this->assertAsvsBaselineHeaders($head404, false);
    }

    public function testHttpsSessionInitLoggerFailureSafetyAndProductionHmacEnforcement(): void
    {
        $root = dirname(__DIR__, 2);
        $config = Config::fromDirectory($root . '/config');
        $clock = Clock::fixed(1766323200, 'UTC');

        // 1. Non-/health GET starts session using request isHttps flag
        $sessions = new SessionManager($config, $clock, true);
        $csrfMw = new CsrfProtectionMiddleware($sessions, new CsrfTokenManager($sessions));
        $csrfMw->handle(Request::fake('GET', '/')->withNetworkContext('127.0.0.1', true, 'demo.dsrpt.eu'), static fn (): Response => Response::html('ok'));
        $this->assertTrue((new ReflectionProperty($sessions, 'started'))->getValue($sessions) === true);

        // 2. Host & Response header CRLF sanitization
        $this->assertSame('localhost', Request::fake('GET', '/')->withNetworkContext('127.0.0.1', true, '..')->host);
        $this->assertSame('text/plainX-Injected: 1', Response::text('ok', 200, "text/plain\r\nX-Injected: 1")->header('Content-Type'));

        // 3. Production rejects placeholder RATE_LIMIT_HMAC_KEY
        /** @var array<string, mixed> $appCfg */
        $appCfg = $config->array('app');
        $appCfg['env'] = 'production';
        /** @var array<string, mixed> $secCfg */
        $secCfg = $config->array('security');
        $prodConfig = new Config(['app' => $appCfg, 'security' => $secCfg]);

        $conn = new SqliteConnection(':memory:');
        (new MigrationRunner($conn, $clock, $root . '/database/migrations'))->migrate();
        $rl = new RateLimiterMiddleware(new SqliteRateLimitRepository($conn), $prodConfig, $clock);
        $errMw = new ErrorHandlerMiddleware(
            new StructuredLogger('/dev/null/impossible/app.log', new PiiRedactor(), $clock),
            new ViewRenderer($config->string('app.paths.views_path')),
        );
        $res = $errMw->handle(Request::fake('GET', '/health'), static fn (Request $r): Response => $rl->handle($r, static fn (): Response => Response::json(['ok' => true])));
        $this->assertSame(500, $res->status);
    }

    public function testStaticAssetResponderBlocksTraversalAndUnsupportedExtensions(): void
    {
        $tmpDir = sys_get_temp_dir() . '/dsrpt_assets_' . bin2hex(random_bytes(6));
        mkdir($tmpDir . '/css', 0750, true);
        file_put_contents($tmpDir . '/css/app.css', 'body { color: #111; }');
        file_put_contents($tmpDir . '/css/secret.php', '<?php echo 1;');

        try {
            $responder = new StaticAssetResponder($tmpDir);
            $ok = $responder->tryRespond(Request::fake('GET', '/assets/css/app.css'));
            $this->assertNotNull($ok);
            $this->assertSame(200, $ok->status);
            $this->assertSame('nosniff', $ok->header('X-Content-Type-Options'));
            $this->assertNull($responder->tryRespond(Request::fake('GET', '/assets/css/secret.php')));
            $this->assertNull($responder->tryRespond(Request::fake('GET', '/assets/../../.env')));
        } finally {
            unlink($tmpDir . '/css/app.css');
            unlink($tmpDir . '/css/secret.php');
            rmdir($tmpDir . '/css');
            rmdir($tmpDir);
        }
    }

    private function assertAsvsBaselineHeaders(Response $response, bool $expectHsts): void
    {
        $this->assertNotNull($response->header('X-Request-Id'));
        $this->assertNotNull($response->header('Content-Security-Policy'));
        $this->assertSame('nosniff', $response->header('X-Content-Type-Options'));
        $this->assertSame('DENY', $response->header('X-Frame-Options'));
        $this->assertSame('no-referrer', $response->header('Referrer-Policy'));
        $this->assertSame('same-origin', $response->header('Cross-Origin-Opener-Policy'));
        $this->assertSame('same-origin', $response->header('Cross-Origin-Resource-Policy'));
        $this->assertSame('no-store, max-age=0', $response->header('Cache-Control'));

        if ($expectHsts) {
            $this->assertStringContainsString('max-age=31536000', $response->header('Strict-Transport-Security') ?? '');
        } else {
            $this->assertNull($response->header('Strict-Transport-Security'));
        }
    }

    /**
     * @return array{0: Application, 1: CsrfTokenManager}
     */
    private function buildTestApp(): array
    {
        $root = dirname(__DIR__, 2);
        $config = Config::fromDirectory($root . '/config');
        $clock = Clock::fixed(1766323200, 'UTC');
        $conn = new SqliteConnection(':memory:');
        (new MigrationRunner($conn, $clock, $root . '/database/migrations'))->migrate();

        $sessions = new SessionManager($config, $clock, true);
        $csrf = new CsrfTokenManager($sessions);
        $logger = new StructuredLogger($this->tempLogPath, new PiiRedactor(), $clock);
        $views = new ViewRenderer($config->string('app.paths.views_path'));

        $pipeline = new Pipeline([
            new RequestIdMiddleware(),
            new SecurityHeadersMiddleware($config),
            new ErrorHandlerMiddleware($logger, $views),
            new RateLimiterMiddleware(new SqliteRateLimitRepository($conn), $config, $clock),
            new CsrfProtectionMiddleware($sessions, $csrf),
        ]);

        $router = new Router();
        $router->get('/', static fn (Request $req): Response => Response::html('<h1>OK</h1>'));
        $router->get('/health', static fn (Request $req): Response => Response::json(['status' => 'ok']));
        $router->get('/api/fail-validation', static function (): Response {
            throw new ValidationException(['scenario' => ['Invalid']]);
        });
        $router->get('/api/boom', static function (): Response {
            throw new RuntimeException('SECRET_SQL_TRACE /var/www/app.php');
        });

        return [new Application($pipeline, $router, $config), $csrf];
    }
}
