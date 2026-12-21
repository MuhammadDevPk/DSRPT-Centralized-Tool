<?php

declare(strict_types=1);

namespace App\Support;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

final readonly class Clock
{
    private DateTimeZone $timezone;

    public function __construct(
        private ?int $fixedTimestamp = null,
        string $timezone = 'UTC',
    ) {
        $this->timezone = new DateTimeZone($timezone);
    }

    public static function fixed(int $timestamp, string $timezone = 'UTC'): self
    {
        return new self($timestamp, $timezone);
    }

    public function now(): DateTimeImmutable
    {
        if ($this->fixedTimestamp !== null) {
            return (new DateTimeImmutable('@' . $this->fixedTimestamp))->setTimezone($this->timezone);
        }

        return new DateTimeImmutable('now', $this->timezone);
    }

    public function nowTimestamp(): int
    {
        return $this->now()->getTimestamp();
    }

    public function nowIso(): string
    {
        return $this->now()->format(DATE_ATOM);
    }

    public function minusSecondsIso(int $seconds): string
    {
        $now = $this->now();
        $clamped = max(0, $seconds);

        return $now->setTimestamp($now->getTimestamp() - $clamped)->format(DATE_ATOM);
    }

    public function minusDaysIso(int $days): string
    {
        $clamped = max(0, $days);

        return $this->now()->sub(new DateInterval('P' . $clamped . 'D'))->format(DATE_ATOM);
    }
}
