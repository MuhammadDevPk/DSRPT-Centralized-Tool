<?php

declare(strict_types=1);

namespace App\Services;

use App\Security\RetentionPruner;
use Database\Seeders\DsrptBaselineSeeder;

final readonly class DemoWorkspaceGuard
{
    public function __construct(
        private DsrptBaselineSeeder $seeder,
        private RetentionPruner $pruner,
    ) {
    }

    public function ensureReady(string $sessionKey): void
    {
        $created = $this->seeder->seed($sessionKey, false);
        if ($created) {
            $this->pruner->prune();
        }
    }
}
