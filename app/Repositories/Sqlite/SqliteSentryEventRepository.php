<?php

declare(strict_types=1);

namespace App\Repositories\Sqlite;

use App\DTOs\SentryEventRecord;
use App\Enums\DataTier;
use App\Exceptions\DomainRuleException;
use App\Repositories\Contracts\SentryEventRepositoryInterface;
use Override;
use PDO;

final readonly class SqliteSentryEventRepository implements SentryEventRepositoryInterface
{
    public function __construct(
        private SqliteConnection $connection,
    ) {
    }

    #[Override]
    public function recent(string $sessionKey, int $limit = 10): array
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT id, event_id, service_slug, scenario_code, dsn_region, exception_class,'
            . ' sanitized_message, sanitized_context_json, redactions_applied, data_tier, created_at'
            . ' FROM error_events WHERE session_key = :sk ORDER BY created_at DESC, id DESC LIMIT :lim',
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
    public function record(string $sessionKey, SentryEventRecord $event): SentryEventRecord
    {
        if (!$event->dataTier->permittedInOpsStorage() || $event->dsnRegion !== 'de.sentry.io') {
            throw new DomainRuleException('Only Tier 0/1 redacted events targeting de.sentry.io may be stored.', 409, 'DSGVO_POLICY_VIOLATION');
        }

        if ($event->sanitizedContextJson === '' || !json_validate($event->sanitizedContextJson)) {
            throw new DomainRuleException('Sentry sanitized context must be valid JSON.', 422, 'INVALID_SENTRY_CONTEXT');
        }

        return $this->connection->transaction(static function (PDO $pdo) use ($sessionKey, $event): SentryEventRecord {
            $stmt = $pdo->prepare(
                'INSERT INTO error_events (session_key, event_id, service_slug, scenario_code, dsn_region,'
                . ' exception_class, sanitized_message, sanitized_context_json, redactions_applied, data_tier, created_at)'
                . ' VALUES (:sk, :eid, :slug, :sc, :dsn, :cls, :msg, :ctx, :red, :tier, :created)',
            );
            $stmt->execute([
                ':sk' => $sessionKey,
                ':eid' => $event->eventId,
                ':slug' => $event->serviceSlug,
                ':sc' => $event->scenarioCode,
                ':dsn' => $event->dsnRegion,
                ':cls' => $event->exceptionClass,
                ':msg' => $event->sanitizedMessage,
                ':ctx' => $event->sanitizedContextJson,
                ':red' => $event->redactionsApplied,
                ':tier' => $event->dataTier->value,
                ':created' => $event->createdAt,
            ]);

            return new SentryEventRecord(
                RowHydrator::insertId($pdo),
                $event->eventId,
                $event->serviceSlug,
                $event->scenarioCode,
                $event->dsnRegion,
                $event->exceptionClass,
                $event->sanitizedMessage,
                $event->sanitizedContextJson,
                $event->redactionsApplied,
                $event->dataTier,
                $event->createdAt,
            );
        });
    }

    #[Override]
    public function countTotal(string $sessionKey): int
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT COUNT(*) AS total FROM error_events WHERE session_key = :sk',
        );
        $stmt->execute([':sk' => $sessionKey]);

        return RowHydrator::fetchCount($stmt);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): SentryEventRecord
    {
        return new SentryEventRecord(
            RowHydrator::int($row, 'id'),
            RowHydrator::str($row, 'event_id'),
            RowHydrator::str($row, 'service_slug'),
            RowHydrator::str($row, 'scenario_code'),
            RowHydrator::str($row, 'dsn_region'),
            RowHydrator::str($row, 'exception_class'),
            RowHydrator::str($row, 'sanitized_message'),
            RowHydrator::str($row, 'sanitized_context_json'),
            RowHydrator::int($row, 'redactions_applied'),
            DataTier::from(RowHydrator::str($row, 'data_tier')),
            RowHydrator::str($row, 'created_at'),
        );
    }
}
