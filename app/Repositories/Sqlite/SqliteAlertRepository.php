<?php

declare(strict_types=1);

namespace App\Repositories\Sqlite;

use App\DTOs\AlertRecord;
use App\Enums\AlertChannel;
use App\Enums\IncidentSeverity;
use App\Exceptions\DomainRuleException;
use App\Repositories\Contracts\AlertRepositoryInterface;
use Override;
use PDO;

final readonly class SqliteAlertRepository implements AlertRepositoryInterface
{
    public function __construct(
        private SqliteConnection $connection,
    ) {
    }

    #[Override]
    public function recent(string $sessionKey, int $limit = 12): array
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT id, dedupe_key, service_slug, severity, channel, routed_to, sara_interrupted,'
            . ' summary, created_at FROM alerts WHERE session_key = :sk ORDER BY created_at DESC, id DESC LIMIT :lim',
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
    public function existsRecentByDedupeKey(string $sessionKey, string $dedupeKey, string $sinceUtcIso): bool
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT 1 FROM alerts WHERE session_key = :sk AND dedupe_key = :dk AND created_at >= :since LIMIT 1',
        );
        $stmt->execute([':sk' => $sessionKey, ':dk' => $dedupeKey, ':since' => $sinceUtcIso]);

        return $stmt->fetchColumn() !== false;
    }

    #[Override]
    public function record(string $sessionKey, AlertRecord $alert): AlertRecord
    {
        if ($alert->saraInterrupted) {
            throw new DomainRuleException('Maintainer-first policy forbids interrupting Sara.', 409, 'FOUNDER_INTERRUPTION_BLOCKED');
        }

        return $this->connection->transaction(static function (PDO $pdo) use ($sessionKey, $alert): AlertRecord {
            $stmt = $pdo->prepare(
                'INSERT INTO alerts (session_key, dedupe_key, service_slug, severity, channel,'
                . ' routed_to, sara_interrupted, summary, created_at)'
                . ' VALUES (:sk, :dk, :slug, :sev, :ch, :routed, 0, :sum, :created)',
            );
            $stmt->execute([
                ':sk' => $sessionKey,
                ':dk' => $alert->dedupeKey,
                ':slug' => $alert->serviceSlug,
                ':sev' => $alert->severity->value,
                ':ch' => $alert->channel->value,
                ':routed' => $alert->routedTo,
                ':sum' => $alert->summary,
                ':created' => $alert->createdAt,
            ]);

            return new AlertRecord(
                RowHydrator::insertId($pdo),
                $alert->dedupeKey,
                $alert->serviceSlug,
                $alert->severity,
                $alert->channel,
                $alert->routedTo,
                false,
                $alert->summary,
                $alert->createdAt,
            );
        });
    }

    #[Override]
    public function countSaraInterruptions(string $sessionKey): int
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT COUNT(*) AS total FROM alerts WHERE session_key = :sk AND sara_interrupted != 0',
        );
        $stmt->execute([':sk' => $sessionKey]);

        return RowHydrator::fetchCount($stmt);
    }

    #[Override]
    public function countSince(string $sessionKey, string $sinceUtcIso): int
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT COUNT(*) AS total FROM alerts WHERE session_key = :sk AND created_at >= :since',
        );
        $stmt->execute([':sk' => $sessionKey, ':since' => $sinceUtcIso]);

        return RowHydrator::fetchCount($stmt);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): AlertRecord
    {
        return new AlertRecord(
            RowHydrator::int($row, 'id'),
            RowHydrator::str($row, 'dedupe_key'),
            RowHydrator::str($row, 'service_slug'),
            IncidentSeverity::from(RowHydrator::str($row, 'severity')),
            AlertChannel::from(RowHydrator::str($row, 'channel')),
            RowHydrator::str($row, 'routed_to'),
            RowHydrator::bool($row, 'sara_interrupted'),
            RowHydrator::str($row, 'summary'),
            RowHydrator::str($row, 'created_at'),
        );
    }
}
