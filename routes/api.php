<?php

declare(strict_types=1);

use App\Http\Controllers\ApiControllers;
use App\Http\Request;
use App\Http\Responses\Response;
use App\Http\Router;

return static function (Router $router, ApiControllers $api): void {
    $router->get('/api/dashboard', static fn (Request $r): Response => $api->dashboardState->show($r));
    $router->post('/api/simulations/heartbeat/fail', static fn (Request $r): Response => $api->heartbeat->fail($r));
    $router->post('/api/simulations/heartbeat/recover', static fn (Request $r): Response => $api->heartbeat->recover($r));
    $router->post('/api/simulations/sentry/trigger', static fn (Request $r): Response => $api->sentry->trigger($r));
    $router->post('/api/simulations/ai/failover', static fn (Request $r): Response => $api->aiGateway->failover($r));
    $router->post('/api/simulations/ai/swap', static fn (Request $r): Response => $api->aiGateway->swap($r));
    $router->post('/api/simulations/reset', static fn (Request $r): Response => $api->reset->reset($r));
};
