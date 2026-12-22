<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\ServiceHeartbeatUpdate;
use App\DTOs\ServiceRecord;

interface ServiceRepositoryInterface
{
    /**
     * @return list<ServiceRecord>
     */
    public function all(string $sessionKey): array;

    public function findBySlug(string $sessionKey, string $slug): ?ServiceRecord;

    public function updateHeartbeatState(
        string $sessionKey,
        string $slug,
        ServiceHeartbeatUpdate $update,
    ): ServiceRecord;

    /**
     * @return array{healthy: int, degraded: int, critical: int}
     */
    public function countByStatus(string $sessionKey): array;

    public function touchSession(string $sessionKey, string $nowUtcIso): void;
}
