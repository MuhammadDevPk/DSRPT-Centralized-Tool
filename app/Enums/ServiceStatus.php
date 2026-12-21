<?php

declare(strict_types=1);

namespace App\Enums;

enum ServiceStatus: string
{
    case Healthy = 'healthy';
    case Degraded = 'degraded';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Healthy => 'Healthy',
            self::Degraded => 'Degraded',
            self::Critical => 'Critical',
        };
    }

    public function isHealthy(): bool
    {
        return $this === self::Healthy;
    }
}
