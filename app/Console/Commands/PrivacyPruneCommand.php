<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Security\RetentionPruner;
use Override;

final readonly class PrivacyPruneCommand implements CommandInterface
{
    public function __construct(
        private RetentionPruner $pruner,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'privacy:prune';
    }

    #[Override]
    public function description(): string
    {
        return 'Prune expired demo sessions, logs, and rate-limit buckets (with secure_delete=ON).';
    }

    #[Override]
    public function execute(array $args): int
    {
        if ($args !== []) {
            fwrite(STDERR, sprintf("Unexpected arguments for privacy:prune: %s\n", implode(' ', $args)));
            return 1;
        }

        $counts = $this->pruner->prune();
        fwrite(
            STDOUT,
            sprintf(
                "Pruned expired Tier-1 records: demo_sessions=%d, error_events=%d, ai_gateway_logs=%d, alerts=%d, incidents=%d, rate_limits=%d\n",
                $counts['demo_sessions'],
                $counts['error_events'],
                $counts['ai_gateway_logs'],
                $counts['alerts'],
                $counts['incidents'],
                $counts['rate_limits'],
            ),
        );

        return 0;
    }
}
