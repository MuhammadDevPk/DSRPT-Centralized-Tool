<?php

declare(strict_types=1);

namespace App\Enums;

enum AlertChannel: string
{
    case MaintainerPager = 'maintainer_pager';
    case MaintainerEmail = 'maintainer_email';
    case WeeklyDigest = 'weekly_digest';

    public function label(): string
    {
        return match ($this) {
            self::MaintainerPager => 'Maintainer Pager',
            self::MaintainerEmail => 'Maintainer Email',
            self::WeeklyDigest => 'Calm Weekly Digest',
        };
    }
}
