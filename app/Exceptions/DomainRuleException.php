<?php

declare(strict_types=1);

namespace App\Exceptions;

use Throwable;

final class DomainRuleException extends AppException
{
    public function __construct(
        string $publicMessage,
        int $httpStatus = 409,
        string $errorCode = 'DOMAIN_RULE_VIOLATION',
        ?Throwable $previous = null,
    ) {
        parent::__construct($publicMessage, $httpStatus, $errorCode, $previous);
    }
}
