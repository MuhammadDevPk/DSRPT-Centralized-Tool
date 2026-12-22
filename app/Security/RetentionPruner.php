<?php

declare(strict_types=1);

namespace App\Security;

use App\Repositories\Sqlite\SqliteConnection;
use App\Support\Clock;
use App\Support\Config;
use PDO;

final readonly class RetentionPruner
{
    public function __construct(
        private SqliteConnection $connection,
        private Config $config,
        private Clock $clock,
    ) {
    }

    /**
     * @return array{demo_sessions: int, error_events: int, ai_gateway_logs: int, alerts: int, incidents: int, rate_limits: int}
     */
    public function prune(): array
    {
        $sessionCutoff = $this->clock->minusSecondsUtcIso(
            max(5, $this->config->int('security.retention.demo_session_inactive_minutes', 30)) * 60,
        );
        $errorCutoff = $this->clock->minusDaysUtcIso(max(1, $this->config->int('security.retention.error_events_days', 30)));
        $aiLogCutoff = $this->clock->minusDaysUtcIso(max(1, $this->config->int('security.retention.ai_gateway_logs_days', 30)));
        $alertCutoff = $this->clock->minusDaysUtcIso(max(1, $this->config->int('security.retention.alerts_days', 30)));
        $incidentCutoff = $this->clock->minusDaysUtcIso(max(1, $this->config->int('security.retention.incidents_days', 90)));
        $nowTimestamp = $this->clock->nowTimestamp();

        return $this->connection->transaction(function (PDO $pdo) use (
            $sessionCutoff,
            $errorCutoff,
            $aiLogCutoff,
            $alertCutoff,
            $incidentCutoff,
            $nowTimestamp,
        ): array {
            return [
                'demo_sessions' => $this->deleteIfTableExists($pdo, 'demo_sessions', 'last_seen_at < :cutoff', $sessionCutoff),
                'error_events' => $this->deleteIfTableExists($pdo, 'error_events', 'created_at < :cutoff', $errorCutoff),
                'ai_gateway_logs' => $this->deleteIfTableExists($pdo, 'ai_gateway_logs', 'created_at < :cutoff', $aiLogCutoff),
                'alerts' => $this->deleteIfTableExists($pdo, 'alerts', 'created_at < :cutoff', $alertCutoff),
                'incidents' => $this->deleteIfTableExists($pdo, 'incidents', 'opened_at < :cutoff', $incidentCutoff),
                'rate_limits' => $this->deleteIfTableExists($pdo, 'rate_limits', 'window_reset_at <= :cutoff', $nowTimestamp),
            ];
        });
    }

    private function deleteIfTableExists(PDO $pdo, string $table, string $whereClause, int|string $cutoff): int
    {
        $check = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
        $check->execute([':name' => $table]);
        if ($check->fetchColumn() === false) {
            return 0;
        }

        $stmt = $pdo->prepare('DELETE FROM ' . $table . ' WHERE ' . $whereClause);
        $stmt->execute([':cutoff' => $cutoff]);

        return $stmt->rowCount();
    }
}
