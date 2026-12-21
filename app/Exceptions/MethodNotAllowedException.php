<?php

declare(strict_types=1);

namespace App\Exceptions;

use Override;
use Throwable;

final class MethodNotAllowedException extends AppException
{
    /**
     * @param list<string> $allowedMethods
     */
    public function __construct(
        private readonly array $allowedMethods,
        string $publicMessage = 'HTTP method not allowed for this route.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, 405, 'METHOD_NOT_ALLOWED', $previous);
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function headers(): array
    {
        $sanitized = [];
        foreach ($this->allowedMethods as $method) {
            $normalized = strtoupper(trim($method));
            if (preg_match('/^[A-Z]+$/', $normalized) === 1 && !in_array($normalized, $sanitized, true)) {
                $sanitized[] = $normalized;
            }
        }

        return ['Allow' => implode(', ', $sanitized)];
    }
}
