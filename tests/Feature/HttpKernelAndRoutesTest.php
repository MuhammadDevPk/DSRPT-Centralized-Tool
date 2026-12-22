<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Application;
use App\Http\Request;
use App\Repositories\Sqlite\SqliteConnection;
use App\Support\Clock;
use App\Support\Config;
use App\Support\Json;
use PDO;
use Tests\TestCase;

final class HttpKernelAndRoutesTest extends TestCase
{
    private string $tempDbPath = '';

    private string $tempLogPath = '';

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(8));
        $this->tempDbPath = sys_get_temp_dir() . '/dsrpt_p8_http_' . $suffix . '.sqlite';
        $this->tempLogPath = sys_get_temp_dir() . '/dsrpt_p8_http_' . $suffix . '.log';
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempDbPath, $this->tempDbPath . '-wal', $this->tempDbPath . '-shm', $this->tempLogPath] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testHealthRouteIsCookieFreeAndEmitsAsvsL2Headers(): void
    {
        [$app, $conn] = $this->bootApp();

        $health = $app->handle($this->makeRequest('GET', '/health'));
        $this->assertSame(200, $health->status);
        $this->assertSame('nosniff', $health->header('X-Content-Type-Options'));
        $this->assertSame('DENY', $health->header('X-Frame-Options'));
        $this->assertNotNull($health->header('X-Request-Id'));
        $healthJson = Json::decodeObject($health->body);
        $this->assertKeySame($healthJson, 'status', 'ok');
        $this->assertKeySame($healthJson, 'storage', 'sqlite_wal');
        $this->assertKeySame($healthJson, 'privacy_mode', 'tier_0_1_only');
        $this->assertSame(0, $this->countDemoSessions($conn));

        $headHealth = $app->handle($this->makeRequest('HEAD', '/health'));
        $this->assertSame(200, $headHealth->status);
        $this->assertSame('', $headHealth->body);
    }

    public function testDashboardAndApiStateRoutesInitializeIsolatedSession(): void
    {
        [$app, $conn] = $this->bootApp();

        $home = $app->handle($this->makeHttpsGet('/'));
        $this->assertSame(200, $home->status);
        $this->assertHeaderContains($home->header('Content-Type'), 'text/html');
        $this->assertHeaderContains($home->header('Content-Security-Policy'), 'upgrade-insecure-requests');
        $this->assertNotNull($home->header('Strict-Transport-Security'));
        $this->assertTrue($this->extractCsrfToken($home->body) !== '');
        $this->assertSame(1, $this->countDemoSessions($conn));

        $apiState = $app->handle($this->makeRequest('GET', '/api/dashboard'));
        $this->assertSame(200, $apiState->status);
        $statePayload = Json::decodeObject($apiState->body);
        $this->assertKeySame($statePayload, 'ok', true);
        $dashboard = $statePayload['dashboard'] ?? null;
        if (!is_array($dashboard) || !is_array($dashboard['kpis'] ?? null)) {
            $this->fail('Expected dashboard snapshot with KPIs.');
        }
        $this->assertKeySame($dashboard['kpis'], 'healthy_services', 8);
        $this->assertKeySame($dashboard['kpis'], 'sara_interruptions', 0);
    }

    public function testRoutingErrorsAndSecurityGatesProtectAllMutatingEndpoints(): void
    {
        [$app] = $this->bootApp();
        $csrf = $this->extractCsrfToken($app->handle($this->makeRequest('GET', '/'))->body);

        $notFound = $app->handle($this->makeRequest('GET', '/api/does-not-exist'));
        $this->assertSame(404, $notFound->status);
        $this->assertSame('DENY', $notFound->header('X-Frame-Options'));

        $methodNotAllowed = $app->handle($this->makeRequest('DELETE', '/api/dashboard', '', ['x-csrf-token' => $csrf]));
        $this->assertSame(405, $methodNotAllowed->status);
        $this->assertSame('GET, HEAD', $methodNotAllowed->header('Allow'));

        $noCsrf = $app->handle($this->makeJsonPost('/api/simulations/heartbeat/fail', '{"scenario":"missed_heartbeat"}', ''));
        $this->assertSame(403, $noCsrf->status);

        $crossSite = $app->handle($this->makeRequest(
            'POST',
            '/api/simulations/heartbeat/fail',
            '{"scenario":"missed_heartbeat"}',
            ['content-type' => 'application/json', 'x-csrf-token' => $csrf, 'sec-fetch-site' => 'cross-site'],
        ));
        $this->assertSame(403, $crossSite->status);

        $badType = $app->handle($this->makeRequest(
            'POST',
            '/api/simulations/heartbeat/fail',
            '{"scenario":"missed_heartbeat"}',
            ['content-type' => 'text/plain', 'x-csrf-token' => $csrf],
        ));
        $this->assertSame(415, $badType->status);

        $badJson = $app->handle($this->makeJsonPost('/api/simulations/heartbeat/fail', '{broken-json', $csrf));
        $this->assertSame(400, $badJson->status);

        $extraField = $app->handle($this->makeJsonPost('/api/simulations/heartbeat/fail', '{"scenario":"missed_heartbeat","admin":true}', $csrf));
        $this->assertSame(422, $extraField->status);

        $invalidModel = $app->handle($this->makeJsonPost('/api/simulations/ai/swap', '{"model_id":"gpt-4-us-raw"}', $csrf));
        $this->assertSame(422, $invalidModel->status);

        $oversizeReset = $app->handle($this->makeJsonPost('/api/simulations/reset', '{"pad":"' . str_repeat('a', 5000) . '"}', $csrf));
        $this->assertSame(413, $oversizeReset->status);
    }

    /**
     * @return array{0: Application, 1: SqliteConnection}
     */
    private function bootApp(): array
    {
        $root = dirname(__DIR__, 2);
        $config = $this->testConfig($root);
        $clock = Clock::fixed(1766323200, 'UTC');
        $conn = new SqliteConnection($this->tempDbPath);
        $factory = require $root . '/bootstrap/app.php';
        if (!is_callable($factory)) {
            $this->fail('bootstrap/app.php must return a callable factory.');
        }

        $app = $factory($config, $conn, $clock);
        if (!$app instanceof Application) {
            $this->fail('bootstrap/app.php must return Application.');
        }

        return [$app, $conn];
    }

    private function testConfig(string $root): Config
    {
        $base = Config::fromDirectory($root . '/config');
        /** @var array<string, mixed> $appCfg */
        $appCfg = $base->array('app');
        $paths = is_array($appCfg['paths'] ?? null) ? $appCfg['paths'] : [];
        $paths['db_path'] = $this->tempDbPath;
        $paths['log_path'] = $this->tempLogPath;
        $appCfg['paths'] = $paths;
        /** @var array<string, mixed> $secCfg */
        $secCfg = $base->array('security');
        /** @var array<string, mixed> $svcCfg */
        $svcCfg = $base->array('services');
        /** @var array<string, mixed> $gwCfg */
        $gwCfg = $base->array('ai_gateway');

        return new Config([
            'app' => $appCfg,
            'security' => $secCfg,
            'services' => $svcCfg,
            'ai_gateway' => $gwCfg,
        ]);
    }

    /**
     * @param array<string, string> $headers
     */
    private function makeRequest(string $method, string $path, string $body = '', array $headers = []): Request
    {
        return new Request($method, $path, $headers, $body, '127.0.0.1', false, 'localhost');
    }

    private function makeHttpsGet(string $path): Request
    {
        return new Request('GET', $path, [], '', '127.0.0.1', true, 'localhost');
    }

    /**
     * @param array<int|string, mixed> $data
     */
    private function assertKeySame(array $data, string $key, mixed $expected): void
    {
        $this->assertSame($expected, $data[$key] ?? null);
    }

    private function assertHeaderContains(?string $headerValue, string $needle): void
    {
        if ($headerValue === null) {
            $this->fail('Expected non-null header containing: ' . $needle);
        }
        $this->assertStringContainsString($needle, $headerValue);
    }

    private function makeJsonPost(string $path, string $jsonBody, string $csrf): Request
    {
        $headers = ['content-type' => 'application/json', 'sec-fetch-site' => 'same-origin'];
        if ($csrf !== '') {
            $headers['x-csrf-token'] = $csrf;
        }

        return $this->makeRequest('POST', $path, $jsonBody, $headers);
    }

    private function extractCsrfToken(string $html): string
    {
        if (preg_match('/<meta name="csrf-token" content="([a-f0-9]{64})"/', $html, $matches) === 1) {
            return $matches[1];
        }

        return '';
    }

    private function countDemoSessions(SqliteConnection $conn): int
    {
        $stmt = $conn->pdo()->query('SELECT COUNT(*) AS cnt FROM demo_sessions');
        if ($stmt === false) {
            return -1;
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) && is_numeric($row['cnt'] ?? null) ? (int) $row['cnt'] : -1;
    }
}
