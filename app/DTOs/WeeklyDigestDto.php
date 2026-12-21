<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class WeeklyDigestDto
{
    /**
     * @param list<string> $highlights
     */
    public function __construct(
        public string $generatedAt,
        public string $founderName,
        public string $maintainerName,
        public int $healthyServices,
        public int $totalServices,
        public int $autoHandledIncidents,
        public int $saraInterruptions,
        public string $activeAiModel,
        public string $projectedMonthlyEur,
        public array $highlights,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'generated_at' => $this->generatedAt,
            'founder_name' => $this->founderName,
            'maintainer_name' => $this->maintainerName,
            'healthy_services' => $this->healthyServices,
            'total_services' => $this->totalServices,
            'auto_handled_incidents' => $this->autoHandledIncidents,
            'sara_interruptions' => $this->saraInterruptions,
            'active_ai_model' => $this->activeAiModel,
            'projected_monthly_eur' => $this->projectedMonthlyEur,
            'highlights' => $this->highlights,
        ];
    }
}
