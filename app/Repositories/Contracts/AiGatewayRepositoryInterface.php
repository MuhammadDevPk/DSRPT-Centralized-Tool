<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\AiGatewayLogRecord;
use App\DTOs\AiGatewayState;

interface AiGatewayRepositoryInterface
{
    public function getState(string $sessionKey): AiGatewayState;

    public function updateState(string $sessionKey, AiGatewayState $state): void;

    public function recordLog(string $sessionKey, AiGatewayLogRecord $log): AiGatewayLogRecord;

    /**
     * @return list<AiGatewayLogRecord>
     */
    public function recentLogs(string $sessionKey, int $limit = 12): array;

    public function countToolRequestsSince(string $sessionKey, string $toolId, string $sinceUtcIso): int;
}
