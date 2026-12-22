<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\AlertRecord;

interface AlertRepositoryInterface
{
    /**
     * @return list<AlertRecord>
     */
    public function recent(string $sessionKey, int $limit = 12): array;

    public function existsRecentByDedupeKey(string $sessionKey, string $dedupeKey, string $sinceUtcIso): bool;

    public function record(string $sessionKey, AlertRecord $alert): AlertRecord;

    public function countSaraInterruptions(string $sessionKey): int;

    public function countSince(string $sessionKey, string $sinceUtcIso): int;
}
