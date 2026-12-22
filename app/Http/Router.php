<?php

declare(strict_types=1);

namespace App\Http;

use App\Exceptions\MethodNotAllowedException;
use App\Exceptions\NotFoundException;
use App\Http\Responses\Response;

final class Router
{
    /** @var array<string, array<string, callable(Request): Response>> */
    private array $routes = [];

    /**
     * @param callable(Request): Response $handler
     */
    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    /**
     * @param callable(Request): Response $handler
     */
    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    /**
     * @param callable(Request): Response $handler
     */
    public function add(string $method, string $path, callable $handler): void
    {
        $normalizedPath = Request::normalizePath($path);
        $this->routes[$normalizedPath][strtoupper($method)] = $handler;
    }

    public function dispatch(Request $request): Response
    {
        $methods = $this->routes[$request->path] ?? null;
        if ($methods === null) {
            throw new NotFoundException('The requested endpoint was not found.');
        }

        if (isset($methods[$request->method])) {
            return ($methods[$request->method])($request);
        }

        if ($request->method === 'HEAD' && isset($methods['GET'])) {
            return ($methods['GET'])($request)->withoutBody();
        }

        throw new MethodNotAllowedException($this->allowedMethodsFor($methods));
    }

    /**
     * @param array<string, callable(Request): Response> $methods
     * @return list<string>
     */
    private function allowedMethodsFor(array $methods): array
    {
        $allowed = array_keys($methods);
        if (isset($methods['GET']) && !in_array('HEAD', $allowed, true)) {
            $allowed[] = 'HEAD';
        }
        sort($allowed, SORT_STRING);

        return $allowed;
    }
}
