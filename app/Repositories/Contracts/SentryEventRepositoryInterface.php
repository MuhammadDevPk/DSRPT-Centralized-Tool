<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\SentryEventRecord;

interface SentryEventRepositoryInterface
{
    /**
     * @return list<SentryEventRecord>
     */
    public function recent(string $sessionKey, int $limit = 10): array;

    public function record(string $sessionKey, SentryEventRecord $event): SentryEventRecord;

    public function countTotal(string $sessionKey): int;
}
