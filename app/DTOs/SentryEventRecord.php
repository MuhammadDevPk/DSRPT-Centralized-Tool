<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\DataTier;

final readonly class SentryEventRecord
{
    public function __construct(
        public int $id,
        public string $eventId,
        public string $serviceSlug,
        public string $scenarioCode,
        public string $dsnRegion,
        public string $exceptionClass,
        public string $sanitizedMessage,
        public string $sanitizedContextJson,
        public int $redactionsApplied,
        public DataTier $dataTier,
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
            'event_id' => $this->eventId,
            'service_slug' => $this->serviceSlug,
            'scenario_code' => $this->scenarioCode,
            'dsn_region' => $this->dsnRegion,
            'exception_class' => $this->exceptionClass,
            'sanitized_message' => $this->sanitizedMessage,
            'sanitized_context_json' => $this->sanitizedContextJson,
            'redactions_applied' => $this->redactionsApplied,
            'data_tier' => $this->dataTier->value,
            'data_tier_label' => $this->dataTier->label(),
            'persisted' => true,
            'created_at' => $this->createdAt,
        ];
    }
}
