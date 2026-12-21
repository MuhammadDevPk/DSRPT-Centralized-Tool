<?php

declare(strict_types=1);

namespace App\Support;

use SensitiveParameter;

final class Env
{
    /** @var array<string, string> */
    private static array $fileValues = [];

    /** @var array<string, string> */
    private static array $overrides = [];

    /** @var array<string, true> */
    private static array $loadedPaths = [];

    public static function loadIfPresent(string $filePath): void
    {
        if (isset(self::$loadedPaths[$filePath])) {
            return;
        }

        self::$loadedPaths[$filePath] = true;
        if (!is_file($filePath) || !is_readable($filePath)) {
            return;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            self::parseLine($line);
        }
    }

    public static function reset(): void
    {
        self::$fileValues = [];
        self::$overrides = [];
        self::$loadedPaths = [];
    }

    public static function set(string $key, #[SensitiveParameter] string $value): void
    {
        self::$overrides[$key] = $value;
    }

    public static function string(string $key, string $default = ''): string
    {
        $raw = self::raw($key);

        return $raw !== null ? $raw : $default;
    }

    public static function secret(string $key, #[SensitiveParameter] string $default = ''): string
    {
        $raw = self::raw($key);

        return $raw !== null ? $raw : $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $raw = self::raw($key);
        if ($raw === null) {
            return $default;
        }

        return match (strtolower(trim($raw))) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off', '' => false,
            default => $default,
        };
    }

    public static function int(string $key, int $default = 0): int
    {
        $raw = self::raw($key);
        if ($raw === null) {
            return $default;
        }

        $validated = filter_var(trim($raw), FILTER_VALIDATE_INT);

        return is_int($validated) ? $validated : $default;
    }

    private static function raw(string $key): ?string
    {
        if (array_key_exists($key, self::$overrides)) {
            return self::$overrides[$key];
        }

        $envVal = getenv($key);
        if (is_string($envVal)) {
            return $envVal;
        }

        return self::$fileValues[$key] ?? null;
    }

    private static function parseLine(#[SensitiveParameter] string $line): void
    {
        $normalized = self::normalizeLine($line);
        if ($normalized === null) {
            return;
        }

        $pos = strpos($normalized, '=');
        if ($pos === false) {
            return;
        }

        $key = trim(substr($normalized, 0, $pos));
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
            return;
        }

        self::$fileValues[$key] = self::parseValue(trim(substr($normalized, $pos + 1)));
    }

    private static function normalizeLine(#[SensitiveParameter] string $line): ?string
    {
        if (str_starts_with($line, "\xEF\xBB\xBF")) {
            $line = substr($line, 3);
        }

        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            return null;
        }

        if (preg_match('/^export\s+(.+)$/', $trimmed, $matches) === 1) {
            return $matches[1];
        }

        return $trimmed;
    }

    private static function parseValue(#[SensitiveParameter] string $value): string
    {
        if ($value === '') {
            return '';
        }

        if ($value[0] === '"' || $value[0] === "'") {
            return self::parseQuotedValue($value, $value[0]);
        }

        if (preg_match('/\s+#/', $value, $matches, PREG_OFFSET_CAPTURE) === 1) {
            return rtrim(substr($value, 0, $matches[0][1]));
        }

        return $value;
    }

    private static function parseQuotedValue(#[SensitiveParameter] string $value, string $quote): string
    {
        if ($quote === "'" && preg_match("/^'([^']*)'(?:\s*(?:#.*)?)?$/", $value, $matches) === 1) {
            return $matches[1];
        }

        if ($quote === '"' && preg_match('/^"((?:[^"\\\\]|\\\\.)*)"(?:\s*(?:#.*)?)?$/', $value, $matches) === 1) {
            return strtr($matches[1], ['\\"' => '"', '\\\\' => '\\']);
        }

        return $value;
    }
}
