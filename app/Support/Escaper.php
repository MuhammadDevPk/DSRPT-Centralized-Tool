<?php

declare(strict_types=1);

namespace App\Support;

final class Escaper
{
    public static function html(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    public static function url(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || preg_match('/[\x00-\x1F\x7F]/', $trimmed) !== 0) {
            return '#';
        }

        if (self::isSafeRelativePath($trimmed) || self::isSafeHttpUrl($trimmed)) {
            return self::html($trimmed);
        }

        return '#';
    }

    private static function isSafeRelativePath(string $url): bool
    {
        return str_starts_with($url, '/')
            && !str_starts_with($url, '//')
            && !str_starts_with($url, '/\\');
    }

    private static function isSafeHttpUrl(string $url): bool
    {
        if (preg_match('#^https?://#i', $url) !== 1) {
            return false;
        }

        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host'])) {
            return false;
        }

        return self::isValidHostParts($parts);
    }

    /**
     * @param array{scheme?: string, host?: string, port?: int, user?: string, pass?: string, query?: string, path?: string, fragment?: string} $parts
     */
    private static function isValidHostParts(array $parts): bool
    {
        $host = $parts['host'] ?? '';

        return $host !== ''
            && !str_contains($host, '\\')
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }
}
