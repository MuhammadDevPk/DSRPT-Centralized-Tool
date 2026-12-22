<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\CsrfMismatchException;
use App\Http\Request;
use App\Http\Responses\Response;
use App\Security\CsrfTokenManager;
use App\Security\SessionManager;
use Override;

final readonly class CsrfProtectionMiddleware implements MiddlewareInterface
{
    /** @var list<string> */
    private const array MUTATING_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private SessionManager $sessions,
        private CsrfTokenManager $csrf,
    ) {
    }

    #[Override]
    public function handle(Request $request, callable $next): Response
    {
        if ($request->path !== '/health') {
            $this->sessions->start($request->isHttps);
        }

        if (!in_array($request->method, self::MUTATING_METHODS, true)) {
            return $next($request);
        }

        $this->sessions->start($request->isHttps);

        $originOk = $this->csrf->verifyFetchMetadata(
            $request->header('sec-fetch-site'),
            $request->header('origin'),
            $request->origin(),
        );
        if (!$originOk || !$this->csrf->verify($request->header('x-csrf-token'))) {
            throw new CsrfMismatchException();
        }

        return $next($request);
    }
}
