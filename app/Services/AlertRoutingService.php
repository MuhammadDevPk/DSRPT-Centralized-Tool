<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\AlertRecord;
use App\DTOs\MaintainerAlertInput;
use App\Repositories\Contracts\AlertRepositoryInterface;
use App\Support\Clock;
use App\Support\Config;
use App\Support\StructuredLogger;

final readonly class AlertRoutingService
{
    private const int DEDUPE_WINDOW_SECONDS = 300;

    public function __construct(
        private AlertRepositoryInterface $alerts,
        private Config $config,
        private Clock $clock,
        private StructuredLogger $logger,
    ) {
    }

    public function dispatchToMaintainer(string $sessionKey, MaintainerAlertInput $input): ?AlertRecord
    {
        $sinceIso = $this->clock->minusSecondsUtcIso(self::DEDUPE_WINDOW_SECONDS);
        if ($this->alerts->existsRecentByDedupeKey($sessionKey, $input->dedupeKey, $sinceIso)) {
            return null;
        }

        $maintainer = 'Maintainer (' . $this->config->string('app.personas.maintainer', 'Malik') . ')';
        $alert = new AlertRecord(
            0,
            $input->dedupeKey,
            $input->serviceSlug,
            $input->severity,
            $input->channel,
            $maintainer,
            false,
            $input->summary,
            $this->clock->nowUtcIso(),
        );

        $saved = $this->alerts->record($sessionKey, $alert);
        $this->logger->info('alert.maintainer_dispatched', $input->summary, [
            'service_slug' => $input->serviceSlug,
            'severity' => $input->severity->value,
            'routed_to' => $maintainer,
            'sara_interrupted' => false,
        ]);

        return $saved;
    }
}
