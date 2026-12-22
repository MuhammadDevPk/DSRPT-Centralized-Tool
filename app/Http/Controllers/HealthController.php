<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Request;
use App\Http\Responses\Response;
use App\Services\HealthCheckService;

final readonly class HealthController
{
    public function __construct(
        private HealthCheckService $health,
    ) {
    }

    public function check(Request $request): Response
    {
        return Response::json($this->health->probe());
    }
}
