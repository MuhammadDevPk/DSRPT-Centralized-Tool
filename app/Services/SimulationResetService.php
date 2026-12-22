<?php

declare(strict_types=1);

namespace App\Services;

use App\Security\RetentionPruner;
use Database\Seeders\DsrptBaselineSeeder;

final readonly class SimulationResetService
{
    public function __construct(
        private DsrptBaselineSeeder $seeder,
        private RetentionPruner $pruner,
        private DashboardService $dashboard,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function reset(string $sessionKey): array
    {
        $this->seeder->seed($sessionKey, true);
        $this->pruner->prune();

        return $this->dashboard->snapshot($sessionKey);
    }
}
