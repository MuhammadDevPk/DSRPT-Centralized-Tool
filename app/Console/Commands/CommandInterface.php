<?php

declare(strict_types=1);

namespace App\Console\Commands;

interface CommandInterface
{
    public function name(): string;

    public function description(): string;

    /**
     * @param list<string> $args
     */
    public function execute(array $args): int;
}
