<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Repositories\Sqlite\MigrationRunner;
use Override;

final readonly class MigrateCommand implements CommandInterface
{
    public function __construct(
        private MigrationRunner $runner,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'migrate';
    }

    #[Override]
    public function description(): string
    {
        return 'Apply pending SQLite schema migrations atomically.';
    }

    #[Override]
    public function execute(array $args): int
    {
        if ($args !== []) {
            fwrite(STDERR, sprintf("Unexpected arguments for migrate: %s\n", implode(' ', $args)));
            return 1;
        }

        $applied = $this->runner->migrate();
        if ($applied === []) {
            fwrite(STDOUT, "Schema is already up to date.\n");
            return 0;
        }

        foreach ($applied as $version) {
            fwrite(STDOUT, sprintf("Applied migration: %s\n", $version));
        }

        return 0;
    }
}
