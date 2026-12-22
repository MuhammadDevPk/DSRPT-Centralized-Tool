<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DTOs\MaintainerAlertInput;
use App\Enums\AlertChannel;
use App\Enums\HeartbeatScenario;
use App\Enums\IncidentSeverity;
use App\Exceptions\DomainRuleException;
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
use App\Services\AlertRoutingService;
use App\Services\ControlRoomRepositories;
use App\Services\DashboardService;
use App\Services\DemoWorkspaceGuard;
use App\Services\HeartbeatSimulationService;
use App\Services\SimulationResetService;
use App\Services\WeeklyDigestService;
use App\Support\Clock;
use App\Support\Config;
use App\Support\StructuredLogger;
use Database\Seeders\DsrptBaselineSeeder;
use InvalidArgumentException;
use Tests\TestCase;

final class HeartbeatSimulationServiceTest extends TestCase
{
    private string $tempDbPath = '';

    private string $tempLogPath = '';

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(8));
        $this->tempDbPath = sys_get_temp_dir() . '/dsrpt_p6_' . $suffix . '.sqlite';
        $this->tempLogPath = sys_get_temp_dir() . '/dsrpt_p6_' . $suffix . '.log';
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempDbPath, $this->tempDbPath . '-wal', $this->tempDbPath . '-shm', $this->tempLogPath] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testTimeoutPartialAndRecoveryIsolateSessionAndNeverInterruptSara(): void
    {
        [$dashboard, $heartbeat, $digest] = $this->buildServices();

        $freshKpis = $this->subArray($dashboard->snapshot('visitor-sara-01'), 'kpis');
        $this->assertSame(8, $freshKpis['healthy_services']);
        $this->assertSame(0, $freshKpis['sara_interruptions']);

        $failed = $heartbeat->triggerFailure('visitor-sara-01', HeartbeatScenario::TimeoutPartial);
        $service = $this->subArray($failed, 'service');
        $alert = $this->subArray($failed, 'alert');

        $this->assertSame('critical', $service['status']);
        $this->assertSame(184, $service['sync_processed_count']);
        $this->assertSame(360, $service['sync_duration_sec']);
        $this->assertSame(['healthy' => 7, 'degraded' => 0, 'critical' => 1], $this->subArray($failed, 'status_counts'));
        $this->assertSame(false, $alert['sara_interrupted']);
        $this->assertStringContainsString("Sara's Inbox: 0 interruptions", $this->strVal($alert, 'routing_badge'));

        $otherKpis = $this->subArray($dashboard->snapshot('visitor-team-02'), 'kpis');
        $this->assertSame(8, $otherKpis['healthy_services']);

        // Repeat trigger within 5-minute window deduplicates alert
        $this->assertNull($heartbeat->triggerFailure('visitor-sara-01', HeartbeatScenario::TimeoutPartial)['alert']);

        $recovered = $heartbeat->recover('visitor-sara-01', 'master-papers-sheet');
        $this->assertSame('healthy', $this->subArray($recovered, 'service')['status']);
        $this->assertSame(304, $this->subArray($recovered, 'service')['sync_processed_count']);
        $this->assertSame(2, $recovered['resolved_incidents']);
        $this->assertNull($heartbeat->recover('visitor-sara-01', 'master-papers-sheet')['alert']);

        $weekly = $digest->build('visitor-sara-01');
        $this->assertSame(0, $weekly->saraInterruptions);
        $this->assertSame(8, $weekly->healthyServices);
        $this->assertTrue($weekly->autoHandledIncidents >= 3);
        $this->assertStringContainsString('0 inbox interruptions', $weekly->highlights[1]);
    }

    public function testMissedHeartbeatResetAndRoadmapComplianceProof(): void
    {
        [, $heartbeat, , $reset] = $this->buildServices();

        $missed = $heartbeat->triggerFailure('visitor-reset-1', HeartbeatScenario::MissedHeartbeat);
        $this->assertSame(0, $this->subArray($missed, 'service')['sync_processed_count']);
        $this->assertSame('critical', $this->subArray($missed, 'service')['status']);

        $afterReset = $reset->reset('visitor-reset-1');
        $glossary = $this->subArray($this->subArray($afterReset, 'compliance'), 'glossary');

        $this->assertSame(8, $this->subArray($afterReset, 'kpis')['healthy_services']);
        $this->assertCount(5, $this->subArray($afterReset, 'roadmap'));
        $this->assertCount(4, $this->subArray($afterReset, 'data_tiers'));
        $this->assertStringContainsString('72 hours', $this->strVal($glossary, 'blnbdi'));
        $this->assertStringContainsString('store', $this->strVal($glossary, 'eu_openai_zdr'));

        $unsupportedBlocked = false;
        try {
            $heartbeat->recover('visitor-reset-1', 'ojs-backend');
        } catch (DomainRuleException) {
            $unsupportedBlocked = true;
        }
        $this->assertTrue($unsupportedBlocked);

        $this->expectException(InvalidArgumentException::class);
        new MaintainerAlertInput('', 'ojs-backend', IncidentSeverity::Info, AlertChannel::MaintainerEmail, '');
    }

    /**
     * @param array<string, mixed> $map
     * @return array<string, mixed>
     */
    private function subArray(array $map, string $key): array
    {
        $val = $map[$key] ?? null;
        if (!is_array($val)) {
            $this->fail('Expected array at key: ' . $key);
        }

        /** @var array<string, mixed> $val */
        return $val;
    }

    /**
     * @param array<string, mixed> $map
     */
    private function strVal(array $map, string $key): string
    {
        $val = $map[$key] ?? null;
        if (!is_string($val)) {
            $this->fail('Expected string at key: ' . $key);
        }

        return $val;
    }

    /**
     * @return array{0: DashboardService, 1: HeartbeatSimulationService, 2: WeeklyDigestService, 3: SimulationResetService}
     */
    private function buildServices(): array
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
        $logger = new StructuredLogger($this->tempLogPath, new PiiRedactor(), $clock);
        $alerts = new AlertRoutingService($repos->alerts, $config, $clock, $logger);
        $scanner = new CanaryAuditScanner($conn, $clock, $this->tempLogPath);

        $dashboard = new DashboardService($repos, $workspace, $scanner, $config, $clock);
        $heartbeat = new HeartbeatSimulationService($conn, $repos, $alerts, $workspace, $clock);
        $digest = new WeeklyDigestService($repos, $workspace, $config, $clock);
        $reset = new SimulationResetService($seeder, $pruner, $dashboard);

        return [$dashboard, $heartbeat, $digest, $reset];
    }
}
