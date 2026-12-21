<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\AlertChannel;
use App\Enums\IncidentSeverity;

final readonly class AlertRecord
{
    public function __construct(
        public int $id,
        public string $dedupeKey,
        public string $serviceSlug,
        public IncidentSeverity $severity,
        public AlertChannel $channel,
        public string $routedTo,
        public bool $saraInterrupted,
        public string $summary,
        public string $createdAt,
    ) {
    }

    public function routingBadge(): string
    {
        return sprintf(
            "Alert routed to: %s · Sara's Inbox: %d interruptions",
            $this->routedTo,
            $this->saraInterrupted ? 1 : 0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'dedupe_key' => $this->dedupeKey,
            'service_slug' => $this->serviceSlug,
            'severity' => $this->severity->value,
            'channel' => $this->channel->value,
            'channel_label' => $this->channel->label(),
            'routed_to' => $this->routedTo,
            'sara_interrupted' => $this->saraInterrupted,
            'routing_badge' => $this->routingBadge(),
            'summary' => $this->summary,
            'created_at' => $this->createdAt,
        ];
    }
}
