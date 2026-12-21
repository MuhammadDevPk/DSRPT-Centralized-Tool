<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

final class NotFoundException extends AppException
{
    public function __construct(
        string $publicMessage = 'The requested resource was not found.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 404, 'NOT_FOUND', $previous);
    }
}
