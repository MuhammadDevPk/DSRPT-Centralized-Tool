<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

final class BadRequestException extends AppException
{
    public function __construct(
        string $publicMessage = 'Malformed request payload.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 400, 'BAD_REQUEST', $previous);
    }
}
