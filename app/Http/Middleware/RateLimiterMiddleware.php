<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\RateLimitExceededException;
use App\Exceptions\StorageException;
use App\Http\Request;
use App\Http\Responses\Response;
use App\Repositories\Contracts\RateLimitRepositoryInterface;
use App\Support\Clock;
use App\Support\Config;
use Override;

final readonly class RateLimiterMiddleware implements MiddlewareInterface
{
    /** @var list<string> */
    private const array INSECURE_PLACEHOLDER_KEYS = [
        'fallback-key',
        'replace-with-64-hex-characters-in-production',
        'local-dev-ephemeral-hmac-key-rotate-in-production-64chars',
    ];

    public function __construct(
        private RateLimitRepositoryInterface $repository,
        private Config $config,
        private Clock $clock,
    ) {
    }

    #[Override]
    public function handle(Request $request, callable $next): Response
    {
        $bucket = $this->resolveBucketName($request);
        $policy = $this->bucketPolicy($bucket);
        $bucketKey = hash_hmac('sha256', $request->clientIp . '|' . $bucket, $this->resolveHmacKey());

        $result = $this->repository->hit(
            $bucketKey,
            $policy['limit'],
            $policy['window_seconds'],
            $this->clock->nowTimestamp(),
        );

        if (!$result['allowed']) {
            throw new RateLimitExceededException($result['retry_after']);
        }

        return $next($request)->withHeaders([
            'X-RateLimit-Limit' => (string) $policy['limit'],
            'X-RateLimit-Remaining' => (string) $result['remaining'],
        ]);
    }

    private function resolveHmacKey(): string
    {
        $hmacKey = trim($this->config->string('security.rate_limit.hmac_key', ''));
        $isProd = strtolower($this->config->string('app.env', 'local')) === 'production';

        if ($isProd && (strlen($hmacKey) < 32 || in_array($hmacKey, self::INSECURE_PLACEHOLDER_KEYS, true))) {
            throw new StorageException('Production RATE_LIMIT_HMAC_KEY must be configured with a strong secret.');
        }

        return $hmacKey !== '' ? $hmacKey : 'local-dev-ephemeral-hmac-key-rotate-in-production-64chars';
    }

    private function resolveBucketName(Request $request): string
    {
        if ($request->path === '/health') {
            return 'health_read';
        }
        if ($request->path === '/api/simulations/reset' && $request->method === 'POST') {
            return 'api_reset';
        }
        if (str_starts_with($request->path, '/api/')) {
            return in_array($request->method, ['GET', 'HEAD'], true) ? 'api_read' : 'api_write';
        }

        return 'web_read';
    }

    /**
     * @return array{limit: int, window_seconds: int}
     */
    private function bucketPolicy(string $bucket): array
    {
        $buckets = $this->config->array('security.rate_limit.buckets');
        $entry = $buckets[$bucket] ?? null;
        if (!is_array($entry)) {
            return ['limit' => 60, 'window_seconds' => 60];
        }

        $limit = is_int($entry['limit'] ?? null) ? $entry['limit'] : 60;
        $window = is_int($entry['window_seconds'] ?? null) ? $entry['window_seconds'] : 60;

        return ['limit' => max(1, $limit), 'window_seconds' => max(1, $window)];
    }
}
