<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\AiGatewayLogRecord;
use App\DTOs\AlertRecord;
use App\DTOs\DataTierDto;
use App\DTOs\IncidentRecord;
use App\DTOs\RoadmapPhaseDto;
use App\DTOs\SentryEventRecord;
use App\DTOs\ServiceRecord;
use App\Security\CanaryAuditScanner;
use App\Support\Clock;
use App\Support\Config;

final readonly class DashboardService
{
    public function __construct(
        private ControlRoomRepositories $repos,
        private DemoWorkspaceGuard $workspace,
        private CanaryAuditScanner $auditScanner,
        private Config $config,
        private Clock $clock,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(string $sessionKey): array
    {
        $this->workspace->ensureReady($sessionKey);

        $services = $this->repos->services->all($sessionKey);
        $gatewayState = $this->repos->aiGateway->getState($sessionKey);
        $since24h = $this->clock->minusDaysUtcIso(1);
        $roadmap = new RoadmapProvider();
        $digest = (new WeeklyDigestService($this->repos, $this->workspace, $this->config, $this->clock))->build($sessionKey);

        return [
            'generated_at' => $this->clock->nowUtcIso(),
            'kpis' => $this->buildKpis($sessionKey, count($services), $gatewayState->activeModel, $since24h),
            'journals' => $this->config->array('services.journals'),
            'services' => array_map(static fn (ServiceRecord $s): array => $s->toArray(), $services),
            'incidents' => array_map(static fn (IncidentRecord $i): array => $i->toArray(), $this->repos->incidents->recent($sessionKey, 10)),
            'alerts' => array_map(static fn (AlertRecord $a): array => $a->toArray(), $this->repos->alerts->recent($sessionKey, 12)),
            'weekly_digest' => $digest->toArray(),
            'sentry_events' => array_map(static fn (SentryEventRecord $e): array => $e->toArray(), $this->repos->sentryEvents->recent($sessionKey, 10)),
            'ai_gateway' => [
                'state' => $gatewayState->toArray(),
                'models' => $this->config->array('ai_gateway.models'),
                'tool_quotas' => $this->buildToolQuotas($sessionKey, $since24h),
                'logs' => array_map(static fn (AiGatewayLogRecord $l): array => $l->toArray(), $this->repos->aiGateway->recentLogs($sessionKey, 12)),
            ],
            'roadmap' => array_map(static fn (RoadmapPhaseDto $p): array => $p->toArray(), $roadmap->weeksOneToTwoRoadmap()),
            'data_tiers' => array_map(static fn (DataTierDto $t): array => $t->toArray(), $roadmap->dataTiers()),
            'compliance' => $roadmap->complianceSummary(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildKpis(string $sessionKey, int $totalServices, string $activeModel, string $since24h): array
    {
        $statusCounts = $this->repos->services->countByStatus($sessionKey);

        return [
            'healthy_services' => $statusCounts['healthy'],
            'degraded_services' => $statusCounts['degraded'],
            'critical_services' => $statusCounts['critical'],
            'total_services' => $totalServices,
            'sara_interruptions' => $this->repos->alerts->countSaraInterruptions($sessionKey),
            'maintainer_alerts_24h' => $this->repos->alerts->countSince($sessionKey, $since24h),
            'active_ai_model' => $activeModel,
            'db_audit' => $this->auditScanner->scan()->toArray(),
        ];
    }

    /**
     * @return list<array{tool_id: string, label: string, requests_24h: int, daily_quota: int}>
     */
    private function buildToolQuotas(string $sessionKey, string $since24h): array
    {
        $quotas = [];
        foreach ($this->config->array('ai_gateway.connected_tools') as $toolId => $meta) {
            if (is_string($toolId) && is_array($meta)) {
                $quotas[] = $this->buildToolQuotaEntry($sessionKey, $toolId, $meta, $since24h);
            }
        }

        return $quotas;
    }

    /**
     * @param array<mixed> $meta
     * @return array{tool_id: string, label: string, requests_24h: int, daily_quota: int}
     */
    private function buildToolQuotaEntry(string $sessionKey, string $toolId, array $meta, string $since24h): array
    {
        $rawLabel = $meta['label'] ?? null;
        $rawQuota = $meta['daily_request_quota'] ?? null;

        return [
            'tool_id' => $toolId,
            'label' => is_string($rawLabel) && $rawLabel !== '' ? $rawLabel : $toolId,
            'requests_24h' => $this->repos->aiGateway->countToolRequestsSince($sessionKey, $toolId, $since24h),
            'daily_quota' => max(1, is_int($rawQuota) ? $rawQuota : 200),
        ];
    }
}
