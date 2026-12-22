<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Request;
use App\Http\Requests\RequestValidator;
use App\Http\Requests\ResetSimulationRequest;
use App\Http\Responses\Response;
use App\Security\SessionManager;
use App\Services\SimulationResetService;
use App\Support\Config;

final readonly class ResetSimulationController
{
    public function __construct(
        private SimulationResetService $resetter,
        private RequestValidator $validator,
        private SessionManager $sessions,
        private Config $config,
    ) {
    }

    public function reset(Request $request): Response
    {
        ResetSimulationRequest::fromRequest($request, $this->validator, $this->config);
        $sessionKey = $this->sessions->demoSessionKey();

        return Response::json([
            'ok' => true,
            'reset' => true,
            'dashboard' => $this->resetter->reset($sessionKey),
        ]);
    }
}
