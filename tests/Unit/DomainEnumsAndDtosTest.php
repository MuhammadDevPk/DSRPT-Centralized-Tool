<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DTOs\AiGatewayState;
use App\DTOs\AlertRecord;
use App\DTOs\AuditReportDto;
use App\DTOs\DataTierDto;
use App\DTOs\SentryEventRecord;
use App\DTOs\SentrySimulationResult;
use App\DTOs\ServiceRecord;
use App\Enums\AiGatewayLogStatus;
use App\Enums\AlertChannel;
use App\Enums\DataTier;
use App\Enums\HeartbeatScenario;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Enums\SentryScenario;
use App\Enums\ServiceStatus;
use App\Exceptions\MethodNotAllowedException;
use App\Exceptions\RateLimitExceededException;
use App\Exceptions\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

final class DomainEnumsAndDtosTest extends TestCase
{
    public function testBackedEnumsEnforceDomainLabelsAndTierPermissions(): void
    {
        $this->assertTrue(ServiceStatus::Healthy->isHealthy());
        $this->assertFalse(ServiceStatus::Critical->isHealthy());
        $this->assertTrue(DataTier::Tier0Public->permittedInOpsStorage());
        $this->assertTrue(DataTier::Tier1Operational->permittedInOpsStorage());
        $this->assertFalse(DataTier::Tier2Personal->permittedInOpsStorage());
        $this->assertFalse(DataTier::Tier3Confidential->permittedInOpsStorage());
        $this->assertSame('ojs-backend', SentryScenario::OjsReviewerCrash->serviceSlug());
        $this->assertSame('timeout_partial', HeartbeatScenario::TimeoutPartial->value);
        $this->assertSame('failover_ok', AiGatewayLogStatus::FailoverOk->value);
        $this->assertSame('Mitigated (Zero Downtime)', IncidentStatus::Mitigated->label());
    }

    public function testImmutableAlertAndSentryDtosSerializeDeterministically(): void
    {
        $alert = new AlertRecord(
            1, 'test-dedupe', 'master-papers-sheet', IncidentSeverity::Critical,
            AlertChannel::MaintainerPager, 'Maintainer (Malik)', false, 'Timeout at 184/304', '2026-12-21T10:00:00+01:00',
        );
        $this->assertSame("Alert routed to: Maintainer (Malik) · Sara's Inbox: 0 interruptions", $alert->routingBadge());
        $this->assertSame(false, $alert->toArray()['sara_interrupted']);

        $event = new SentryEventRecord(
            1, 'evt-1', 'ojs-backend', 'ojs_reviewer_crash', 'de.sentry.io',
            'RuntimeException', '[REDACTED:EMAIL]', '{}', 2, DataTier::Tier1Operational, '2026-12-21T10:00:00+01:00',
        );
        $audit = new AuditReportDto(true, 5, 0, 0, '2026-12-21T10:00:00+01:00');
        $simArr = (new SentrySimulationResult(['email' => 'canary@example.invalid'], $event, $audit, $alert))->toArray();

        $preview = $simArr['raw_blocked_preview'];
        $sanitized = $simArr['sanitized_event'];
        $this->assertTrue(is_array($preview) && $preview['persisted'] === false);
        $this->assertTrue(is_array($sanitized) && $sanitized['persisted'] === true);
    }

    public function testGatewayServiceAndDataTierDtosEnforceInvariants(): void
    {
        $gw = new AiGatewayState('gpt-4.1-mini-eu', 'gpt-4o-mini-eu', null, 'eu.api.openai.com', true, true, false, 5000000, 500000, '2026-12-21T10:00:00+01:00');
        $this->assertSame('5.00', $gw->toArray()['daily_budget_eur']);
        $this->assertSame(10.0, $gw->toArray()['budget_percent_used']);

        $negGw = new AiGatewayState('gpt-4.1-mini-eu', 'gpt-4o-mini-eu', null, 'eu.api.openai.com', true, true, false, 5000000, -100, '2026-12-21T10:00:00+01:00');
        $this->assertSame(0.0, $negGw->toArray()['budget_percent_used']);

        $service = new ServiceRecord('ojs-backend', 'OJS', 'editorial_core', ServiceStatus::Healthy, 'Uptime Kuma', 'EU', 68, 200, 304, 304, 18, 5, '2026-12-21T10:00:00+01:00', 'OK', false, '2026-12-21T10:00:00+01:00');
        $this->assertSame('healthy', $service->toArray()['status']);

        $this->expectException(InvalidArgumentException::class);
        new DataTierDto(DataTier::Tier3Confidential, 'Manuscripts', true, 'Never permitted');
    }

    public function testTypedHttpExceptionsExposeStatusCodesAndSanitizedHeaders(): void
    {
        $rateErr = new RateLimitExceededException(45);
        $this->assertSame(429, $rateErr->httpStatus());
        $this->assertSame(['Retry-After' => '45'], $rateErr->headers());

        $methodErr = new MethodNotAllowedException(['get', 'HEAD', "POST\r\nX-Injected: 1", 'GET']);
        $this->assertSame(['Allow' => 'GET, HEAD'], $methodErr->headers());

        $valErr = new ValidationException(['scenario' => ['Invalid value']]);
        $this->assertSame(422, $valErr->httpStatus());
        $this->assertArrayHasKey('scenario', $valErr->errors());
    }
}
