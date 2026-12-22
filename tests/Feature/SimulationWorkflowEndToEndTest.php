<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Application;
use App\Http\Request;
use App\Repositories\Sqlite\SqliteConnection;
use App\Support\Clock;
use App\Support\Config;
use App\Support\Json;
use Tests\TestCase;

final class SimulationWorkflowEndToEndTest extends TestCase
{
    private string $tempDbPath = '';

    private string $tempLogPath = '';

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(8));
        $this->tempDbPath = sys_get_temp_dir() . '/dsrpt_p8_e2e_' . $suffix . '.sqlite';
        $this->tempLogPath = sys_get_temp_dir() . '/dsrpt_p8_e2e_' . $suffix . '.log';
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempDbPath, $this->tempDbPath . '-wal', $this->tempDbPath . '-shm', $this->tempLogPath] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testSixtySecondDemoWorkflowPassesEndToEndViaHttpApi(): void
    {
        $conn = new SqliteConnection($this->tempDbPath);
        $app = $this->bootVisitorApp($conn);
        $csrf = $this->fetchCsrfToken($app);

        // 1. Heartbeat partial timeout (184/304) and recovery (304/304)
        $fail = $this->postJson($app, '/api/simulations/heartbeat/fail', '{"scenario":"timeout_partial"}', $csrf);
        $this->assertSame(7, $this->kpiInt($fail, 'healthy_services'));
        $this->assertSame(0, $this->kpiInt($fail, 'sara_interruptions'));

        $recover = $this->postJson($app, '/api/simulations/heartbeat/recover', '{"service_slug":"master-papers-sheet"}', $csrf);
        $this->assertSame(8, $this->kpiInt($recover, 'healthy_services'));
        $this->assertSame(0, $this->kpiInt($recover, 'sara_interruptions'));

        // 2. EU Sentry PII redaction + live canary DB audit
        $sentry = $this->postJson($app, '/api/simulations/sentry/trigger', '{"scenario":"paper_check_manuscript_exception"}', $csrf);
        $dbAudit = $this->subArray($this->subArray($sentry, 'simulation'), 'db_audit');
        $this->assertKeySame($dbAudit, 'clean', true);
        $this->assertKeySame($dbAudit, 'canary_matches', 0);

        // 3. Retired OpenAI model 404 -> zero-downtime auto-failover -> 1-dropdown global swap
        $failover = $this->postJson($app, '/api/simulations/ai/failover', '{"tool_id":"netlify-paper-check"}', $csrf);
        $aiStateAfterFailover = $this->subArray($this->subArray($failover, 'simulation'), 'state');
        $this->assertKeySame($aiStateAfterFailover, 'active_model', 'gpt-4o-mini-eu');
        $this->assertKeySame($aiStateAfterFailover, 'failover_active', true);

        $swap = $this->postJson($app, '/api/simulations/ai/swap', '{"model_id":"gpt-4.1-eu"}', $csrf);
        $aiStateAfterSwap = $this->subArray($this->subArray($swap, 'simulation'), 'state');
        $this->assertKeySame($aiStateAfterSwap, 'active_model', 'gpt-4.1-eu');
        $this->assertKeySame($aiStateAfterSwap, 'backup_model', 'gpt-4o-mini-eu');
        $this->assertKeySame($aiStateAfterSwap, 'failover_active', false);

        // 4. Clean per-session reset
        $reset = $this->postJson($app, '/api/simulations/reset', '{}', $csrf);
        $this->assertKeySame($reset, 'reset', true);
        $this->assertSame(8, $this->kpiInt($reset, 'healthy_services'));
        $this->assertSame(0, $this->kpiInt($reset, 'sara_interruptions'));
    }

    public function testTwoConcurrentVisitorsNeverCollideOnSharedSqliteDatabase(): void
    {
        $sharedConn = new SqliteConnection($this->tempDbPath);
        $visitorA = $this->bootVisitorApp($sharedConn);
        $visitorB = $this->bootVisitorApp($sharedConn);

        $csrfA = $this->fetchCsrfToken($visitorA);
        $this->postJson($visitorA, '/api/simulations/heartbeat/fail', '{"scenario":"missed_heartbeat"}', $csrfA);
        $this->postJson($visitorA, '/api/simulations/sentry/trigger', '{"scenario":"ojs_reviewer_crash"}', $csrfA);
        $this->postJson($visitorA, '/api/simulations/ai/failover', '{"tool_id":"master-papers-sheet"}', $csrfA);

        // Visitor B arrives on the same live URL/SQLite DB and starts calm at 8/8 Healthy
        $respB = $visitorB->handle(new Request('GET', '/api/dashboard', [], '', '127.0.0.1', false, 'localhost'));
        $this->assertSame(200, $respB->status);
        $stateB = Json::decodeObject($respB->body);
        $dashB = $this->subArray($stateB, 'dashboard');
        $aiB = $this->subArray($dashB, 'ai_gateway');
        $aiStateB = $this->subArray($aiB, 'state');

        $this->assertSame(8, $this->kpiInt($stateB, 'healthy_services'));
        $this->assertSame(0, $this->kpiInt($stateB, 'sara_interruptions'));
        $this->assertKeySame($aiStateB, 'active_model', 'gpt-4.1-mini-eu');
        $this->assertKeySame($aiStateB, 'failover_active', false);
        $this->assertCount(1, $this->subArray($dashB, 'sentry_events'));

        // Confirm Visitor A still sees their own degraded state (7/8 healthy, 2 Sentry events)
        $respA = $visitorA->handle(new Request('GET', '/api/dashboard', [], '', '127.0.0.1', false, 'localhost'));
        $stateA = Json::decodeObject($respA->body);
        $this->assertSame(7, $this->kpiInt($stateA, 'healthy_services'));
        $this->assertCount(2, $this->subArray($this->subArray($stateA, 'dashboard'), 'sentry_events'));
    }

    private function bootVisitorApp(SqliteConnection $conn): Application
    {
        $root = dirname(__DIR__, 2);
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

        $config = new Config([
            'app' => $appCfg,
            'security' => $secCfg,
            'services' => $svcCfg,
            'ai_gateway' => $gwCfg,
        ]);
        $factory = require $root . '/bootstrap/app.php';
        if (!is_callable($factory)) {
            $this->fail('bootstrap/app.php must return callable.');
        }

        $app = $factory($config, $conn, Clock::fixed(1766323200, 'UTC'));
        if (!$app instanceof Application) {
            $this->fail('bootstrap/app.php must return Application.');
        }

        return $app;
    }

    private function fetchCsrfToken(Application $app): string
    {
        $resp = $app->handle(new Request('GET', '/', [], '', '127.0.0.1', false, 'localhost'));
        $this->assertSame(200, $resp->status);
        if (preg_match('/<meta name="csrf-token" content="([a-f0-9]{64})"/', $resp->body, $m) !== 1) {
            $this->fail('Could not extract CSRF token from GET / response.');
        }

        return $m[1];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function postJson(Application $app, string $path, string $body, string $csrf): array
    {
        $req = new Request(
            'POST',
            $path,
            ['content-type' => 'application/json', 'x-csrf-token' => $csrf, 'sec-fetch-site' => 'same-origin'],
            $body,
            '127.0.0.1',
            false,
            'localhost',
        );
        $resp = $app->handle($req);
        $this->assertSame(200, $resp->status);

        return Json::decodeObject($resp->body);
    }

    /**
     * @param array<int|string, mixed> $payload
     */
    private function kpiInt(array $payload, string $key): int
    {
        $kpis = $this->subArray($this->subArray($payload, 'dashboard'), 'kpis');
        $val = $kpis[$key] ?? null;
        if (!is_int($val)) {
            $this->fail('Expected integer KPI "' . $key . '".');
        }

        return $val;
    }

    /**
     * @param array<int|string, mixed> $parent
     * @return array<int|string, mixed>
     */
    private function subArray(array $parent, string $key): array
    {
        $val = $parent[$key] ?? null;
        if (!is_array($val)) {
            $this->fail('Expected nested array "' . $key . '".');
        }

        return $val;
    }

    /**
     * @param array<int|string, mixed> $data
     */
    private function assertKeySame(array $data, string $key, mixed $expected): void
    {
        $this->assertSame($expected, $data[$key] ?? null);
    }
}
