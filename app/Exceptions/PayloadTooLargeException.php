<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

final class PayloadTooLargeException extends AppException
{
    public function __construct(
        string $publicMessage = 'Request payload exceeds the maximum allowed byte size.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 413, 'PAYLOAD_TOO_LARGE', $previous);
    }
}
