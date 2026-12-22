<?php

declare(strict_types=1);

namespace App\Http;

use App\Http\Responses\Response;
use App\Security\PathGuard;
use Throwable;

final readonly class StaticAssetResponder
{
    /** @var array<string, string> */
    private const array MIME_TYPES = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
    ];

    public function __construct(
        private string $assetsRoot,
    ) {
    }

    public function tryRespond(Request $request): ?Response
    {
        $resolved = $this->resolveRequestAsset($request);
        if ($resolved === null) {
            return null;
        }

        $contents = file_get_contents($resolved['path']);
        if (!is_string($contents)) {
            return null;
        }

        $response = Response::text($contents, 200, $resolved['mime'])->withHeaders([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Cache-Control' => 'no-store, max-age=0',
        ]);

        return $request->method === 'HEAD' ? $response->withoutBody() : $response;
    }

    /**
     * @return array{path: string, mime: string}|null
     */
    private function resolveRequestAsset(Request $request): ?array
    {
        if (!in_array($request->method, ['GET', 'HEAD'], true) || !str_starts_with($request->path, '/assets/')) {
            return null;
        }

        $relative = substr($request->path, strlen('/assets/'));
        $mime = self::MIME_TYPES[strtolower(pathinfo($relative, PATHINFO_EXTENSION))] ?? null;
        if ($mime === null) {
            return null;
        }

        $path = $this->resolveAsset($relative);

        return $path !== null ? ['path' => $path, 'mime' => $mime] : null;
    }

    private function resolveAsset(string $relative): ?string
    {
        try {
            return PathGuard::resolveWithin($this->assetsRoot, $relative, true);
        } catch (Throwable) {
            return null;
        }
    }
}
