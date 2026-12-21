<?php

declare(strict_types=1);

namespace App\Enums;

enum IncidentStatus: string
{
    case Open = 'open';
    case Mitigated = 'mitigated';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Mitigated => 'Mitigated (Zero Downtime)',
            self::Resolved => 'Resolved',
        };
    }
}
