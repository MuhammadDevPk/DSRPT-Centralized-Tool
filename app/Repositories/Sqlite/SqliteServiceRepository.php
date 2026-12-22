<?php

declare(strict_types=1);

namespace App\Repositories\Sqlite;

use App\DTOs\ServiceHeartbeatUpdate;
use App\DTOs\ServiceRecord;
use App\Enums\ServiceStatus;
use App\Exceptions\NotFoundException;
use App\Repositories\Contracts\ServiceRepositoryInterface;
use Override;
use PDO;

final readonly class SqliteServiceRepository implements ServiceRepositoryInterface
{
    public function __construct(
        private SqliteConnection $connection,
    ) {
    }

    #[Override]
    public function all(string $sessionKey): array
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT slug, name, category, status, production_tool_mapping, eu_residency_note,'
            . ' ssl_days_remaining, http_status, sync_processed_count, sync_expected_count,'
            . ' sync_duration_sec, heartbeat_interval_min, last_heartbeat_at, summary_note,'
            . ' clasp_git_managed, updated_at FROM services WHERE session_key = :sk ORDER BY id ASC',
        );
        $stmt->execute([':sk' => $sessionKey]);

        $records = [];
        while (is_array($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            /** @var array<string, mixed> $row */
            $records[] = $this->hydrate($row);
        }

        return $records;
    }

    #[Override]
    public function findBySlug(string $sessionKey, string $slug): ?ServiceRecord
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT slug, name, category, status, production_tool_mapping, eu_residency_note,'
            . ' ssl_days_remaining, http_status, sync_processed_count, sync_expected_count,'
            . ' sync_duration_sec, heartbeat_interval_min, last_heartbeat_at, summary_note,'
            . ' clasp_git_managed, updated_at FROM services WHERE session_key = :sk AND slug = :slug LIMIT 1',
        );
        $stmt->execute([':sk' => $sessionKey, ':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        /** @var array<string, mixed> $row */
        return $this->hydrate($row);
    }

    #[Override]
    public function updateHeartbeatState(
        string $sessionKey,
        string $slug,
        ServiceHeartbeatUpdate $update,
    ): ServiceRecord {
        return $this->connection->transaction(function (PDO $pdo) use ($sessionKey, $slug, $update): ServiceRecord {
            $stmt = $pdo->prepare(
                'UPDATE services SET status = :status, http_status = :http, sync_processed_count = :proc,'
                . ' sync_expected_count = :exp, sync_duration_sec = :dur, last_heartbeat_at = :hb,'
                . ' summary_note = :note, updated_at = :upd WHERE session_key = :sk AND slug = :slug',
            );
            $stmt->execute([
                ':status' => $update->status->value,
                ':http' => $update->httpStatus,
                ':proc' => $update->syncProcessedCount,
                ':exp' => $update->syncExpectedCount,
                ':dur' => $update->syncDurationSec,
                ':hb' => $update->lastHeartbeatAt,
                ':note' => $update->summaryNote,
                ':upd' => $update->updatedAt,
                ':sk' => $sessionKey,
                ':slug' => $slug,
            ]);

            if ($stmt->rowCount() === 0) {
                throw new NotFoundException(sprintf('Service "%s" was not found for this session.', $slug));
            }

            $updated = $this->findBySlug($sessionKey, $slug);
            if ($updated === null) {
                throw new NotFoundException(sprintf('Service "%s" could not be reloaded.', $slug));
            }

            return $updated;
        });
    }

    #[Override]
    public function countByStatus(string $sessionKey): array
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT status, COUNT(*) AS total FROM services WHERE session_key = :sk GROUP BY status',
        );
        $stmt->execute([':sk' => $sessionKey]);

        $counts = ['healthy' => 0, 'degraded' => 0, 'critical' => 0];
        while (is_array($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            /** @var array<string, mixed> $row */
            $status = RowHydrator::str($row, 'status');
            if (array_key_exists($status, $counts)) {
                $counts[$status] = RowHydrator::int($row, 'total');
            }
        }

        return $counts;
    }

    #[Override]
    public function touchSession(string $sessionKey, string $nowUtcIso): void
    {
        $this->connection->transaction(static function (PDO $pdo) use ($sessionKey, $nowUtcIso): void {
            $stmt = $pdo->prepare('UPDATE demo_sessions SET last_seen_at = :now WHERE session_key = :sk');
            $stmt->execute([':now' => $nowUtcIso, ':sk' => $sessionKey]);
        });
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): ServiceRecord
    {
        return new ServiceRecord(
            RowHydrator::str($row, 'slug'),
            RowHydrator::str($row, 'name'),
            RowHydrator::str($row, 'category'),
            ServiceStatus::from(RowHydrator::str($row, 'status')),
            RowHydrator::str($row, 'production_tool_mapping'),
            RowHydrator::str($row, 'eu_residency_note'),
            RowHydrator::nullableInt($row, 'ssl_days_remaining'),
            RowHydrator::int($row, 'http_status'),
            RowHydrator::int($row, 'sync_processed_count'),
            RowHydrator::int($row, 'sync_expected_count'),
            RowHydrator::int($row, 'sync_duration_sec'),
            RowHydrator::int($row, 'heartbeat_interval_min'),
            RowHydrator::str($row, 'last_heartbeat_at'),
            RowHydrator::str($row, 'summary_note'),
            RowHydrator::bool($row, 'clasp_git_managed'),
            RowHydrator::str($row, 'updated_at'),
        );
    }
}
