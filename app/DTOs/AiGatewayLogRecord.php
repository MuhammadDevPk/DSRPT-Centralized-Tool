<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\AiGatewayLogStatus;

final readonly class AiGatewayLogRecord
{
    public function __construct(
        public int $id,
        public string $requestId,
        public string $toolId,
        public string $modelId,
        public ?string $fallbackFromModel,
        public AiGatewayLogStatus $status,
        public int $httpStatus,
        public int $latencyMs,
        public int $tokens,
        public int $costEurMicros,
        public int $piiRedactionsApplied,
        public bool $storeFlagFalse,
        public string $endpointRegion,
        public string $createdAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'request_id' => $this->requestId,
            'tool_id' => $this->toolId,
            'model_id' => $this->modelId,
            'fallback_from_model' => $this->fallbackFromModel,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'http_status' => $this->httpStatus,
            'latency_ms' => $this->latencyMs,
            'tokens' => $this->tokens,
            'cost_eur_micros' => $this->costEurMicros,
            'cost_eur' => number_format($this->costEurMicros / 1_000_000, 4, '.', ''),
            'pii_redactions_applied' => $this->piiRedactionsApplied,
            'store_flag_false' => $this->storeFlagFalse,
            'endpoint_region' => $this->endpointRegion,
            'created_at' => $this->createdAt,
        ];
    }
}
