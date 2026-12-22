<?php

declare(strict_types=1);

namespace App\Http;

use App\Http\Middleware\MiddlewareInterface;
use App\Http\Responses\Response;

final readonly class Pipeline
{
    /**
     * @param list<MiddlewareInterface> $middlewares
     */
    public function __construct(
        private array $middlewares,
    ) {
    }

    /**
     * @param callable(Request): Response $destination
     */
    public function handle(Request $request, callable $destination): Response
    {
        $runner = $destination;

        foreach (array_reverse($this->middlewares) as $middleware) {
            $next = $runner;
            $runner = static fn (Request $req): Response => $middleware->handle($req, $next);
        }

        return $runner($request);
    }
}
