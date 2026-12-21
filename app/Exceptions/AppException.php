<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

abstract class AppException extends RuntimeException
{
    public function __construct(
        private readonly string $publicMessage,
        private readonly int $httpStatus,
        private readonly string $errorCode,
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, $httpStatus, $previous);
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function publicMessage(): string
    {
        return $this->publicMessage;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return [];
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return [];
    }
}
