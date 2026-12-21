<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class AiFailoverResult
{
    /**
     * @param array<string, mixed> $outboundSpec
     */
    public function __construct(
        public AiGatewayState $state,
        public AiGatewayLogRecord $upstreamFailureLog,
        public AiGatewayLogRecord $failoverSuccessLog,
        public IncidentRecord $incident,
        public ?AlertRecord $alert,
        public array $outboundSpec,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'state' => $this->state->toArray(),
            'upstream_failure_log' => $this->upstreamFailureLog->toArray(),
            'failover_success_log' => $this->failoverSuccessLog->toArray(),
            'incident' => $this->incident->toArray(),
            'alert' => $this->alert?->toArray(),
            'outbound_spec' => $this->outboundSpec,
        ];
    }
}
