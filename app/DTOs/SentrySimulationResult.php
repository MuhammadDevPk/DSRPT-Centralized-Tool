<?php

declare(strict_types=1);

namespace App\DTOs;

use SensitiveParameter;

final readonly class SentrySimulationResult
{
    /**
     * @param array<string, mixed> $rawBlockedPreview
     */
    public function __construct(
        #[SensitiveParameter]
        public array $rawBlockedPreview,
        public SentryEventRecord $sanitizedEvent,
        public AuditReportDto $dbAudit,
        public ?AlertRecord $alert,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'raw_blocked_preview' => [
                'persisted' => false,
                'notice' => 'Simulated preview only — blocked at source and NEVER written to SQLite or disk logs.',
                'payload' => $this->rawBlockedPreview,
            ],
            'sanitized_event' => $this->sanitizedEvent->toArray(),
            'db_audit' => $this->dbAudit->toArray(),
            'alert' => $this->alert?->toArray(),
        ];
    }
}
