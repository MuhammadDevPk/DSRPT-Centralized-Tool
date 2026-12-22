<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AiGatewayLogStatus;
use App\Enums\AlertChannel;
use App\Enums\DataTier;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Enums\ServiceStatus;
use App\Exceptions\DomainRuleException;
use App\Exceptions\StorageException;
use App\Repositories\Sqlite\SqliteConnection;
use App\Support\Clock;
use App\Support\Config;
use App\Support\Json;
use PDO;

final readonly class DsrptBaselineSeeder
{
    public const string DEFAULT_CLI_SESSION = 'cli-baseline-0001';

    public function __construct(
        private SqliteConnection $connection,
        private Config $config,
        private Clock $clock,
    ) {
    }

    public function seed(string $sessionKey = self::DEFAULT_CLI_SESSION, bool $fresh = false): bool
    {
        if (preg_match('/^[A-Za-z0-9_-]{8,64}$/', $sessionKey) !== 1) {
            throw new DomainRuleException('Invalid demo session identifier.', 400, 'INVALID_SESSION_KEY');
        }

        $nowIso = $this->clock->nowUtcIso();

        return $this->connection->transaction(function (PDO $pdo) use ($sessionKey, $fresh, $nowIso): bool {
            $this->assertSchemaReady($pdo);
            if (!$this->prepareSession($pdo, $sessionKey, $fresh, $nowIso)) {
                return false;
            }

            $this->seedServices($pdo, $sessionKey, $nowIso);
            $this->seedBaselineIncident($pdo, $sessionKey);
            $this->seedBaselineAlert($pdo, $sessionKey);
            $this->seedBaselineSentryEvent($pdo, $sessionKey);
            $this->seedAiGateway($pdo, $sessionKey, $nowIso);

            return true;
        });
    }

    private function assertSchemaReady(PDO $pdo): void
    {
        $stmt = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'demo_sessions' LIMIT 1");
        if ($stmt === false || $stmt->fetchColumn() === false) {
            throw new StorageException('Database schema is not initialized. Run "php bin/console migrate" first.');
        }
    }

    private function prepareSession(PDO $pdo, string $sessionKey, bool $fresh, string $nowIso): bool
    {
        $existsStmt = $pdo->prepare('SELECT 1 FROM demo_sessions WHERE session_key = :k LIMIT 1');
        $existsStmt->execute([':k' => $sessionKey]);
        if ($existsStmt->fetchColumn() !== false) {
            if (!$fresh) {
                $pdo->prepare('UPDATE demo_sessions SET last_seen_at = :now WHERE session_key = :k')
                    ->execute([':now' => $nowIso, ':k' => $sessionKey]);
                return false;
            }
            $pdo->prepare('DELETE FROM demo_sessions WHERE session_key = :k')->execute([':k' => $sessionKey]);
        }

        $pdo->prepare('INSERT INTO demo_sessions (session_key, created_at, last_seen_at) VALUES (:k, :c, :s)')
            ->execute([':k' => $sessionKey, ':c' => $nowIso, ':s' => $nowIso]);

        return true;
    }

    private function seedServices(PDO $pdo, string $sessionKey, string $nowIso): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO services (session_key, slug, name, category, status, production_tool_mapping,'
            . ' eu_residency_note, ssl_days_remaining, http_status, sync_processed_count, sync_expected_count,'
            . ' sync_duration_sec, heartbeat_interval_min, last_heartbeat_at, summary_note, clasp_git_managed, updated_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        );
        $catalog = $this->config->array('services.catalog');
        if ($catalog === []) {
            throw new StorageException('Services catalog configuration is empty.');
        }

        foreach ($catalog as $item) {
            if (!is_array($item)) {
                throw new StorageException('Each service catalog entry must be an array.');
            }
            $stmt->execute($this->serviceParams($sessionKey, $item, $nowIso));
        }
    }

    /**
     * @param array<mixed> $item
     * @return list<int|string|null>
     */
    private function serviceParams(string $sessionKey, array $item, string $nowIso): array
    {
        $ssl = $item['ssl_days_remaining'] ?? null;

        return [
            $sessionKey, $this->strField($item, 'slug'), $this->strField($item, 'name'),
            $this->strField($item, 'category'), ServiceStatus::Healthy->value,
            $this->strField($item, 'production_tool_mapping'), $this->strField($item, 'eu_residency_note'),
            is_int($ssl) ? $ssl : null, $this->intField($item, 'http_status'),
            $this->intField($item, 'sync_processed_count'), $this->intField($item, 'sync_expected_count'),
            $this->intField($item, 'sync_duration_sec'), $this->intField($item, 'heartbeat_interval_min'),
            $nowIso, $this->strField($item, 'summary_note'),
            ($item['clasp_git_managed'] ?? false) === true ? 1 : 0, $nowIso,
        ];
    }

    private function seedBaselineIncident(PDO $pdo, string $sessionKey): void
    {
        $pdo->prepare(
            'INSERT INTO incidents (session_key, incident_code, service_slug, severity, status, title,'
            . ' operational_detail, staff_impact, opened_at, resolved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $sessionKey, 'INC-BASE-001', 'master-papers-sheet', IncidentSeverity::Info->value,
            IncidentStatus::Resolved->value, 'Baseline heartbeat & EU monitoring calibration verified',
            'All 8 DSRPT services checked; Master Sheet synced 304/304 papers in 42s.',
            'Zero staff interruption', $this->clock->minusSecondsUtcIso(7200), $this->clock->minusSecondsUtcIso(6900),
        ]);
    }

    private function seedBaselineAlert(PDO $pdo, string $sessionKey): void
    {
        $maintainer = 'Maintainer (' . $this->config->string('app.personas.maintainer', 'Malik') . ')';
        $pdo->prepare(
            'INSERT INTO alerts (session_key, dedupe_key, service_slug, severity, channel,'
            . ' routed_to, sara_interrupted, summary, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)',
        )->execute([
            $sessionKey, 'baseline-calibration-check', 'master-papers-sheet', IncidentSeverity::Info->value,
            AlertChannel::MaintainerEmail->value, $maintainer,
            'Baseline calibration green: 8/8 services healthy across EU monitors.', $this->clock->minusSecondsUtcIso(6900),
        ]);
    }

    private function seedBaselineSentryEvent(PDO $pdo, string $sessionKey): void
    {
        $ctx = Json::encode([
            'service' => 'ojs-backend',
            'check' => 'before_send_redactor_verified',
            'pii_fields_present' => 0,
            'dsn_region' => 'de.sentry.io',
        ]);
        $pdo->prepare(
            'INSERT INTO error_events (session_key, event_id, service_slug, scenario_code, dsn_region,'
            . ' exception_class, sanitized_message, sanitized_context_json, redactions_applied, data_tier, created_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)',
        )->execute([
            $sessionKey, 'evt-eu-base-0001', 'ojs-backend', 'baseline_redactor_probe', 'de.sentry.io',
            'Dsrpt\\Monitoring\\RedactorSelfCheck',
            'Sentry Frankfurt before_send redactor online — zero PII or manuscript bodies transmitted.',
            $ctx, DataTier::Tier1Operational->value, $this->clock->minusSecondsUtcIso(3600),
        ]);
    }

    private function seedAiGateway(PDO $pdo, string $sessionKey, string $nowIso): void
    {
        $activeModel = $this->config->string('ai_gateway.default_active_model', 'gpt-4.1-mini-eu');
        $backupModel = $this->config->string('ai_gateway.default_backup_model', 'gpt-4o-mini-eu');
        $spentMicros = $this->seedAiBaselineLogs($pdo, $sessionKey, $activeModel);

        $pdo->prepare(
            'INSERT INTO ai_gateway_state (session_key, active_model, backup_model, retired_model, endpoint_host,'
            . ' store_disabled, zdr_enforced, failover_active, daily_budget_eur_micros, daily_spent_eur_micros, updated_at)'
            . ' VALUES (?, ?, ?, NULL, ?, 1, 1, 0, ?, ?, ?)',
        )->execute([
            $sessionKey, $activeModel, $backupModel,
            $this->config->string('ai_gateway.endpoint_host', 'eu.api.openai.com'),
            $this->config->int('ai_gateway.daily_budget_eur_micros', 5000000), $spentMicros, $nowIso,
        ]);
    }

    private function seedAiBaselineLogs(PDO $pdo, string $sessionKey, string $activeModel): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO ai_gateway_logs (session_key, request_id, tool_id, model_id, fallback_from_model, status,'
            . ' http_status, latency_ms, tokens, cost_eur_micros, pii_redactions_applied, store_flag_false, endpoint_region, created_at)'
            . ' VALUES (?, ?, ?, ?, NULL, ?, 200, ?, ?, ?, 0, 1, ?, ?)',
        );
        $region = $this->config->string('ai_gateway.endpoint_region', 'EU (eu.api.openai.com)');
        $rate = $this->modelRateMicros($activeModel);
        $index = 1;
        $totalSpent = 0;

        foreach ($this->config->array('ai_gateway.connected_tools') as $toolId => $meta) {
            $tokens = is_array($meta) ? $this->intField($meta, 'typical_tokens', 500) : 500;
            $cost = (int) round(($tokens / 1000) * $rate);
            $totalSpent += $cost;
            $stmt->execute([
                $sessionKey, sprintf('req-eu-base-%04d', $index), (string) $toolId, $activeModel,
                AiGatewayLogStatus::Ok->value, 360 + ($index * 25), $tokens, $cost, $region,
                $this->clock->minusSecondsUtcIso(900 * $index),
            ]);
            $index++;
        }

        return $totalSpent;
    }

    private function modelRateMicros(string $modelId): int
    {
        $models = $this->config->array('ai_gateway.models');
        $meta = $models[$modelId] ?? null;

        return is_array($meta) && is_int($meta['cost_per_1k_tokens_eur_micros'] ?? null)
            ? $meta['cost_per_1k_tokens_eur_micros']
            : 450;
    }

    /** @param array<mixed> $row */
    private function strField(array $row, string $key): string
    {
        $value = $row[$key] ?? null;

        return is_string($value) ? $value : throw new StorageException(sprintf('Expected string config field "%s".', $key));
    }

    /** @param array<mixed> $row */
    private function intField(array $row, string $key, ?int $default = null): int
    {
        $value = $row[$key] ?? $default;

        return is_int($value) ? $value : throw new StorageException(sprintf('Expected integer config field "%s".', $key));
    }
}
