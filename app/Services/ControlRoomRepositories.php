<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\Contracts\AiGatewayRepositoryInterface;
use App\Repositories\Contracts\AlertRepositoryInterface;
use App\Repositories\Contracts\IncidentRepositoryInterface;
use App\Repositories\Contracts\SentryEventRepositoryInterface;
use App\Repositories\Contracts\ServiceRepositoryInterface;

final readonly class ControlRoomRepositories
{
    public function __construct(
        public ServiceRepositoryInterface $services,
        public IncidentRepositoryInterface $incidents,
        public AlertRepositoryInterface $alerts,
        public SentryEventRepositoryInterface $sentryEvents,
        public AiGatewayRepositoryInterface $aiGateway,
    ) {
    }
}
