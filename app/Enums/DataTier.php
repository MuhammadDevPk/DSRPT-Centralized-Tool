<?php

declare(strict_types=1);

namespace App\Enums;

enum DataTier: string
{
    case Tier0Public = 'tier_0_public';
    case Tier1Operational = 'tier_1_operational';
    case Tier2Personal = 'tier_2_personal';
    case Tier3Confidential = 'tier_3_confidential';

    public function label(): string
    {
        return match ($this) {
            self::Tier0Public => 'Tier 0 — Public Operational Metadata',
            self::Tier1Operational => 'Tier 1 — Internal Operational Data',
            self::Tier2Personal => 'Tier 2 — Restricted PII (DSGVO Art. 4)',
            self::Tier3Confidential => 'Tier 3 — Unpublished Manuscripts & Secrets',
        };
    }

    public function permittedInOpsStorage(): bool
    {
        return match ($this) {
            self::Tier0Public, self::Tier1Operational => true,
            self::Tier2Personal, self::Tier3Confidential => false,
        };
    }
}
