<?php

declare(strict_types=1);

namespace App\Repositories\Sqlite;

use App\DTOs\IncidentRecord;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Repositories\Contracts\IncidentRepositoryInterface;
use Override;
use PDO;

final readonly class SqliteIncidentRepository implements IncidentRepositoryInterface
{
    public function __construct(
        private SqliteConnection $connection,
    ) {
    }

    #[Override]
    public function recent(string $sessionKey, int $limit = 10): array
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT id, incident_code, service_slug, severity, status, title, operational_detail,'
            . ' staff_impact, opened_at, resolved_at FROM incidents'
            . ' WHERE session_key = :sk ORDER BY opened_at DESC, id DESC LIMIT :lim',
        );
        $stmt->bindValue(':sk', $sessionKey, PDO::PARAM_STR);
        $stmt->bindValue(':lim', RowHydrator::clampLimit($limit), PDO::PARAM_INT);
        $stmt->execute();

        $records = [];
        while (is_array($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            /** @var array<string, mixed> $row */
            $records[] = $this->hydrate($row);
        }

        return $records;
    }

    #[Override]
    public function create(string $sessionKey, IncidentRecord $incident): IncidentRecord
    {
        return $this->connection->transaction(static function (PDO $pdo) use ($sessionKey, $incident): IncidentRecord {
            $stmt = $pdo->prepare(
                'INSERT INTO incidents (session_key, incident_code, service_slug, severity, status,'
                . ' title, operational_detail, staff_impact, opened_at, resolved_at)'
                . ' VALUES (:sk, :code, :slug, :sev, :st, :title, :det, :imp, :open, :res)',
            );
            $stmt->execute([
                ':sk' => $sessionKey,
                ':code' => $incident->incidentCode,
                ':slug' => $incident->serviceSlug,
                ':sev' => $incident->severity->value,
                ':st' => $incident->status->value,
                ':title' => $incident->title,
                ':det' => $incident->operationalDetail,
                ':imp' => $incident->staffImpact,
                ':open' => $incident->openedAt,
                ':res' => $incident->resolvedAt,
            ]);

            $id = RowHydrator::insertId($pdo);

            return new IncidentRecord(
                $id,
                $incident->incidentCode,
                $incident->serviceSlug,
                $incident->severity,
                $incident->status,
                $incident->title,
                $incident->operationalDetail,
                $incident->staffImpact,
                $incident->openedAt,
                $incident->resolvedAt,
            );
        });
    }

    #[Override]
    public function resolveOpenForService(string $sessionKey, string $serviceSlug, string $resolvedAtUtc): int
    {
        return $this->connection->transaction(static function (PDO $pdo) use ($sessionKey, $serviceSlug, $resolvedAtUtc): int {
            $stmt = $pdo->prepare(
                "UPDATE incidents SET status = 'resolved', resolved_at = :res"
                . " WHERE session_key = :sk AND service_slug = :slug AND status = 'open'",
            );
            $stmt->execute([':res' => $resolvedAtUtc, ':sk' => $sessionKey, ':slug' => $serviceSlug]);

            return $stmt->rowCount();
        });
    }

    #[Override]
    public function countByStatus(string $sessionKey): array
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT status, COUNT(*) AS total FROM incidents WHERE session_key = :sk GROUP BY status',
        );
        $stmt->execute([':sk' => $sessionKey]);

        $counts = ['open' => 0, 'mitigated' => 0, 'resolved' => 0];
        while (is_array($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            /** @var array<string, mixed> $row */
            $status = RowHydrator::str($row, 'status');
            if (array_key_exists($status, $counts)) {
                $counts[$status] = RowHydrator::int($row, 'total');
            }
        }

        return $counts;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): IncidentRecord
    {
        return new IncidentRecord(
            RowHydrator::int($row, 'id'),
            RowHydrator::str($row, 'incident_code'),
            RowHydrator::str($row, 'service_slug'),
            IncidentSeverity::from(RowHydrator::str($row, 'severity')),
            IncidentStatus::from(RowHydrator::str($row, 'status')),
            RowHydrator::str($row, 'title'),
            RowHydrator::str($row, 'operational_detail'),
            RowHydrator::str($row, 'staff_impact'),
            RowHydrator::str($row, 'opened_at'),
            RowHydrator::nullableStr($row, 'resolved_at'),
        );
    }
}
