<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DTOs\AiGatewayState;
use App\Enums\AiGatewayLogStatus;
use App\Enums\IncidentStatus;
use App\Exceptions\DomainRuleException;
use App\Exceptions\ValidationException;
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
use App\Services\AiGatewayService;
use App\Services\AlertRoutingService;
use App\Services\ControlRoomRepositories;
use App\Services\DemoWorkspaceGuard;
use App\Support\Clock;
use App\Support\Config;
use App\Support\StructuredLogger;
use Database\Seeders\DsrptBaselineSeeder;
use Tests\TestCase;

final class AiGatewayServiceTest extends TestCase
{
    private string $tempDbPath = '';

    private string $tempLogPath = '';

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(8));
        $this->tempDbPath = sys_get_temp_dir() . '/dsrpt_p7_ai_' . $suffix . '.sqlite';
        $this->tempLogPath = sys_get_temp_dir() . '/dsrpt_p7_ai_' . $suffix . '.log';
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempDbPath, $this->tempDbPath . '-wal', $this->tempDbPath . '-shm', $this->tempLogPath] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testModelRetirement404TriggersZeroDowntimeAutoFailover(): void
    {
        [$gateway, $repos] = $this->buildStack();

        $result = $gateway->simulateModelRetirementFailover('visitor-ai-0001', 'netlify-paper-check');
        $this->assertSame(AiGatewayLogStatus::Upstream404, $result->upstreamFailureLog->status);
        $this->assertSame(404, $result->upstreamFailureLog->httpStatus);
        $this->assertSame(AiGatewayLogStatus::FailoverOk, $result->failoverSuccessLog->status);
        $this->assertSame(200, $result->failoverSuccessLog->httpStatus);
        $this->assertSame('gpt-4o-mini-eu', $result->state->activeModel);
        $this->assertSame('gpt-4.1-mini-eu', $result->state->retiredModel);
        $this->assertTrue($result->state->failoverActive);
        $this->assertSame(IncidentStatus::Mitigated, $result->incident->status);
        $this->assertSame(false, $result->outboundSpec['store']);
        $this->assertSame('eu.api.openai.com', $result->outboundSpec['host']);

        $alert = $result->alert;
        if ($alert === null) {
            $this->fail('Expected maintainer alert for AI failover.');
        }
        $this->assertFalse($alert->saraInterrupted);
        $this->assertSame(0, $repos->alerts->countSaraInterruptions('visitor-ai-0001'));
    }

    public function testGlobalSwapUpdatesAllConnectedToolsAndIsolatesSessions(): void
    {
        [$gateway, $repos] = $this->buildStack();
        $gateway->simulateModelRetirementFailover('visitor-swap-a', 'netlify-paper-check');

        $swapped = $gateway->swapActiveModel('visitor-swap-a', 'gpt-4.1-eu');
        $stateA = $repos->aiGateway->getState('visitor-swap-a');
        $this->assertSame('gpt-4.1-eu', $stateA->activeModel);
        $this->assertSame('gpt-4o-mini-eu', $stateA->backupModel);
        $this->assertFalse($stateA->failoverActive);
        $logs = $swapped['verification_logs'];
        if (!is_array($logs)) {
            $this->fail('Expected verification logs array.');
        }
        $this->assertCount(3, $logs);

        // Swapping back to the previously retired model clears retiredModel cleanly
        $gateway->swapActiveModel('visitor-swap-a', 'gpt-4.1-mini-eu');
        $this->assertNull($repos->aiGateway->getState('visitor-swap-a')->retiredModel);

        // Another visitor stays completely untouched on the default baseline (0 open incidents, no failover)
        $gateway->buildOutboundRequestSpec('gpt-4.1-mini-eu', 'netlify-paper-check');
        $gateway->swapActiveModel('visitor-swap-b', 'gpt-4.1-mini-eu');
        $stateB = $repos->aiGateway->getState('visitor-swap-b');
        $countsB = $repos->incidents->countByStatus('visitor-swap-b');
        $this->assertFalse($stateB->failoverActive);
        $this->assertNull($stateB->retiredModel);
        $this->assertSame(0, $countsB['open']);
        $this->assertSame(0, $countsB['mitigated']);
    }

    public function testBudgetCircuitBreakerOpensAndLogsMetadataOnFailoverAndSwap(): void
    {
        [$gateway, $repos] = $this->buildStack();
        $gateway->swapActiveModel('visitor-budget-1', 'gpt-4.1-eu');

        $current = $repos->aiGateway->getState('visitor-budget-1');
        $repos->aiGateway->updateState('visitor-budget-1', new AiGatewayState(
            $current->activeModel,
            $current->backupModel,
            $current->retiredModel,
            'eu.api.openai.com',
            true,
            true,
            false,
            $current->dailyBudgetEurMicros,
            $current->dailyBudgetEurMicros,
            $current->updatedAt,
        ));

        $blockedFailover = false;
        try {
            $gateway->simulateModelRetirementFailover('visitor-budget-1', 'netlify-paper-check');
        } catch (DomainRuleException $e) {
            $blockedFailover = $e->httpStatus() === 429 && $e->errorCode() === 'AI_CIRCUIT_BREAKER_OPEN';
        }
        $this->assertTrue($blockedFailover);

        $blockedSwap = false;
        try {
            $gateway->swapActiveModel('visitor-budget-1', 'gpt-4o-mini-eu');
        } catch (DomainRuleException $e) {
            $blockedSwap = $e->httpStatus() === 429 && $e->errorCode() === 'AI_CIRCUIT_BREAKER_OPEN';
        }
        $this->assertTrue($blockedSwap);

        $latestLogs = $repos->aiGateway->recentLogs('visitor-budget-1', 2);
        $this->assertCount(2, $latestLogs);
        $this->assertSame(AiGatewayLogStatus::CircuitOpen, $latestLogs[0]->status);
        $this->assertSame(AiGatewayLogStatus::CircuitOpen, $latestLogs[1]->status);
    }

    public function testUnknownModelAndUnknownToolRejectedWithValidationException(): void
    {
        [$gateway] = $this->buildStack();

        $badTool = false;
        try {
            $gateway->simulateModelRetirementFailover('visitor-ai-bad-1', 'rogue-tool');
        } catch (ValidationException) {
            $badTool = true;
        }
        $this->assertTrue($badTool);

        $this->expectException(ValidationException::class);
        $gateway->swapActiveModel('visitor-ai-bad-1', 'us-unapproved-model');
    }

    /**
     * @return array{0: AiGatewayService, 1: ControlRoomRepositories}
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

        return [new AiGatewayService($conn, $repos, $alerts, $workspace, $security), $repos];
    }
}
