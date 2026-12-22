<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Request;
use App\Http\Requests\HeartbeatFailRequest;
use App\Http\Requests\HeartbeatRecoverRequest;
use App\Http\Requests\RequestValidator;
use App\Http\Responses\Response;
use App\Security\SessionManager;
use App\Services\DashboardService;
use App\Services\HeartbeatSimulationService;

final readonly class HeartbeatSimulationController
{
    public function __construct(
        private HeartbeatSimulationService $heartbeats,
        private DashboardService $dashboard,
        private RequestValidator $validator,
        private SessionManager $sessions,
    ) {
    }

    public function fail(Request $request): Response
    {
        $input = HeartbeatFailRequest::fromRequest($request, $this->validator);
        $sessionKey = $this->sessions->demoSessionKey();
        $simulation = $this->heartbeats->triggerFailure($sessionKey, $input->scenario);

        return Response::json([
            'ok' => true,
            'simulation' => $simulation,
            'dashboard' => $this->dashboard->snapshot($sessionKey),
        ]);
    }

    public function recover(Request $request): Response
    {
        $input = HeartbeatRecoverRequest::fromRequest($request, $this->validator);
        $sessionKey = $this->sessions->demoSessionKey();
        $simulation = $this->heartbeats->recover($sessionKey, $input->serviceSlug);

        return Response::json([
            'ok' => true,
            'simulation' => $simulation,
            'dashboard' => $this->dashboard->snapshot($sessionKey),
        ]);
    }
}
