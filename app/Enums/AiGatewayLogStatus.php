<?php

declare(strict_types=1);

namespace App\Enums;

enum AiGatewayLogStatus: string
{
    case Ok = 'ok';
    case FailoverOk = 'failover_ok';
    case Upstream404 = 'upstream_404';
    case CircuitOpen = 'circuit_open';

    public function label(): string
    {
        return match ($this) {
            self::Ok => '200 OK (EU Direct)',
            self::FailoverOk => '200 OK (Auto-Failover)',
            self::Upstream404 => '404 Retired Model',
            self::CircuitOpen => 'Blocked (Budget/Quota Guard)',
        };
    }
}
