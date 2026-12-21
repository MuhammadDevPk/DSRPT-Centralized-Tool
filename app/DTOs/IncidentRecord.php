<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;

final readonly class IncidentRecord
{
    public function __construct(
        public int $id,
        public string $incidentCode,
        public string $serviceSlug,
        public IncidentSeverity $severity,
        public IncidentStatus $status,
        public string $title,
        public string $operationalDetail,
        public string $staffImpact,
        public string $openedAt,
        public ?string $resolvedAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'incident_code' => $this->incidentCode,
            'service_slug' => $this->serviceSlug,
            'severity' => $this->severity->value,
            'severity_label' => $this->severity->label(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'title' => $this->title,
            'operational_detail' => $this->operationalDetail,
            'staff_impact' => $this->staffImpact,
            'opened_at' => $this->openedAt,
            'resolved_at' => $this->resolvedAt,
        ];
    }
}
