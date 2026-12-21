<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\DsrptBaselineSeeder;
use Override;

final readonly class SeedCommand implements CommandInterface
{
    public function __construct(
        private DsrptBaselineSeeder $seeder,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'seed';
    }

    #[Override]
    public function description(): string
    {
        return 'Seed deterministic 8-service DSRPT baseline (--fresh, --if-empty, --session=<key>).';
    }

    #[Override]
    public function execute(array $args): int
    {
        $parsed = $this->parseArgs($args);
        if ($parsed === null) {
            return 1;
        }

        $seeded = $this->seeder->seed($parsed['session'], $parsed['fresh']);
        $message = $seeded
            ? sprintf("Seeded DSRPT baseline for session \"%s\" (8 services healthy).\n", $parsed['session'])
            : sprintf("Session \"%s\" already seeded (skipped; use --fresh to rebuild).\n", $parsed['session']);
        fwrite(STDOUT, $message);

        return 0;
    }

    /**
     * @param list<string> $args
     * @return array{fresh: bool, session: string}|null
     */
    private function parseArgs(array $args): ?array
    {
        $state = ['fresh' => false, 'if_empty' => false, 'session' => DsrptBaselineSeeder::DEFAULT_CLI_SESSION];

        foreach ($args as $arg) {
            $state = $this->applyArg($arg, $state);
            if ($state === null) {
                return null;
            }
        }

        if ($state['fresh'] && $state['if_empty']) {
            fwrite(STDERR, "Options --fresh and --if-empty cannot be combined.\n");
            return null;
        }

        return ['fresh' => $state['fresh'], 'session' => $state['session']];
    }

    /**
     * @param array{fresh: bool, if_empty: bool, session: string} $state
     * @return array{fresh: bool, if_empty: bool, session: string}|null
     */
    private function applyArg(string $arg, array $state): ?array
    {
        if ($arg === '--fresh') {
            $state['fresh'] = true;
            return $state;
        }
        if ($arg === '--if-empty') {
            $state['if_empty'] = true;
            return $state;
        }
        if (str_starts_with($arg, '--session=')) {
            $state['session'] = substr($arg, strlen('--session='));
            return $state;
        }

        fwrite(STDERR, sprintf("Unknown seed option: %s\n", $arg));

        return null;
    }
}
