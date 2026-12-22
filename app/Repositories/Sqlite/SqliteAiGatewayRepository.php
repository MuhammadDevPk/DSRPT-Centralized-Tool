<?php

declare(strict_types=1);

namespace App\Repositories\Sqlite;

use App\DTOs\AiGatewayLogRecord;
use App\DTOs\AiGatewayState;
use App\Enums\AiGatewayLogStatus;
use App\Exceptions\DomainRuleException;
use App\Exceptions\NotFoundException;
use App\Repositories\Contracts\AiGatewayRepositoryInterface;
use Override;
use PDO;

final readonly class SqliteAiGatewayRepository implements AiGatewayRepositoryInterface
{
    public function __construct(
        private SqliteConnection $connection,
    ) {
    }

    #[Override]
    public function getState(string $sessionKey): AiGatewayState
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT active_model, backup_model, retired_model, endpoint_host, store_disabled,'
            . ' zdr_enforced, failover_active, daily_budget_eur_micros, daily_spent_eur_micros, updated_at'
            . ' FROM ai_gateway_state WHERE session_key = :sk LIMIT 1',
        );
        $stmt->execute([':sk' => $sessionKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            throw new NotFoundException('AI Gateway state not found for this demo session.');
        }

        /** @var array<string, mixed> $row */
        return new AiGatewayState(
            RowHydrator::str($row, 'active_model'),
            RowHydrator::str($row, 'backup_model'),
            RowHydrator::nullableStr($row, 'retired_model'),
            RowHydrator::str($row, 'endpoint_host'),
            RowHydrator::bool($row, 'store_disabled'),
            RowHydrator::bool($row, 'zdr_enforced'),
            RowHydrator::bool($row, 'failover_active'),
            RowHydrator::int($row, 'daily_budget_eur_micros'),
            RowHydrator::int($row, 'daily_spent_eur_micros'),
            RowHydrator::str($row, 'updated_at'),
        );
    }

    #[Override]
    public function updateState(string $sessionKey, AiGatewayState $state): void
    {
        $this->assertValidStatePolicy($state);

        $this->connection->transaction(static function (PDO $pdo) use ($sessionKey, $state): void {
            $stmt = $pdo->prepare(
                'UPDATE ai_gateway_state SET active_model = :act, backup_model = :bkp, retired_model = :ret,'
                . ' failover_active = :failover, daily_budget_eur_micros = :budget,'
                . ' daily_spent_eur_micros = :spent, updated_at = :upd WHERE session_key = :sk',
            );
            $stmt->execute([
                ':act' => $state->activeModel,
                ':bkp' => $state->backupModel,
                ':ret' => $state->retiredModel,
                ':failover' => $state->failoverActive ? 1 : 0,
                ':budget' => $state->dailyBudgetEurMicros,
                ':spent' => $state->dailySpentEurMicros,
                ':upd' => $state->updatedAt,
                ':sk' => $sessionKey,
            ]);

            if ($stmt->rowCount() === 0) {
                throw new NotFoundException('AI Gateway state not found for update.');
            }
        });
    }

    private function assertValidStatePolicy(AiGatewayState $state): void
    {
        if (!$state->storeDisabled || !$state->zdrEnforced || $state->endpointHost !== 'eu.api.openai.com') {
            throw new DomainRuleException('AI Gateway state must enforce EU residency, ZDR, and store=false.', 409, 'EU_AI_POLICY_VIOLATION');
        }

        if (trim($state->activeModel) === '' || trim($state->backupModel) === '') {
            throw new DomainRuleException('AI Gateway active and backup model identifiers are required.', 422, 'INVALID_MODEL_STATE');
        }
    }

    #[Override]
    public function recordLog(string $sessionKey, AiGatewayLogRecord $log): AiGatewayLogRecord
    {
        if (!$log->storeFlagFalse || !str_starts_with($log->endpointRegion, 'EU')) {
            throw new DomainRuleException('AI Gateway logs must enforce EU residency and store=false.', 409, 'EU_AI_POLICY_VIOLATION');
        }

        return $this->connection->transaction(function (PDO $pdo) use ($sessionKey, $log): AiGatewayLogRecord {
            $stmt = $pdo->prepare(
                'INSERT INTO ai_gateway_logs (session_key, request_id, tool_id, model_id, fallback_from_model,'
                . ' status, http_status, latency_ms, tokens, cost_eur_micros, pii_redactions_applied,'
                . ' store_flag_false, endpoint_region, created_at)'
                . ' VALUES (:sk, :rid, :tid, :mid, :fb, :st, :http, :lat, :tok, :cost, :pii, 1, :reg, :created)',
            );
            $stmt->execute([
                ':sk' => $sessionKey, ':rid' => $log->requestId, ':tid' => $log->toolId,
                ':mid' => $log->modelId, ':fb' => $log->fallbackFromModel, ':st' => $log->status->value,
                ':http' => $log->httpStatus, ':lat' => $log->latencyMs, ':tok' => $log->tokens,
                ':cost' => $log->costEurMicros, ':pii' => $log->piiRedactionsApplied,
                ':reg' => $log->endpointRegion, ':created' => $log->createdAt,
            ]);

            return $this->withInsertedId($log, RowHydrator::insertId($pdo));
        });
    }

    private function withInsertedId(AiGatewayLogRecord $log, int $id): AiGatewayLogRecord
    {
        return new AiGatewayLogRecord(
            $id, $log->requestId, $log->toolId, $log->modelId, $log->fallbackFromModel,
            $log->status, $log->httpStatus, $log->latencyMs, $log->tokens, $log->costEurMicros,
            $log->piiRedactionsApplied, true, $log->endpointRegion, $log->createdAt,
        );
    }

    #[Override]
    public function recentLogs(string $sessionKey, int $limit = 12): array
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT id, request_id, tool_id, model_id, fallback_from_model, status, http_status,'
            . ' latency_ms, tokens, cost_eur_micros, pii_redactions_applied, store_flag_false,'
            . ' endpoint_region, created_at FROM ai_gateway_logs'
            . ' WHERE session_key = :sk ORDER BY created_at DESC, id DESC LIMIT :lim',
        );
        $stmt->bindValue(':sk', $sessionKey, PDO::PARAM_STR);
        $stmt->bindValue(':lim', RowHydrator::clampLimit($limit), PDO::PARAM_INT);
        $stmt->execute();

        $records = [];
        while (is_array($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            /** @var array<string, mixed> $row */
            $records[] = $this->hydrateLog($row);
        }

        return $records;
    }

    #[Override]
    public function countToolRequestsSince(string $sessionKey, string $toolId, string $sinceUtcIso): int
    {
        $stmt = $this->connection->pdo()->prepare(
            'SELECT COUNT(*) AS total FROM ai_gateway_logs'
            . ' WHERE session_key = :sk AND tool_id = :tid AND created_at >= :since',
        );
        $stmt->execute([':sk' => $sessionKey, ':tid' => $toolId, ':since' => $sinceUtcIso]);

        return RowHydrator::fetchCount($stmt);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateLog(array $row): AiGatewayLogRecord
    {
        return new AiGatewayLogRecord(
            RowHydrator::int($row, 'id'),
            RowHydrator::str($row, 'request_id'),
            RowHydrator::str($row, 'tool_id'),
            RowHydrator::str($row, 'model_id'),
            RowHydrator::nullableStr($row, 'fallback_from_model'),
            AiGatewayLogStatus::from(RowHydrator::str($row, 'status')),
            RowHydrator::int($row, 'http_status'),
            RowHydrator::int($row, 'latency_ms'),
            RowHydrator::int($row, 'tokens'),
            RowHydrator::int($row, 'cost_eur_micros'),
            RowHydrator::int($row, 'pii_redactions_applied'),
            RowHydrator::bool($row, 'store_flag_false'),
            RowHydrator::str($row, 'endpoint_region'),
            RowHydrator::str($row, 'created_at'),
        );
    }
}
