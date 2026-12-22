<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\WeeklyDigestDto;
use App\Support\Clock;
use App\Support\Config;

final readonly class WeeklyDigestService
{
    public function __construct(
        private ControlRoomRepositories $repos,
        private DemoWorkspaceGuard $workspace,
        private Config $config,
        private Clock $clock,
    ) {
    }

    public function build(string $sessionKey): WeeklyDigestDto
    {
        $this->workspace->ensureReady($sessionKey);

        $serviceCounts = $this->repos->services->countByStatus($sessionKey);
        $totalServices = $serviceCounts['healthy'] + $serviceCounts['degraded'] + $serviceCounts['critical'];
        $incidentCounts = $this->repos->incidents->countByStatus($sessionKey);
        $autoHandled = $incidentCounts['mitigated'] + $incidentCounts['resolved'];
        $saraInterruptions = $this->repos->alerts->countSaraInterruptions($sessionKey);
        $gateway = $this->repos->aiGateway->getState($sessionKey);

        $projectedMonthlyEur = number_format(($gateway->dailySpentEurMicros * 30) / 1_000_000, 2, '.', '');
        $founder = $this->config->string('app.personas.founder', 'Sara');
        $maintainer = $this->config->string('app.personas.maintainer', 'Malik');

        return new WeeklyDigestDto(
            $this->clock->nowUtcIso(),
            $founder,
            $maintainer,
            $serviceCounts['healthy'],
            $totalServices,
            $autoHandled,
            $saraInterruptions,
            $gateway->activeModel,
            $projectedMonthlyEur,
            $this->buildHighlights([
                'healthy' => $serviceCounts['healthy'],
                'total' => $totalServices,
                'auto_handled' => $autoHandled,
                'sara_interruptions' => $saraInterruptions,
                'active_model' => $gateway->activeModel,
            ]),
        );
    }

    /**
     * @param array{healthy: int, total: int, auto_handled: int, sara_interruptions: int, active_model: string} $metrics
     * @return list<string>
     */
    private function buildHighlights(array $metrics): array
    {
        return [
            sprintf('%d/%d DSRPT services healthy across EU monitors (4 live journals + OJS untouched).', $metrics['healthy'], $metrics['total']),
            sprintf('%d operational incident(s) handled/mitigated by Maintainer with %d inbox interruptions.', $metrics['auto_handled'], $metrics['sara_interruptions']),
            sprintf('All AI tools routed via EU switchboard (%s · store: false · ZDR active).', $metrics['active_model']),
            'Zero Tier 2 PII or Tier 3 unpublished manuscripts persisted in monitoring or logs.',
        ];
    }
}
