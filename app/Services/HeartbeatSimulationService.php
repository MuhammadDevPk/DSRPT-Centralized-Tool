<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\AlertRecord;
use App\DTOs\IncidentRecord;
use App\DTOs\MaintainerAlertInput;
use App\DTOs\ServiceHeartbeatUpdate;
use App\DTOs\ServiceRecord;
use App\Enums\AlertChannel;
use App\Enums\HeartbeatScenario;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Enums\ServiceStatus;
use App\Exceptions\DomainRuleException;
use App\Repositories\Sqlite\SqliteConnection;
use App\Support\Clock;

final readonly class HeartbeatSimulationService
{
    public const string TARGET_SERVICE_SLUG = 'master-papers-sheet';

    public function __construct(
        private SqliteConnection $connection,
        private ControlRoomRepositories $repos,
        private AlertRoutingService $alertRouter,
        private DemoWorkspaceGuard $workspace,
        private Clock $clock,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function triggerFailure(string $sessionKey, HeartbeatScenario $scenario): array
    {
        $this->workspace->ensureReady($sessionKey);
        $nowIso = $this->clock->nowUtcIso();

        /** @var array{service: ServiceRecord, incident: IncidentRecord, alert: ?AlertRecord} $outcome */
        $outcome = $this->connection->transaction(function () use ($sessionKey, $scenario, $nowIso): array {
            $spec = $this->failureSpec($scenario, $nowIso);
            $service = $this->repos->services->updateHeartbeatState($sessionKey, self::TARGET_SERVICE_SLUG, $spec['update']);
            $incident = $this->repos->incidents->create($sessionKey, $spec['incident']);
            $alert = $this->alertRouter->dispatchToMaintainer($sessionKey, $spec['alert']);

            return ['service' => $service, 'incident' => $incident, 'alert' => $alert];
        });

        return [
            'scenario' => $scenario->value,
            'service' => $outcome['service']->toArray(),
            'incident' => $outcome['incident']->toArray(),
            'alert' => $outcome['alert']?->toArray(),
            'status_counts' => $this->repos->services->countByStatus($sessionKey),
            'sara_interruptions' => $this->repos->alerts->countSaraInterruptions($sessionKey),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function recover(string $sessionKey, string $serviceSlug): array
    {
        if ($serviceSlug !== self::TARGET_SERVICE_SLUG) {
            throw new DomainRuleException('Only master-papers-sheet supports heartbeat recovery simulation.', 422, 'UNSUPPORTED_RECOVERY_TARGET');
        }

        $this->workspace->ensureReady($sessionKey);
        $nowIso = $this->clock->nowUtcIso();

        /** @var array{service: ServiceRecord, resolved_incidents: int, alert: ?AlertRecord} $outcome */
        $outcome = $this->connection->transaction(function () use ($sessionKey, $nowIso): array {
            $previous = $this->repos->services->findBySlug($sessionKey, self::TARGET_SERVICE_SLUG);
            $wasUnhealthy = $previous !== null && !$previous->status->isHealthy();
            $service = $this->repos->services->updateHeartbeatState(
                $sessionKey,
                self::TARGET_SERVICE_SLUG,
                $this->recoveryUpdate($nowIso),
            );
            $resolved = $this->repos->incidents->resolveOpenForService($sessionKey, self::TARGET_SERVICE_SLUG, $nowIso);
            $alert = ($wasUnhealthy || $resolved > 0) ? $this->dispatchRecoveryAlert($sessionKey) : null;

            return ['service' => $service, 'resolved_incidents' => $resolved, 'alert' => $alert];
        });

        return [
            'service' => $outcome['service']->toArray(),
            'resolved_incidents' => $outcome['resolved_incidents'],
            'alert' => $outcome['alert']?->toArray(),
            'status_counts' => $this->repos->services->countByStatus($sessionKey),
            'sara_interruptions' => $this->repos->alerts->countSaraInterruptions($sessionKey),
        ];
    }

    private function recoveryUpdate(string $nowIso): ServiceHeartbeatUpdate
    {
        return new ServiceHeartbeatUpdate(
            ServiceStatus::Healthy,
            200,
            304,
            304,
            42,
            $nowIso,
            '304/304 papers synced from OJS API in 42s (recovered within 360s 6m Apps Script budget)',
            $nowIso,
        );
    }

    private function dispatchRecoveryAlert(string $sessionKey): ?AlertRecord
    {
        return $this->alertRouter->dispatchToMaintainer($sessionKey, new MaintainerAlertInput(
            'hb-recover-master-papers-sheet',
            self::TARGET_SERVICE_SLUG,
            IncidentSeverity::Info,
            AlertChannel::MaintainerEmail,
            'Master Papers Sheet heartbeat recovered: 304/304 papers synced cleanly in 42s.',
        ));
    }

    /**
     * @return array{update: ServiceHeartbeatUpdate, incident: IncidentRecord, alert: MaintainerAlertInput}
     */
    private function failureSpec(HeartbeatScenario $scenario, string $nowIso): array
    {
        $code = 'INC-HB-' . strtoupper(bin2hex(random_bytes(3)));
        if ($scenario === HeartbeatScenario::TimeoutPartial) {
            return $this->timeoutPartialSpec($code, $nowIso);
        }

        return $this->missedHeartbeatSpec($code, $nowIso);
    }

    /**
     * @return array{update: ServiceHeartbeatUpdate, incident: IncidentRecord, alert: MaintainerAlertInput}
     */
    private function timeoutPartialSpec(string $code, string $nowIso): array
    {
        return [
            'update' => new ServiceHeartbeatUpdate(
                ServiceStatus::Critical,
                504,
                184,
                304,
                360,
                $nowIso,
                'Timed out at 184/304 papers (6m Apps Script limit — partial sync caught proactively)',
                $nowIso,
            ),
            'incident' => new IncidentRecord(
                0,
                $code,
                self::TARGET_SERVICE_SLUG,
                IncidentSeverity::Critical,
                IncidentStatus::Open,
                'Master Papers Sheet hit 6-minute Apps Script limit (184/304 synced)',
                'Uptime Kuma push heartbeat reported incomplete sync (184 of 304 OJS papers at 360s).',
                'Editorial staff protected — caught before anyone messaged Sara.',
                $nowIso,
                null,
            ),
            'alert' => new MaintainerAlertInput(
                'hb-fail-timeout-partial',
                self::TARGET_SERVICE_SLUG,
                IncidentSeverity::Critical,
                AlertChannel::MaintainerPager,
                'Master Papers Sheet partial sync timeout (184/304 papers at 360s). Maintainer paged.',
            ),
        ];
    }

    /**
     * @return array{update: ServiceHeartbeatUpdate, incident: IncidentRecord, alert: MaintainerAlertInput}
     */
    private function missedHeartbeatSpec(string $code, string $nowIso): array
    {
        return [
            'update' => new ServiceHeartbeatUpdate(
                ServiceStatus::Critical,
                0,
                0,
                304,
                0,
                $this->clock->minusSecondsUtcIso(1200),
                'Missed scheduled 15m heartbeat (overdue > 20m — silent Apps Script failure detected)',
                $nowIso,
            ),
            'incident' => new IncidentRecord(
                0,
                $code,
                self::TARGET_SERVICE_SLUG,
                IncidentSeverity::Critical,
                IncidentStatus::Open,
                'Master Papers Sheet missed scheduled 15-minute heartbeat ping',
                'Dead-man switch triggered after Apps Script trigger exited silently without pinging Uptime Kuma.',
                'Detected proactively before editorial tracking fell behind.',
                $nowIso,
                null,
            ),
            'alert' => new MaintainerAlertInput(
                'hb-fail-missed-heartbeat',
                self::TARGET_SERVICE_SLUG,
                IncidentSeverity::Critical,
                AlertChannel::MaintainerPager,
                'Master Papers Sheet missed scheduled heartbeat (>20m overdue). Maintainer paged.',
            ),
        ];
    }
}
