<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

final class StorageException extends AppException
{
    public function __construct(
        string $publicMessage = 'A storage error occurred while processing the request.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 500, 'STORAGE_ERROR', $previous);
    }
}
