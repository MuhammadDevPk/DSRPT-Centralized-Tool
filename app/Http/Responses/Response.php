<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Support\Json;

final readonly class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($status, ['Content-Type' => 'text/html; charset=utf-8'], $body);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self($status, ['Content-Type' => 'application/json; charset=utf-8'], Json::encode($data));
    }

    public static function text(string $body, int $status = 200, string $contentType = 'text/plain; charset=utf-8'): self
    {
        return new self($status, ['Content-Type' => self::sanitizeHeaderValue($contentType)], $body);
    }

    public function header(string $name): ?string
    {
        $target = strtolower($name);
        foreach ($this->headers as $key => $value) {
            if (strtolower($key) === $target) {
                return $value;
            }
        }

        return null;
    }

    public function withHeader(string $name, string $value): self
    {
        $safeName = self::sanitizeHeaderToken($name);
        $safeValue = self::sanitizeHeaderValue($value);
        if ($safeName === '') {
            return $this;
        }

        $next = [];
        foreach ($this->headers as $existingName => $existingValue) {
            if (strtolower($existingName) !== strtolower($safeName)) {
                $next[$existingName] = $existingValue;
            }
        }
        $next[$safeName] = $safeValue;

        return new self($this->status, $next, $this->body);
    }

    /**
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        $response = $this;
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }

    public function withoutBody(): self
    {
        return new self($this->status, $this->headers, '');
    }

    public function emit(): void
    {
        if (!headers_sent()) {
            header_remove('X-Powered-By');
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                $safeName = self::sanitizeHeaderToken($name);
                if ($safeName !== '') {
                    header($safeName . ': ' . self::sanitizeHeaderValue($value), true);
                }
            }
        }

        echo $this->body;
    }

    private static function sanitizeHeaderToken(string $name): string
    {
        $trimmed = trim($name);

        return preg_match('/^[A-Za-z0-9-]+$/', $trimmed) === 1 ? $trimmed : '';
    }

    private static function sanitizeHeaderValue(string $value): string
    {
        $cleaned = preg_replace('/[\r\n\0]+/', '', $value);

        return is_string($cleaned) ? trim($cleaned) : '';
    }
}
