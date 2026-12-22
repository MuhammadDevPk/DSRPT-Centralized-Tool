<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Request
{
    /**
     * @param array<string, string> $headers Lowercased header names
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $headers,
        public string $rawBody,
        public string $clientIp,
        public bool $isHttps,
        public string $host,
        public array $attributes = [],
    ) {
    }

    public static function fromGlobals(bool $trustProxyHttps = false, int $maxBodyBytes = 16384): self
    {
        $method = strtoupper(self::serverString('REQUEST_METHOD', 'GET'));
        $rawUri = self::serverString('REQUEST_URI', '/');
        $path = self::normalizePath($rawUri);
        $headers = self::extractHeaders();
        $rawBody = self::readBoundedInput($maxBodyBytes);
        $clientIp = self::serverString('REMOTE_ADDR', '127.0.0.1');
        $isHttps = self::detectHttps($trustProxyHttps);
        $host = self::sanitizeHost(self::serverString('HTTP_HOST', self::serverString('SERVER_NAME', 'localhost')));

        return new self($method, $path, $headers, $rawBody, $clientIp, $isHttps, $host);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function fake(
        string $method,
        string $path,
        array $headers = [],
        string $rawBody = '',
    ): self {
        $normalizedHeaders = [];
        foreach ($headers as $name => $value) {
            $normalizedHeaders[strtolower(trim($name))] = $value;
        }

        return new self(
            strtoupper(trim($method)),
            self::normalizePath($path),
            $normalizedHeaders,
            $rawBody,
            '127.0.0.1',
            false,
            '127.0.0.1:8080',
        );
    }

    public function withNetworkContext(string $clientIp, bool $isHttps, string $host): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->headers,
            $this->rawBody,
            $clientIp,
            $isHttps,
            self::sanitizeHost($host),
            $this->attributes,
        );
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function origin(): string
    {
        return ($this->isHttps ? 'https://' : 'http://') . $this->host;
    }

    public function expectsJson(): bool
    {
        if (str_starts_with($this->path, '/api/') || $this->path === '/health') {
            return true;
        }

        $accept = strtolower($this->header('accept', '') ?? '');

        return str_contains($accept, 'application/json');
    }

    public function withAttribute(string $key, mixed $value): self
    {
        $next = $this->attributes;
        $next[$key] = $value;

        return new self(
            $this->method,
            $this->path,
            $this->headers,
            $this->rawBody,
            $this->clientIp,
            $this->isHttps,
            $this->host,
            $next,
        );
    }

    public function attributeString(string $key, string $default = ''): string
    {
        $value = $this->attributes[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    public static function normalizePath(string $rawUri): string
    {
        $qPos = strpos($rawUri, '?');
        $pathOnly = $qPos === false ? $rawUri : substr($rawUri, 0, $qPos);
        $trimmed = '/' . ltrim($pathOnly, '/');

        return $trimmed === '/' ? '/' : rtrim($trimmed, '/');
    }

    private static function serverString(string $key, string $default): string
    {
        $value = $_SERVER[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * @return array<string, string>
     */
    private static function extractHeaders(): array
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                continue;
            }
            $headerName = self::mapServerHeaderKey($key);
            if ($headerName !== null) {
                $headers[$headerName] = $value;
            }
        }

        return $headers;
    }

    private static function mapServerHeaderKey(string $key): ?string
    {
        if (str_starts_with($key, 'HTTP_')) {
            return strtolower(str_replace('_', '-', substr($key, 5)));
        }

        return match ($key) {
            'CONTENT_TYPE' => 'content-type',
            'CONTENT_LENGTH' => 'content-length',
            default => null,
        };
    }

    private static function readBoundedInput(int $maxBodyBytes): string
    {
        $limit = max(1, $maxBodyBytes) + 1;
        $stream = fopen('php://input', 'rb');
        if ($stream === false) {
            return '';
        }

        $chunks = '';
        try {
            while (!feof($stream) && strlen($chunks) < $limit) {
                $chunk = fread($stream, $limit - strlen($chunks));
                if (!is_string($chunk) || $chunk === '') {
                    break;
                }
                $chunks .= $chunk;
            }
        } finally {
            fclose($stream);
        }

        return $chunks;
    }

    private static function detectHttps(bool $trustProxyHttps): bool
    {
        $https = strtolower(self::serverString('HTTPS', ''));
        if (!in_array($https, ['', 'off', '0', 'false'], true)) {
            return true;
        }

        if (self::serverString('SERVER_PORT', '') === '443') {
            return true;
        }

        if (!$trustProxyHttps) {
            return false;
        }

        $forwarded = self::serverString('HTTP_X_FORWARDED_PROTO', '');
        $firstProto = strtolower(trim(explode(',', $forwarded)[0]));

        return $firstProto === 'https';
    }

    private static function sanitizeHost(string $host): string
    {
        $trimmed = strtolower(trim($host));
        $pattern = '/^(?:[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?|\[[0-9a-f:]+\])(?::(\d{1,5}))?$/';
        if (preg_match($pattern, $trimmed, $m) !== 1 || str_contains($trimmed, '..')) {
            return 'localhost';
        }

        if (isset($m[1]) && $m[1] !== '') {
            $port = (int) $m[1];
            if ($port < 1 || $port > 65535) {
                return 'localhost';
            }
        }

        return $trimmed;
    }
}
