<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SimulationResetService;
use Database\Seeders\DsrptBaselineSeeder;
use Override;

final readonly class ResetCommand implements CommandInterface
{
    public function __construct(
        private SimulationResetService $resetService,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'reset';
    }

    #[Override]
    public function description(): string
    {
        return 'Reset a demo session workspace cleanly to the 8/8 healthy baseline (--session=<key>).';
    }

    #[Override]
    public function execute(array $args): int
    {
        $sessionKey = $this->parseSessionKey($args);
        if ($sessionKey === null) {
            return 1;
        }

        $snapshot = $this->resetService->reset($sessionKey);
        $healthy = $this->readKpiInt($snapshot, 'healthy_services');
        $total = $this->readKpiInt($snapshot, 'total_services');

        fwrite(
            STDOUT,
            sprintf("Reset session \"%s\" to clean baseline (%d/%d services healthy).\n", $sessionKey, $healthy, $total),
        );

        return 0;
    }

    /**
     * @param array<string, mixed> $snapshot
     */
    private function readKpiInt(array $snapshot, string $field): int
    {
        $kpis = $snapshot['kpis'] ?? null;
        if (!is_array($kpis)) {
            return 0;
        }

        $value = $kpis[$field] ?? null;

        return is_int($value) ? $value : 0;
    }

    /**
     * @param list<string> $args
     */
    private function parseSessionKey(array $args): ?string
    {
        if ($args === []) {
            return DsrptBaselineSeeder::DEFAULT_CLI_SESSION;
        }

        if (count($args) === 1 && str_starts_with($args[0], '--session=')) {
            return substr($args[0], strlen('--session='));
        }

        fwrite(STDERR, sprintf("Invalid reset option(s): %s\n", implode(' ', $args)));

        return null;
    }
}
