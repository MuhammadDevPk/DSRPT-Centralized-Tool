<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\Sqlite\SqliteConnection;
use App\Support\Clock;

final readonly class HealthCheckService
{
    public function __construct(
        private SqliteConnection $connection,
        private Clock $clock,
    ) {
    }

    /**
     * Stateless read-only storage health probe for Uptime Kuma EU (zero sessions/cookies).
     *
     * @return array{status: string, storage: string, privacy_mode: string, timestamp_utc: string}
     */
    public function probe(): array
    {
        $pragmas = $this->connection->pragmas();
        $mode = $pragmas['journal_mode'] ?? 'unknown';
        $journalMode = is_string($mode) && $mode !== '' ? strtolower($mode) : 'unknown';

        return [
            'status' => 'ok',
            'storage' => 'sqlite_' . $journalMode,
            'privacy_mode' => 'tier_0_1_only',
            'timestamp_utc' => $this->clock->nowUtcIso(),
        ];
    }
}
