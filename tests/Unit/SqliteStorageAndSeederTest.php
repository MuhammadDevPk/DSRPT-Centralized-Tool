<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\DomainRuleException;
use App\Exceptions\StorageException;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteConnection;
use App\Support\Clock;
use App\Support\Config;
use Database\Seeders\DsrptBaselineSeeder;
use PDO;
use Tests\TestCase;

final class SqliteStorageAndSeederTest extends TestCase
{
    private string $tempDbPath = '';

    protected function setUp(): void
    {
        $this->tempDbPath = sys_get_temp_dir() . '/dsrpt_p2_' . bin2hex(random_bytes(8)) . '.sqlite';
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempDbPath, $this->tempDbPath . '-wal', $this->tempDbPath . '-shm'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testSqliteConnectionEnforcesMandatoryPragmasAndPerSessionSeeding(): void
    {
        $conn = new SqliteConnection($this->tempDbPath);
        $pragmas = $conn->pragmas();

        $this->assertSame('wal', $pragmas['journal_mode']);
        $this->assertSame(1, $pragmas['foreign_keys']);
        $this->assertSame(1, $pragmas['secure_delete']);
        $this->assertSame(5000, $pragmas['busy_timeout']);

        $root = dirname(__DIR__, 2);
        $config = Config::fromDirectory($root . '/config');
        $clock = Clock::fixed(1766323200, 'Europe/Berlin');
        $runner = new MigrationRunner($conn, $clock, $root . '/database/migrations');

        $applied = $runner->migrate();
        $this->assertCount(8, $applied);
        $this->assertSame('001_create_demo_sessions_table.sql', $applied[0]);
        $this->assertSame('008_create_rate_limits_table.sql', $applied[7]);
        $this->assertCount(0, $runner->migrate());

        $seeder = new DsrptBaselineSeeder($conn, $config, $clock);
        $this->assertTrue($seeder->seed('session-alpha-01'));
        $this->assertFalse($seeder->seed('session-alpha-01'));
        $this->assertTrue($seeder->seed('session-beta-002'));
        $this->assertSame(8, $this->queryInt($conn->pdo(), "SELECT COUNT(*) FROM services WHERE session_key = 'session-alpha-01'"));
        $this->assertSame(8, $this->queryInt($conn->pdo(), "SELECT COUNT(*) FROM services WHERE session_key = 'session-beta-002'"));

        $this->assertTrue($seeder->seed('session-alpha-01', true));
        $this->assertSame(8, $this->queryInt($conn->pdo(), "SELECT COUNT(*) FROM services WHERE session_key = 'session-beta-002'"));
    }

    public function testDatabaseCheckConstraintsRejectPrivacyAndEuViolations(): void
    {
        $conn = new SqliteConnection(':memory:');
        $root = dirname(__DIR__, 2);
        $clock = Clock::fixed(1766323200, 'UTC');
        (new MigrationRunner($conn, $clock, $root . '/database/migrations'))->migrate();
        (new DsrptBaselineSeeder($conn, Config::fromDirectory($root . '/config'), $clock))->seed('session-guard-01');

        foreach ($this->forbiddenConstraintStatements() as $sql) {
            $this->assertStatementRejected($conn, $sql);
        }
    }

    public function testNestedTransactionsRollBackInnerSavepointWithoutLosingOuterCommit(): void
    {
        $conn = new SqliteConnection(':memory:');
        $root = dirname(__DIR__, 2);
        $clock = Clock::fixed(1766323200, 'UTC');
        (new MigrationRunner($conn, $clock, $root . '/database/migrations'))->migrate();

        $conn->transaction(function (PDO $pdo) use ($conn): void {
            $pdo->exec("INSERT INTO demo_sessions (session_key, created_at, last_seen_at) VALUES ('outer-sess-01', '2026-12-21T10:00:00Z', '2026-12-21T10:00:00Z')");
            $this->runAbortedInnerTransaction($conn);
        });

        $this->assertSame(1, $this->queryInt($conn->pdo(), "SELECT COUNT(*) FROM demo_sessions WHERE session_key = 'outer-sess-01'"));
        $this->assertSame(0, $this->queryInt($conn->pdo(), "SELECT COUNT(*) FROM demo_sessions WHERE session_key = 'inner-sess-01'"));
    }

    public function testSqliteConnectionRejectsBlankOrPaddedPathsAndStaysLazyUntilUsed(): void
    {
        $lazyConn = new SqliteConnection($this->tempDbPath);
        $this->assertFalse(is_file($this->tempDbPath));
        $this->assertSame($this->tempDbPath, $lazyConn->dbPath());

        $this->expectException(StorageException::class);
        new SqliteConnection(' :memory: ');
    }

    public function testSeederUsesExactDottedModelRateFromConfig(): void
    {
        $conn = new SqliteConnection(':memory:');
        $root = dirname(__DIR__, 2);
        $clock = Clock::fixed(1766323200, 'UTC');
        (new MigrationRunner($conn, $clock, $root . '/database/migrations'))->migrate();

        $baseConfig = Config::fromDirectory($root . '/config');
        /** @var array<string, mixed> $appCfg */
        $appCfg = $baseConfig->array('app');
        /** @var array<string, mixed> $servicesCfg */
        $servicesCfg = $baseConfig->array('services');
        /** @var array<string, mixed> $gatewayCfg */
        $gatewayCfg = $baseConfig->array('ai_gateway');
        $gatewayCfg['default_active_model'] = 'gpt-4.1-eu';

        $customConfig = new Config([
            'app' => $appCfg,
            'services' => $servicesCfg,
            'ai_gateway' => $gatewayCfg,
        ]);

        (new DsrptBaselineSeeder($conn, $customConfig, $clock))->seed('session-dotted-1');
        $spent = $this->queryInt($conn->pdo(), "SELECT daily_spent_eur_micros FROM ai_gateway_state WHERE session_key = 'session-dotted-1'");
        $this->assertSame(3507, $spent);
    }

    public function testSeederRejectsMalformedSessionKeyAndUnmigratedDatabase(): void
    {
        $conn = new SqliteConnection(':memory:');
        $root = dirname(__DIR__, 2);
        $clock = Clock::fixed(1766323200, 'UTC');
        $seeder = new DsrptBaselineSeeder($conn, Config::fromDirectory($root . '/config'), $clock);

        $invalidRejected = false;
        try {
            $seeder->seed('../bad');
        } catch (DomainRuleException) {
            $invalidRejected = true;
        }
        $this->assertTrue($invalidRejected);

        $this->expectException(StorageException::class);
        $this->expectExceptionMessage('migrate');
        $seeder->seed('session-valid-01');
    }

    /**
     * @return list<string>
     */
    private function forbiddenConstraintStatements(): array
    {
        return [
            "INSERT INTO demo_sessions (session_key, created_at, last_seen_at) VALUES ('../../etc/passwd', '2026-12-21T10:00:00Z', '2026-12-21T10:00:00Z')",
            "INSERT INTO alerts (session_key, dedupe_key, service_slug, severity, channel, routed_to, sara_interrupted, summary, created_at)
             VALUES ('session-guard-01', 'bad', 'ojs-backend', 'critical', 'maintainer_pager', 'Sara', 1, 'Forbidden', '2026-12-21T10:00:00Z')",
            "INSERT INTO error_events (session_key, event_id, service_slug, scenario_code, dsn_region, exception_class, sanitized_message, sanitized_context_json, redactions_applied, data_tier, created_at)
             VALUES ('session-guard-01', 'evt-bad-1', 'ojs-backend', 'x', 'de.sentry.io', 'Ex', 'msg', '{}', 0, 'tier_2_personal', '2026-12-21T10:00:00Z')",
            "INSERT INTO error_events (session_key, event_id, service_slug, scenario_code, dsn_region, exception_class, sanitized_message, sanitized_context_json, redactions_applied, data_tier, created_at)
             VALUES ('session-guard-01', 'evt-bad-2', 'ojs-backend', 'x', 'us.sentry.io', 'Ex', 'msg', '{}', 0, 'tier_1_operational', '2026-12-21T10:00:00Z')",
            "UPDATE ai_gateway_state SET store_disabled = 0 WHERE session_key = 'session-guard-01'",
            "UPDATE ai_gateway_state SET endpoint_host = 'api.openai.com' WHERE session_key = 'session-guard-01'",
            "INSERT INTO ai_gateway_logs (session_key, request_id, tool_id, model_id, status, http_status, latency_ms, tokens, cost_eur_micros, pii_redactions_applied, store_flag_false, endpoint_region, created_at)
             VALUES ('session-guard-01', 'req-bad-1', 'netlify-paper-check', 'gpt-4.1-mini-eu', 'ok', 200, 100, 50, 20, 0, 0, 'EU', '2026-12-21T10:00:00Z')",
            "INSERT INTO ai_gateway_logs (session_key, request_id, tool_id, model_id, status, http_status, latency_ms, tokens, cost_eur_micros, pii_redactions_applied, store_flag_false, endpoint_region, created_at)
             VALUES ('session-guard-01', 'req-bad-2', 'netlify-paper-check', 'gpt-4.1-mini-eu', 'ok', 200, 100, 50, 20, 0, 1, 'US (api.openai.com)', '2026-12-21T10:00:00Z')",
        ];
    }

    private function assertStatementRejected(SqliteConnection $conn, string $sql): void
    {
        $blocked = false;
        try {
            $conn->transaction(static function (PDO $pdo) use ($sql): void {
                $pdo->exec($sql);
            });
        } catch (StorageException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Expected DB CHECK constraint to reject: ' . $sql);
    }

    private function runAbortedInnerTransaction(SqliteConnection $conn): void
    {
        try {
            $conn->transaction(static function (PDO $inner): void {
                $inner->exec("INSERT INTO demo_sessions (session_key, created_at, last_seen_at) VALUES ('inner-sess-01', '2026-12-21T10:00:00Z', '2026-12-21T10:00:00Z')");
                throw new DomainRuleException('Simulated inner abort');
            });
        } catch (DomainRuleException) {
            // Expected inner rollback
        }
    }

    private function queryInt(PDO $pdo, string $sql): int
    {
        $stmt = $pdo->query($sql);
        if ($stmt === false) {
            $this->fail('SQL query failed: ' . $sql);
        }

        $value = $stmt->fetchColumn();
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        $this->fail('Expected numeric scalar result from query: ' . $sql);
    }
}
