<?php

declare(strict_types=1);

namespace App\Exceptions;

use Override;
use Throwable;

final class RateLimitExceededException extends AppException
{
    public function __construct(
        private readonly int $retryAfterSeconds,
        string $publicMessage = 'Too many requests. Please wait before trying again.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 429, 'RATE_LIMIT_EXCEEDED', $previous);
    }

    public function retryAfterSeconds(): int
    {
        return max(1, $this->retryAfterSeconds);
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function headers(): array
    {
        return ['Retry-After' => (string) $this->retryAfterSeconds()];
    }
}
