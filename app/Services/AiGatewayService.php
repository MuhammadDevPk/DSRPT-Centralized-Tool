<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\AiFailoverResult;
use App\DTOs\AiGatewayLogRecord;
use App\DTOs\AiGatewayState;
use App\DTOs\AlertRecord;
use App\DTOs\IncidentRecord;
use App\DTOs\MaintainerAlertInput;
use App\Enums\AiGatewayLogStatus;
use App\Enums\AlertChannel;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Exceptions\DomainRuleException;
use App\Repositories\Sqlite\SqliteConnection;
use App\Security\SecurityRuntime;

final readonly class AiGatewayService
{
    public function __construct(
        private SqliteConnection $connection,
        private ControlRoomRepositories $repos,
        private AlertRoutingService $alertRouter,
        private DemoWorkspaceGuard $workspace,
        private SecurityRuntime $security,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function buildOutboundRequestSpec(string $modelId, string $toolId): array
    {
        $endpointUrl = (new AiGatewayCatalog($this->security->config))->endpointUrl();
        $this->security->urlAllowlist->assertAllowed($endpointUrl);
        $parsedHost = parse_url($endpointUrl, PHP_URL_HOST);
        $host = is_string($parsedHost) && $parsedHost !== '' ? strtolower($parsedHost) : 'eu.api.openai.com';

        return [
            'endpoint' => $endpointUrl,
            'host' => $host,
            'model' => $modelId,
            'store' => false,
            'zdr_enforced' => true,
            'payload_logging' => 'disabled_metadata_only',
            'tool_id' => $toolId,
        ];
    }

    public function simulateModelRetirementFailover(string $sessionKey, string $toolId): AiFailoverResult
    {
        $toolMeta = (new AiGatewayCatalog($this->security->config))->requireToolMeta($toolId);
        $this->workspace->ensureReady($sessionKey);

        $result = $this->connection->transaction(
            fn (): ?AiFailoverResult => $this->executeFailoverTransaction($sessionKey, $toolId, $toolMeta),
        );
        if ($result === null) {
            throw new DomainRuleException('EU AI Gateway daily budget or tool quota reached — circuit breaker open.', 429, 'AI_CIRCUIT_BREAKER_OPEN');
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function swapActiveModel(string $sessionKey, string $newModelId): array
    {
        (new AiGatewayCatalog($this->security->config))->assertApprovedModel($newModelId);
        $this->workspace->ensureReady($sessionKey);
        $outboundSpec = $this->buildOutboundRequestSpec($newModelId, 'switchboard-global');

        $outcome = $this->connection->transaction(
            fn (): ?array => $this->executeSwapTransaction($sessionKey, $newModelId),
        );
        if ($outcome === null) {
            throw new DomainRuleException('Daily EUR AI budget cap reached; increase cap or reset demo.', 429, 'AI_CIRCUIT_BREAKER_OPEN');
        }

        return [
            'state' => $outcome['state']->toArray(),
            'verification_logs' => array_map(static fn (AiGatewayLogRecord $l): array => $l->toArray(), $outcome['logs']),
            'outbound_spec' => $outboundSpec,
            'alert' => $outcome['alert']?->toArray(),
        ];
    }

    /**
     * @param array<string, mixed> $toolMeta
     */
    private function executeFailoverTransaction(string $sessionKey, string $toolId, array $toolMeta): ?AiFailoverResult
    {
        $catalog = new AiGatewayCatalog($this->security->config);
        $state = $this->repos->aiGateway->getState($sessionKey);
        if (!$this->withinQuotaAndBudget($sessionKey, $toolId, $catalog->dailyQuota($toolMeta), $state)) {
            return null;
        }

        $retired = $state->activeModel;
        $promoted = $state->backupModel;
        $outboundSpec = $this->buildOutboundRequestSpec($promoted, $toolId);
        $nowIso = $this->security->clock->nowUtcIso();

        $failLog = $this->repos->aiGateway->recordLog($sessionKey, new AiGatewayLogRecord(
            0, 'req-eu-404-' . bin2hex(random_bytes(3)), $toolId, $retired, null,
            AiGatewayLogStatus::Upstream404, 404, 145, 0, 0, 0, true, $catalog->endpointRegion(), $nowIso,
        ));
        [$nextState, $okLog] = $this->promoteBackupAndRecordLog($sessionKey, $toolId, $toolMeta, $state);
        $serviceSlug = $catalog->serviceSlugForTool($toolId);
        $incident = $this->recordMitigatedIncident($sessionKey, $serviceSlug, $retired, $promoted);
        $alert = $this->alertRouter->dispatchToMaintainer($sessionKey, new MaintainerAlertInput(
            'ai-404-failover-' . $retired,
            $serviceSlug,
            IncidentSeverity::Warning,
            AlertChannel::MaintainerPager,
            sprintf('Retired model "%s" returned 404; EU router auto-failed over to "%s" with zero staff downtime.', $retired, $promoted),
        ));

        return new AiFailoverResult($nextState, $failLog, $okLog, $incident, $alert, $outboundSpec);
    }

    /**
     * @param array<string, mixed> $toolMeta
     * @return array{0: AiGatewayState, 1: AiGatewayLogRecord}
     */
    private function promoteBackupAndRecordLog(string $sessionKey, string $toolId, array $toolMeta, AiGatewayState $state): array
    {
        $catalog = new AiGatewayCatalog($this->security->config);
        $nowIso = $this->security->clock->nowUtcIso();
        $tokens = $catalog->typicalTokens($toolMeta);
        $cost = $catalog->estimateCostMicros($state->backupModel, $tokens);

        $nextState = new AiGatewayState(
            $state->backupModel, $catalog->pickDistinctBackupModel($state->backupModel, $state->activeModel),
            $state->activeModel, $state->endpointHost, true, true, true,
            $state->dailyBudgetEurMicros, $state->dailySpentEurMicros + $cost, $nowIso,
        );
        $this->repos->aiGateway->updateState($sessionKey, $nextState);

        $okLog = $this->repos->aiGateway->recordLog($sessionKey, new AiGatewayLogRecord(
            0, 'req-eu-fb-' . bin2hex(random_bytes(3)), $toolId, $state->backupModel, $state->activeModel,
            AiGatewayLogStatus::FailoverOk, 200, $catalog->latencyMs($state->backupModel), $tokens, $cost, 2, true,
            $catalog->endpointRegion(), $nowIso,
        ));

        return [$nextState, $okLog];
    }

    /**
     * @return ?array{state: AiGatewayState, logs: list<AiGatewayLogRecord>, alert: ?AlertRecord}
     */
    private function executeSwapTransaction(string $sessionKey, string $newModelId): ?array
    {
        $catalog = new AiGatewayCatalog($this->security->config);
        $state = $this->repos->aiGateway->getState($sessionKey);
        if ($state->dailySpentEurMicros >= $state->dailyBudgetEurMicros) {
            $this->recordCircuitOpenLog($sessionKey, 'switchboard-global', $state->activeModel);
            return null;
        }

        $nowIso = $this->security->clock->nowUtcIso();
        [$logs, $pingCost] = $this->recordGlobalSwapPings($sessionKey, $newModelId, $nowIso);
        $retired = $state->retiredModel === $newModelId ? null : $state->retiredModel;
        $avoidBackup = $retired ?? $state->activeModel;
        $nextState = new AiGatewayState(
            $newModelId, $catalog->pickDistinctBackupModel($newModelId, $avoidBackup), $retired, $state->endpointHost,
            true, true, false, $state->dailyBudgetEurMicros, $state->dailySpentEurMicros + $pingCost, $nowIso,
        );
        $this->repos->aiGateway->updateState($sessionKey, $nextState);
        $alert = $this->alertRouter->dispatchToMaintainer($sessionKey, new MaintainerAlertInput(
            'ai-model-swap-' . $newModelId, 'netlify-paper-check', IncidentSeverity::Info, AlertChannel::MaintainerEmail,
            sprintf('EU AI switchboard updated globally to "%s" across all connected tools (0 script edits needed).', $newModelId),
        ));

        return ['state' => $nextState, 'logs' => $logs, 'alert' => $alert];
    }

    private function withinQuotaAndBudget(string $sessionKey, string $toolId, int $quota, AiGatewayState $state): bool
    {
        $used = $this->repos->aiGateway->countToolRequestsSince($sessionKey, $toolId, $this->security->clock->minusDaysUtcIso(1));
        if ($used < $quota && $state->dailySpentEurMicros < $state->dailyBudgetEurMicros) {
            return true;
        }

        $this->recordCircuitOpenLog($sessionKey, $toolId, $state->activeModel);

        return false;
    }

    private function recordCircuitOpenLog(string $sessionKey, string $toolId, string $modelId): void
    {
        $region = (new AiGatewayCatalog($this->security->config))->endpointRegion();
        $this->repos->aiGateway->recordLog($sessionKey, new AiGatewayLogRecord(
            0, 'req-eu-cb-' . bin2hex(random_bytes(3)), $toolId, $modelId, null,
            AiGatewayLogStatus::CircuitOpen, 429, 8, 0, 0, 0, true, $region, $this->security->clock->nowUtcIso(),
        ));
    }

    /**
     * @return array{0: list<AiGatewayLogRecord>, 1: int}
     */
    private function recordGlobalSwapPings(string $sessionKey, string $modelId, string $nowIso): array
    {
        $catalog = new AiGatewayCatalog($this->security->config);
        $region = $catalog->endpointRegion();
        $latency = $catalog->latencyMs($modelId);
        $pingCost = $catalog->estimateCostMicros($modelId, 120);
        $logs = [];
        $totalCost = 0;

        foreach ($catalog->connectedToolIds() as $toolId) {
            $logs[] = $this->repos->aiGateway->recordLog($sessionKey, new AiGatewayLogRecord(
                0, 'req-eu-swap-' . bin2hex(random_bytes(3)), $toolId, $modelId, null,
                AiGatewayLogStatus::Ok, 200, $latency, 120, $pingCost, 0, true, $region, $nowIso,
            ));
            $totalCost += $pingCost;
        }

        return [$logs, $totalCost];
    }

    private function recordMitigatedIncident(string $sessionKey, string $serviceSlug, string $retiredModel, string $promotedModel): IncidentRecord
    {
        return $this->repos->incidents->create($sessionKey, new IncidentRecord(
            0, 'INC-AI-' . strtoupper(bin2hex(random_bytes(3))), $serviceSlug, IncidentSeverity::Warning, IncidentStatus::Mitigated,
            sprintf('Model "%s" returned 404 — auto-failed over to "%s"', $retiredModel, $promotedModel),
            sprintf('Stateless EU router caught HTTP 404 on %s and retried cleanly on %s (store: false, ZDR).', $serviceSlug, $promotedModel),
            'Zero staff downtime — Netlify Paper-Check & Apps Scripts stayed live.',
            $this->security->clock->nowUtcIso(), null,
        ));
    }
}
