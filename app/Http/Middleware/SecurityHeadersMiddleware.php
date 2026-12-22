<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Request;
use App\Http\Responses\Response;
use App\Support\Config;
use Override;

final readonly class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public function __construct(
        private Config $config,
    ) {
    }

    #[Override]
    public function handle(Request $request, callable $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        $response = $next($request->withAttribute('csp_nonce', $nonce));

        $headers = [
            'Content-Security-Policy' => $this->buildCsp($response, $nonce, $request->isHttps),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => $this->config->string('security.headers.referrer_policy', 'no-referrer'),
            'Permissions-Policy' => $this->config->string(
                'security.headers.permissions_policy',
                'geolocation=(), microphone=(), camera=(), payment=(), usb=(), browsing-topics=()',
            ),
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Cache-Control' => 'no-store, max-age=0',
        ];

        if ($request->isHttps) {
            $maxAge = max(300, $this->config->int('security.headers.hsts_max_age', 31536000));
            $headers['Strict-Transport-Security'] = sprintf('max-age=%d; includeSubDomains', $maxAge);
        }

        return $response->withHeaders($headers);
    }

    private function buildCsp(Response $response, string $nonce, bool $isHttps): string
    {
        $contentType = strtolower($response->header('Content-Type') ?? '');
        if (str_starts_with($contentType, 'application/json')) {
            return "default-src 'none'; frame-ancestors 'none'";
        }

        $csp = sprintf(
            "default-src 'none'; script-src 'self' 'nonce-%s'; style-src 'self'; img-src 'self' data:;"
            . " font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none';"
            . " form-action 'self'; object-src 'none'",
            $nonce,
        );

        return $isHttps ? $csp . '; upgrade-insecure-requests' : $csp;
    }
}
