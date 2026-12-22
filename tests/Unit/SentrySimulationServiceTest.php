<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\DataTier;
use App\Enums\SentryScenario;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteAiGatewayRepository;
use App\Repositories\Sqlite\SqliteAlertRepository;
use App\Repositories\Sqlite\SqliteConnection;
use App\Repositories\Sqlite\SqliteIncidentRepository;
use App\Repositories\Sqlite\SqliteSentryEventRepository;
use App\Repositories\Sqlite\SqliteServiceRepository;
use App\Security\CanaryAuditScanner;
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

final class SentrySimulationServiceTest extends TestCase
{
    private string $tempDbPath = '';

    private string $tempLogPath = '';

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(8));
        $this->tempDbPath = sys_get_temp_dir() . '/dsrpt_p7_sen_' . $suffix . '.sqlite';
        $this->tempLogPath = sys_get_temp_dir() . '/dsrpt_p7_sen_' . $suffix . '.log';
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempDbPath, $this->tempDbPath . '-wal', $this->tempDbPath . '-shm', $this->tempLogPath] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testAllThreeSentryScenariosScrubPiiAndVerifyCleanDatabaseAudit(): void
    {
        $service = $this->buildService();

        foreach (SentryScenario::cases() as $scenario) {
            $result = $service->trigger('visitor-sentry-1', $scenario);
            $payload = $result->toArray();

            $this->assertSame('de.sentry.io', $result->sanitizedEvent->dsnRegion);
            $this->assertSame(DataTier::Tier1Operational, $result->sanitizedEvent->dataTier);
            $this->assertTrue($result->sanitizedEvent->redactionsApplied >= 3);
            $this->assertTrue($result->dbAudit->clean);
            $this->assertSame(0, $result->dbAudit->canaryMatches);
            $alert = $result->alert;
            if ($alert === null) {
                $this->fail('Expected maintainer alert for Sentry scenario ' . $scenario->value);
            }
            $this->assertFalse($alert->saraInterrupted);
            $this->assertStringContainsString('[REDACTED:', $result->sanitizedEvent->sanitizedMessage);
            $this->assertStringContainsString('[REDACTED:', $result->sanitizedEvent->sanitizedContextJson);

            $preview = $payload['raw_blocked_preview'];
            $sanitized = $payload['sanitized_event'];
            $this->assertTrue(is_array($preview) && $preview['persisted'] === false);
            $this->assertTrue(is_array($sanitized) && $sanitized['persisted'] === true);
        }
    }

    private function buildService(): SentrySimulationService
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

        return new SentrySimulationService($conn, $repos, $alerts, $workspace, $security);
    }
}
