<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Exceptions\BadRequestException;
use App\Exceptions\PayloadTooLargeException;
use App\Exceptions\UnsupportedMediaTypeException;
use App\Exceptions\ValidationException;
use App\Http\Request;
use App\Support\Config;
use App\Support\Json;
use InvalidArgumentException;

final readonly class RequestValidator
{
    public function __construct(
        private Config $config,
    ) {
    }

    /**
     * @param list<string> $allowedKeys
     * @return array<string, mixed>
     */
    public function decodeJsonObject(Request $request, array $allowedKeys, ?int $maxBytes = null): array
    {
        $this->assertJsonContentType($request);
        $limit = $maxBytes ?? max(1024, $this->config->int('security.request.max_json_bytes', 16384));
        $this->assertWithinByteLimit($request, $limit);
        $decoded = $this->parseValidatedUtf8Object($request->rawBody);
        $this->assertAllowedKeys($decoded, $allowedKeys);

        return $decoded;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function requireString(array $data, string $field, int $maxLength = 64): string
    {
        $raw = $data[$field] ?? null;
        if (!is_string($raw)) {
            throw new ValidationException([$field => [sprintf('Field "%s" is required and must be a string.', $field)]]);
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || mb_strlen($trimmed, 'UTF-8') > $maxLength || preg_match('/[\x00-\x1F\x7F]/', $trimmed) !== 0) {
            throw new ValidationException([$field => [sprintf('Field "%s" must be 1-%d valid characters.', $field, $maxLength)]]);
        }

        return $trimmed;
    }

    private function assertJsonContentType(Request $request): void
    {
        $rawHeader = $request->header('content-type', '') ?? '';
        $mediaType = strtolower(trim(explode(';', $rawHeader)[0]));
        if ($mediaType !== 'application/json') {
            throw new UnsupportedMediaTypeException();
        }
    }

    private function assertWithinByteLimit(Request $request, int $limit): void
    {
        $declared = $request->header('content-length');
        if ($declared !== null && $this->parseDeclaredLength($declared) > $limit) {
            throw new PayloadTooLargeException();
        }

        if (strlen($request->rawBody) > $limit) {
            throw new PayloadTooLargeException();
        }
    }

    private function parseDeclaredLength(string $declared): int
    {
        $trimmed = trim($declared);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            throw new BadRequestException('Invalid Content-Length header.');
        }

        $parsed = filter_var($trimmed, FILTER_VALIDATE_INT);
        if (!is_int($parsed)) {
            throw new PayloadTooLargeException();
        }

        return $parsed;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseValidatedUtf8Object(string $rawBody): array
    {
        if (!mb_check_encoding($rawBody, 'UTF-8') || str_contains($rawBody, "\0")) {
            throw new BadRequestException('Request body contains invalid UTF-8 or null bytes.');
        }

        $maxDepth = max(2, $this->config->int('security.request.max_json_depth', 16));

        try {
            $decoded = Json::decodeObject($rawBody, $maxDepth);
        } catch (InvalidArgumentException) {
            throw new BadRequestException('Request body must be a valid JSON object.');
        }

        $this->assertNoNullBytes($decoded);

        $stringKeyed = [];
        foreach ($decoded as $key => $value) {
            $stringKeyed[(string) $key] = $value;
        }

        return $stringKeyed;
    }

    /**
     * @param array<int|string, mixed> $values
     */
    private function assertNoNullBytes(array $values): void
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && str_contains($key, "\0")) {
                throw new BadRequestException('Request body contains null bytes.');
            }
            if (is_string($value) && str_contains($value, "\0")) {
                throw new BadRequestException('Request body contains null bytes.');
            }
            if (is_array($value)) {
                $this->assertNoNullBytes($value);
            }
        }
    }

    /**
     * @param array<string, mixed> $decoded
     * @param list<string> $allowedKeys
     */
    private function assertAllowedKeys(array $decoded, array $allowedKeys): void
    {
        $unknown = array_values(array_diff(array_keys($decoded), $allowedKeys));
        if ($unknown !== []) {
            throw new ValidationException([
                '_payload' => [sprintf('Unexpected request field(s): %s.', implode(', ', $unknown))],
            ]);
        }
    }
}
