<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ValidationException;
use App\Support\Config;

final readonly class AiGatewayCatalog
{
    public function __construct(
        private Config $config,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function requireToolMeta(string $toolId): array
    {
        $tools = $this->config->array('ai_gateway.connected_tools');
        $meta = $tools[$toolId] ?? null;
        if (!is_array($meta)) {
            throw new ValidationException(['tool_id' => ['Tool is not registered on the EU AI Gateway allowlist.']]);
        }

        /** @var array<string, mixed> $meta */
        return $meta;
    }

    public function assertApprovedModel(string $modelId): void
    {
        $models = $this->config->array('ai_gateway.models');
        if (!array_key_exists($modelId, $models)) {
            throw new ValidationException(['model_id' => ['Model is not on the approved EU AI Gateway allowlist.']]);
        }
    }

    /**
     * @return list<string>
     */
    public function connectedToolIds(): array
    {
        return array_values(array_filter(array_keys($this->config->array('ai_gateway.connected_tools')), 'is_string'));
    }

    public function pickDistinctBackupModel(string $activeModel, string $avoidModel): string
    {
        $modelIds = array_values(array_filter(array_keys($this->config->array('ai_gateway.models')), 'is_string'));
        foreach ($modelIds as $candidate) {
            if ($candidate !== $activeModel && $candidate !== $avoidModel) {
                return $candidate;
            }
        }
        foreach ($modelIds as $candidate) {
            if ($candidate !== $activeModel) {
                return $candidate;
            }
        }

        return $activeModel;
    }

    /**
     * @param array<string, mixed> $toolMeta
     */
    public function dailyQuota(array $toolMeta): int
    {
        $raw = $toolMeta['daily_request_quota'] ?? null;

        return is_int($raw) ? max(1, $raw) : 200;
    }

    /**
     * @param array<string, mixed> $toolMeta
     */
    public function typicalTokens(array $toolMeta): int
    {
        $raw = $toolMeta['typical_tokens'] ?? null;

        return is_int($raw) ? max(50, $raw) : 500;
    }

    public function estimateCostMicros(string $modelId, int $tokens): int
    {
        $rate = $this->modelIntField($modelId, 'cost_per_1k_tokens_eur_micros', 450);

        return (int) round(($tokens / 1000) * $rate);
    }

    public function latencyMs(string $modelId): int
    {
        return $this->modelIntField($modelId, 'default_latency_ms', 400);
    }

    public function serviceSlugForTool(string $toolId): string
    {
        return in_array($toolId, ['netlify-paper-check', 'master-papers-sheet', 'editorial-reminders'], true)
            ? $toolId
            : 'netlify-paper-check';
    }

    public function endpointUrl(): string
    {
        return $this->config->string('ai_gateway.endpoint_url', 'https://eu.api.openai.com/v1/responses');
    }

    public function endpointRegion(): string
    {
        return $this->config->string('ai_gateway.endpoint_region', 'EU (eu.api.openai.com)');
    }

    private function modelIntField(string $modelId, string $field, int $default): int
    {
        $models = $this->config->array('ai_gateway.models');
        $meta = $models[$modelId] ?? null;
        if (!is_array($meta)) {
            return $default;
        }

        $value = $meta[$field] ?? null;

        return is_int($value) ? $value : $default;
    }
}
