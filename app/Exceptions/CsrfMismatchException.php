<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

final class CsrfMismatchException extends AppException
{
    public function __construct(
        string $publicMessage = 'Security token or request origin check failed.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 403, 'CSRF_MISMATCH', $previous);
    }
}
