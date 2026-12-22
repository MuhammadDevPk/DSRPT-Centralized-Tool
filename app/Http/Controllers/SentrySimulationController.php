<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Request;
use App\Http\Requests\RequestValidator;
use App\Http\Requests\SentryTriggerRequest;
use App\Http\Responses\Response;
use App\Security\SessionManager;
use App\Services\DashboardService;
use App\Services\SentrySimulationService;

final readonly class SentrySimulationController
{
    public function __construct(
        private SentrySimulationService $sentry,
        private DashboardService $dashboard,
        private RequestValidator $validator,
        private SessionManager $sessions,
    ) {
    }

    public function trigger(Request $request): Response
    {
        $input = SentryTriggerRequest::fromRequest($request, $this->validator);
        $sessionKey = $this->sessions->demoSessionKey();
        $result = $this->sentry->trigger($sessionKey, $input->scenario);

        return Response::json([
            'ok' => true,
            'simulation' => $result->toArray(),
            'dashboard' => $this->dashboard->snapshot($sessionKey),
        ]);
    }
}
