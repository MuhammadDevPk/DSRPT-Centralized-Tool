<?php

declare(strict_types=1);

namespace App\Enums;

enum HeartbeatScenario: string
{
    case TimeoutPartial = 'timeout_partial';
    case MissedHeartbeat = 'missed_heartbeat';

    public function label(): string
    {
        return match ($this) {
            self::TimeoutPartial => '6-Minute Partial Sync Timeout (184/304 papers)',
            self::MissedHeartbeat => 'Missed Scheduled Heartbeat (>15m overdue)',
        };
    }
}
