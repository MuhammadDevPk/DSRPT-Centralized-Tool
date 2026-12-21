<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class AuditReportDto
{
    public function __construct(
        public bool $clean,
        public int $tablesScanned,
        public int $logBytesScanned,
        public int $canaryMatches,
        public string $checkedAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'clean' => $this->clean,
            'tables_scanned' => $this->tablesScanned,
            'log_bytes_scanned' => $this->logBytesScanned,
            'canary_matches' => $this->canaryMatches,
            'checked_at' => $this->checkedAt,
        ];
    }
}
