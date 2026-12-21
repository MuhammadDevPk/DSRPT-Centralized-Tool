<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class AiGatewayState
{
    public function __construct(
        public string $activeModel,
        public string $backupModel,
        public ?string $retiredModel,
        public string $endpointHost,
        public bool $storeDisabled,
        public bool $zdrEnforced,
        public bool $failoverActive,
        public int $dailyBudgetEurMicros,
        public int $dailySpentEurMicros,
        public string $updatedAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $ratio = $this->dailyBudgetEurMicros > 0
            ? max(0.0, min(100.0, round(($this->dailySpentEurMicros / $this->dailyBudgetEurMicros) * 100, 2)))
            : 0.0;

        return [
            'active_model' => $this->activeModel,
            'backup_model' => $this->backupModel,
            'retired_model' => $this->retiredModel,
            'endpoint_host' => $this->endpointHost,
            'store_disabled' => $this->storeDisabled,
            'zdr_enforced' => $this->zdrEnforced,
            'failover_active' => $this->failoverActive,
            'daily_budget_eur_micros' => $this->dailyBudgetEurMicros,
            'daily_spent_eur_micros' => $this->dailySpentEurMicros,
            'daily_budget_eur' => number_format($this->dailyBudgetEurMicros / 1_000_000, 2, '.', ''),
            'daily_spent_eur' => number_format($this->dailySpentEurMicros / 1_000_000, 4, '.', ''),
            'budget_percent_used' => $ratio,
            'updated_at' => $this->updatedAt,
        ];
    }
}
