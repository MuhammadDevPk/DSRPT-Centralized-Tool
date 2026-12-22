<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ServiceStatus;

final readonly class ServiceHeartbeatUpdate
{
    public function __construct(
        public ServiceStatus $status,
        public int $httpStatus,
        public int $syncProcessedCount,
        public int $syncExpectedCount,
        public int $syncDurationSec,
        public string $lastHeartbeatAt,
        public string $summaryNote,
        public string $updatedAt,
    ) {
    }
}
