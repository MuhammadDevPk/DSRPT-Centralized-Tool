<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Request;
use App\Http\Responses\Response;
use App\Security\SessionManager;
use App\Services\DashboardService;

final readonly class DashboardStateController
{
    public function __construct(
        private DashboardService $dashboard,
        private SessionManager $sessions,
    ) {
    }

    public function show(Request $request): Response
    {
        $sessionKey = $this->sessions->demoSessionKey();

        return Response::json([
            'ok' => true,
            'dashboard' => $this->dashboard->snapshot($sessionKey),
        ]);
    }
}
