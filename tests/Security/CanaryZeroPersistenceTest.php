<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Enums\SentryScenario;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteAiGatewayRepository;
use App\Repositories\Sqlite\SqliteAlertRepository;
use App\Repositories\Sqlite\SqliteConnection;
use App\Repositories\Sqlite\SqliteIncidentRepository;
use App\Repositories\Sqlite\SqliteSentryEventRepository;
use App\Repositories\Sqlite\SqliteServiceRepository;
use App\Security\CanaryAuditScanner;
use App\Security\PiiPatternRegistry;
use App\Security\PiiRedactor;
use App\Security\RetentionPruner;
use App\Security\SecurityRuntime;
use App\Security\UrlAllowlist;
use App\Services\AlertRoutingService;
use App\Services\ControlRoomRepositories;
use App\Services\DemoWorkspaceGuard;
use App\Services\SentrySimulationService;
use App\Support\Clock;
use App\Support\Config;
use App\Support\StructuredLogger;
use Database\Seeders\DsrptBaselineSeeder;
use Tests\TestCase;

final class CanaryZeroPersistenceTest extends TestCase
{
    private string $tempDbPath = '';

    private string $tempLogPath = '';

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(8));
        $this->tempDbPath = sys_get_temp_dir() . '/dsrpt_p7_can_' . $suffix . '.sqlite';
        $this->tempLogPath = sys_get_temp_dir() . '/dsrpt_p7_can_' . $suffix . '.log';
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempDbPath, $this->tempDbPath . '-wal', $this->tempDbPath . '-shm', $this->tempLogPath] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testZeroSyntheticCanaryBytesExistInRawSqliteFileOrDiskLogsAfterAllTriggers(): void
    {
        [$conn, $service, $scanner] = $this->buildStack();

        foreach (SentryScenario::cases() as $scenario) {
            $result = $service->trigger('visitor-canary-1', $scenario);
            $this->assertTrue($result->dbAudit->clean);
            $this->assertSame(0, $result->dbAudit->canaryMatches);
        }

        // Flush WAL into main SQLite file so raw byte scan covers 100% of persisted storage
        $conn->pdo()->exec('PRAGMA wal_checkpoint(TRUNCATE);');

        $finalAudit = $scanner->scan();
        $this->assertTrue($finalAudit->clean);
        $this->assertSame(0, $finalAudit->canaryMatches);
        $this->assertTrue($finalAudit->logBytesScanned > 0);

        $rawDbBytes = file_get_contents($this->tempDbPath);
        $rawLogBytes = file_get_contents($this->tempLogPath);
        if (!is_string($rawDbBytes) || !is_string($rawLogBytes)) {
            $this->fail('Expected readable SQLite and log files for raw byte canary audit.');
        }
        $this->assertTrue(strlen($rawDbBytes) > 0);
        $this->assertTrue(strlen($rawLogBytes) > 0);

        foreach (PiiPatternRegistry::canaryMarkers() as $canary) {
            $this->assertTrue(stripos($rawDbBytes, $canary) === false, 'Raw SQLite file leaked canary: ' . $canary);
            $this->assertTrue(stripos($rawLogBytes, $canary) === false, 'Disk log file leaked canary: ' . $canary);
        }
    }

    /**
     * @return array{0: SqliteConnection, 1: SentrySimulationService, 2: CanaryAuditScanner}
     */
    private function buildStack(): array
    {
        $root = dirname(__DIR__, 2);
        $config = Config::fromDirectory($root . '/config');
        $clock = Clock::fixed(1766323200, 'UTC');
        $conn = new SqliteConnection($this->tempDbPath);
        (new MigrationRunner($conn, $clock, $root . '/database/migrations'))->migrate();

        $repos = new ControlRoomRepositories(
            new SqliteServiceRepository($conn),
            new SqliteIncidentRepository($conn),
            new SqliteAlertRepository($conn),
            new SqliteSentryEventRepository($conn),
            new SqliteAiGatewayRepository($conn),
        );
        $seeder = new DsrptBaselineSeeder($conn, $config, $clock);
        $pruner = new RetentionPruner($conn, $config, $clock);
        $workspace = new DemoWorkspaceGuard($seeder, $pruner);
        $redactor = new PiiRedactor();
        $logger = new StructuredLogger($this->tempLogPath, $redactor, $clock);
        $alerts = new AlertRoutingService($repos->alerts, $config, $clock, $logger);
        $allowlist = new UrlAllowlist(['eu.api.openai.com', 'de.sentry.io']);
        $scanner = new CanaryAuditScanner($conn, $clock, $this->tempLogPath);
        $security = new SecurityRuntime($redactor, $allowlist, $scanner, $config, $clock);

        return [$conn, new SentrySimulationService($conn, $repos, $alerts, $workspace, $security), $scanner];
    }
}
