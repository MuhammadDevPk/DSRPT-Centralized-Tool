<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use JsonException;

final class Json
{
    private const int ENCODE_FLAGS = JSON_THROW_ON_ERROR
        | JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
        | JSON_UNESCAPED_SLASHES;

    public static function encode(mixed $data): string
    {
        try {
            return json_encode($data, self::ENCODE_FLAGS | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Failed to encode JSON payload.', previous: $e);
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    public static function decodeObject(string $raw, int $maxDepth = 16): array
    {
        $depth = self::validateDepth($maxDepth);
        self::assertRawObject($raw, $depth);

        try {
            $decoded = json_decode($raw, true, $depth, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Malformed JSON payload.', previous: $e);
        }

        if (!is_array($decoded)) {
            throw new InvalidArgumentException('JSON payload must be an object.');
        }

        /** @var array<int|string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @return int<1, 2147483647>
     */
    private static function validateDepth(int $maxDepth): int
    {
        if ($maxDepth < 1 || $maxDepth > 2147483647) {
            throw new InvalidArgumentException('JSON max depth must be between 1 and 2147483647.');
        }

        return $maxDepth;
    }

    /**
     * @param int<1, 2147483647> $maxDepth
     */
    private static function assertRawObject(string $raw, int $maxDepth): void
    {
        if ($raw === '' || !json_validate($raw, $maxDepth)) {
            throw new InvalidArgumentException('Request body must contain valid JSON.');
        }

        if (!str_starts_with(ltrim($raw, " \t\n\r"), '{')) {
            throw new InvalidArgumentException('JSON payload must be an object.');
        }
    }
}
