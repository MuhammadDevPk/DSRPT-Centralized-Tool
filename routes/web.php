<?php

declare(strict_types=1);

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HealthController;
use App\Http\Request;
use App\Http\Responses\Response;
use App\Http\Router;

return static function (Router $router, DashboardController $dashboard, HealthController $health): void {
    $router->get('/', static fn (Request $request): Response => $dashboard->index($request));
    $router->get('/health', static fn (Request $request): Response => $health->check($request));
};
