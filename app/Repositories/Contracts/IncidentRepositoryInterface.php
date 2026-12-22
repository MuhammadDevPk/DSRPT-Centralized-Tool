<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\IncidentRecord;

interface IncidentRepositoryInterface
{
    /**
     * @return list<IncidentRecord>
     */
    public function recent(string $sessionKey, int $limit = 10): array;

    public function create(string $sessionKey, IncidentRecord $incident): IncidentRecord;

    public function resolveOpenForService(string $sessionKey, string $serviceSlug, string $resolvedAtUtc): int;

    /**
     * @return array{open: int, mitigated: int, resolved: int}
     */
    public function countByStatus(string $sessionKey): array;
}
