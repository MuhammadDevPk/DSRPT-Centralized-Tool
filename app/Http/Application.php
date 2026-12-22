<?php

declare(strict_types=1);

namespace App\Http;

use App\Http\Responses\Response;
use App\Support\Config;

final readonly class Application
{
    public function __construct(
        private Pipeline $pipeline,
        private Router $router,
        private Config $config,
    ) {
    }

    public function handle(Request $request): Response
    {
        return $this->pipeline->handle(
            $request,
            fn (Request $req): Response => $this->router->dispatch($req),
        );
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function router(): Router
    {
        return $this->router;
    }
}
