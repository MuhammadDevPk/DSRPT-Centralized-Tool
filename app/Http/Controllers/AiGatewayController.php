<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Request;
use App\Http\Requests\AiFailoverRequest;
use App\Http\Requests\AiModelSwapRequest;
use App\Http\Requests\RequestValidator;
use App\Http\Responses\Response;
use App\Security\SessionManager;
use App\Services\AiGatewayService;
use App\Services\DashboardService;
use App\Support\Config;

final readonly class AiGatewayController
{
    public function __construct(
        private AiGatewayService $gateway,
        private DashboardService $dashboard,
        private RequestValidator $validator,
        private SessionManager $sessions,
        private Config $config,
    ) {
    }

    public function failover(Request $request): Response
    {
        $input = AiFailoverRequest::fromRequest($request, $this->validator, $this->config);
        $sessionKey = $this->sessions->demoSessionKey();
        $result = $this->gateway->simulateModelRetirementFailover($sessionKey, $input->toolId);

        return Response::json([
            'ok' => true,
            'simulation' => $result->toArray(),
            'dashboard' => $this->dashboard->snapshot($sessionKey),
        ]);
    }

    public function swap(Request $request): Response
    {
        $input = AiModelSwapRequest::fromRequest($request, $this->validator, $this->config);
        $sessionKey = $this->sessions->demoSessionKey();
        $result = $this->gateway->swapActiveModel($sessionKey, $input->modelId);

        return Response::json([
            'ok' => true,
            'simulation' => $result,
            'dashboard' => $this->dashboard->snapshot($sessionKey),
        ]);
    }
}
