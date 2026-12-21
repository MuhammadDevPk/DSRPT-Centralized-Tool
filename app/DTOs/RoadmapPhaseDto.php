<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class RoadmapPhaseDto
{
    /**
     * @param list<string> $items
     */
    public function __construct(
        public string $windowLabel,
        public string $title,
        public string $owner,
        public string $status,
        public array $items,
        public string $riskGuardrail,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'window_label' => $this->windowLabel,
            'title' => $this->title,
            'owner' => $this->owner,
            'status' => $this->status,
            'items' => $this->items,
            'risk_guardrail' => $this->riskGuardrail,
        ];
    }
}
