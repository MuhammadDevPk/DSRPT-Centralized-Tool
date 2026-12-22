<?php

declare(strict_types=1);

namespace App\Http\Controllers;

final readonly class ApiControllers
{
    public function __construct(
        public DashboardStateController $dashboardState,
        public HeartbeatSimulationController $heartbeat,
        public SentrySimulationController $sentry,
        public AiGatewayController $aiGateway,
        public ResetSimulationController $reset,
    ) {
    }
}
