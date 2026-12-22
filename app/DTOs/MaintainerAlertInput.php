<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\AlertChannel;
use App\Enums\IncidentSeverity;
use InvalidArgumentException;

final readonly class MaintainerAlertInput
{
    public function __construct(
        public string $dedupeKey,
        public string $serviceSlug,
        public IncidentSeverity $severity,
        public AlertChannel $channel,
        public string $summary,
    ) {
        if (trim($dedupeKey) === '' || trim($serviceSlug) === '' || trim($summary) === '') {
            throw new InvalidArgumentException('MaintainerAlertInput requires non-empty dedupeKey, serviceSlug, and summary.');
        }
    }
}
