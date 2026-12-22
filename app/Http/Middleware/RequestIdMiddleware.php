<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Request;
use App\Http\Responses\Response;
use Override;

final readonly class RequestIdMiddleware implements MiddlewareInterface
{
    #[Override]
    public function handle(Request $request, callable $next): Response
    {
        $requestId = bin2hex(random_bytes(16));
        $response = $next($request->withAttribute('request_id', $requestId));

        return $response->withHeader('X-Request-Id', $requestId);
    }
}
