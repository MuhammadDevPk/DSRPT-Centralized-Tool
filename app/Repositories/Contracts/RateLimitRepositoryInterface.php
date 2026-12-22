<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

interface RateLimitRepositoryInterface
{
    /**
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    public function hit(string $bucketKey, int $limit, int $windowSeconds, int $now): array;

    public function pruneExpired(int $now): int;
}
