<?php

declare(strict_types=1);

namespace App\Security;

use App\Support\Clock;
use App\Support\Config;

final readonly class SecurityRuntime
{
    public function __construct(
        public PiiRedactor $redactor,
        public UrlAllowlist $urlAllowlist,
        public CanaryAuditScanner $auditScanner,
        public Config $config,
        public Clock $clock,
    ) {
    }
}
