<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ServiceStatus;

final readonly class ServiceRecord
{
    public function __construct(
        public string $slug,
        public string $name,
        public string $category,
        public ServiceStatus $status,
        public string $productionToolMapping,
        public string $euResidencyNote,
        public ?int $sslDaysRemaining,
        public int $httpStatus,
        public int $syncProcessedCount,
        public int $syncExpectedCount,
        public int $syncDurationSec,
        public int $heartbeatIntervalMin,
        public string $lastHeartbeatAt,
        public string $summaryNote,
        public bool $claspGitManaged,
        public string $updatedAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'category' => $this->category,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'production_tool_mapping' => $this->productionToolMapping,
            'eu_residency_note' => $this->euResidencyNote,
            'ssl_days_remaining' => $this->sslDaysRemaining,
            'http_status' => $this->httpStatus,
            'sync_processed_count' => $this->syncProcessedCount,
            'sync_expected_count' => $this->syncExpectedCount,
            'sync_duration_sec' => $this->syncDurationSec,
            'heartbeat_interval_min' => $this->heartbeatIntervalMin,
            'last_heartbeat_at' => $this->lastHeartbeatAt,
            'summary_note' => $this->summaryNote,
            'clasp_git_managed' => $this->claspGitManaged,
            'updated_at' => $this->updatedAt,
        ];
    }
}
