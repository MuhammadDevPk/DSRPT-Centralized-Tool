<?php

declare(strict_types=1);

namespace App\Exceptions;

use Override;
use Throwable;

final class ValidationException extends AppException
{
    /**
     * @param array<string, list<string>> $fieldErrors
     */
    public function __construct(
        private readonly array $fieldErrors,
        string $publicMessage = 'The submitted request payload failed validation.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 422, 'VALIDATION_FAILED', $previous);
    }

    /**
     * @return array<string, list<string>>
     */
    #[Override]
    public function errors(): array
    {
        return $this->fieldErrors;
    }
}
