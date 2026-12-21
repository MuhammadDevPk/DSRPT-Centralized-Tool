<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

final class UnsupportedMediaTypeException extends AppException
{
    public function __construct(
        string $publicMessage = 'Content-Type must be application/json.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 415, 'UNSUPPORTED_MEDIA_TYPE', $previous);
    }
}
