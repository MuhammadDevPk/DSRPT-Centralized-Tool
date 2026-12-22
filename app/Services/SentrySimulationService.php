<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\AlertRecord;
use App\DTOs\MaintainerAlertInput;
use App\DTOs\SentryEventRecord;
use App\DTOs\SentrySimulationResult;
use App\Enums\AlertChannel;
use App\Enums\DataTier;
use App\Enums\IncidentSeverity;
use App\Enums\SentryScenario;
use App\Repositories\Sqlite\SqliteConnection;
use App\Security\SecurityRuntime;
use App\Support\Json;

final readonly class SentrySimulationService
{
    private const string SENTRY_EU_DSN_REGION = 'de.sentry.io';

    private const string SENTRY_EU_ENVELOPE_URL = 'https://de.sentry.io/api/0/envelope/';

    public function __construct(
        private SqliteConnection $connection,
        private ControlRoomRepositories $repos,
        private AlertRoutingService $alertRouter,
        private DemoWorkspaceGuard $workspace,
        private SecurityRuntime $security,
    ) {
    }

    public function trigger(string $sessionKey, SentryScenario $scenario): SentrySimulationResult
    {
        $this->workspace->ensureReady($sessionKey);
        $this->security->urlAllowlist->assertAllowed(self::SENTRY_EU_ENVELOPE_URL);

        $fixture = SentryScenarioCatalog::forScenario($scenario);
        $event = $this->buildRedactedEvent($scenario, $fixture);

        /** @var array{event: SentryEventRecord, alert: ?AlertRecord} $saved */
        $saved = $this->connection->transaction(function () use ($sessionKey, $event, $scenario, $fixture): array {
            $persisted = $this->repos->sentryEvents->record($sessionKey, $event);
            $alert = $this->alertRouter->dispatchToMaintainer($sessionKey, new MaintainerAlertInput(
                'sentry-' . $scenario->value,
                $fixture['service_slug'],
                IncidentSeverity::Warning,
                AlertChannel::MaintainerEmail,
                $fixture['maintainer_summary'],
            ));

            return ['event' => $persisted, 'alert' => $alert];
        });

        $rawBlockedPreview = [
            'service_slug' => $fixture['service_slug'],
            'exception_class' => $fixture['exception_class'],
            'raw_message' => $fixture['raw_message'],
            'raw_context' => $fixture['raw_context'],
        ];

        return new SentrySimulationResult(
            $rawBlockedPreview,
            $saved['event'],
            $this->security->auditScanner->scan(),
            $saved['alert'],
        );
    }

    /**
     * @param array{service_slug: string, exception_class: string, raw_message: string, raw_context: array<string, mixed>, maintainer_summary: string} $fixture
     */
    private function buildRedactedEvent(SentryScenario $scenario, array $fixture): SentryEventRecord
    {
        $scrubbedMsg = $this->security->redactor->redactString($fixture['raw_message'], true);
        $scrubbedCtx = $this->security->redactor->redactContext($fixture['raw_context']);

        return new SentryEventRecord(
            0,
            'evt-eu-' . bin2hex(random_bytes(4)),
            $fixture['service_slug'],
            $scenario->value,
            self::SENTRY_EU_DSN_REGION,
            $fixture['exception_class'],
            $scrubbedMsg['value'],
            Json::encode($scrubbedCtx['context']),
            $scrubbedMsg['count'] + $scrubbedCtx['count'],
            DataTier::Tier1Operational,
            $this->security->clock->nowUtcIso(),
        );
    }
}
