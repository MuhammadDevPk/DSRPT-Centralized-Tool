<?php

declare(strict_types=1);

namespace App\Security;

use SensitiveParameter;

final readonly class CsrfTokenManager
{
    private const string SESSION_KEY = '_csrf_token';

    public function __construct(
        private SessionManager $sessions,
    ) {
    }

    public function token(): string
    {
        $existing = $this->sessions->getString(self::SESSION_KEY);
        if ($existing !== null && preg_match('/^[a-f0-9]{64}$/', $existing) === 1) {
            return $existing;
        }

        $fresh = bin2hex(random_bytes(32));
        $this->sessions->putString(self::SESSION_KEY, $fresh);

        return $fresh;
    }

    public function verify(#[SensitiveParameter] ?string $candidate): bool
    {
        if ($candidate === null || preg_match('/^[a-f0-9]{64}$/', $candidate) !== 1) {
            return false;
        }

        $expected = $this->sessions->getString(self::SESSION_KEY);
        if ($expected === null || preg_match('/^[a-f0-9]{64}$/', $expected) !== 1) {
            return false;
        }

        return hash_equals($expected, $candidate);
    }

    public function verifyFetchMetadata(?string $secFetchSite, ?string $origin, string $expectedOrigin): bool
    {
        if (!$this->isAllowedSecFetchSite($secFetchSite)) {
            return false;
        }

        if ($origin === null || trim($origin) === '') {
            return true;
        }

        $normalizedOrigin = $this->normalizeOrigin($origin);
        $normalizedExpected = $this->normalizeOrigin($expectedOrigin);

        return $normalizedOrigin !== null
            && $normalizedExpected !== null
            && hash_equals($normalizedExpected, $normalizedOrigin);
    }

    private function isAllowedSecFetchSite(?string $secFetchSite): bool
    {
        if ($secFetchSite === null || trim($secFetchSite) === '') {
            return true;
        }

        return in_array(strtolower(trim($secFetchSite)), ['same-origin', 'none'], true);
    }

    private function normalizeOrigin(string $origin): ?string
    {
        $trimmed = trim($origin);
        if ($this->isMalformedOriginString($trimmed)) {
            return null;
        }

        $parts = parse_url($trimmed);
        if (!is_array($parts) || !$this->hasValidOriginParts($parts)) {
            return null;
        }

        /** @var string $rawScheme */
        $rawScheme = $parts['scheme'];
        /** @var string $rawHost */
        $rawHost = $parts['host'];
        $scheme = strtolower($rawScheme);
        $port = isset($parts['port']) && is_int($parts['port']) ? $parts['port'] : ($scheme === 'https' ? 443 : 80);

        return sprintf('%s://%s:%d', $scheme, strtolower($rawHost), $port);
    }

    private function isMalformedOriginString(string $trimmed): bool
    {
        return $trimmed === ''
            || strtolower($trimmed) === 'null'
            || preg_match('/[\x00-\x1F\x7F]/', $trimmed) !== 0;
    }

    /**
     * @param array<string, mixed> $parts
     */
    private function hasValidOriginParts(array $parts): bool
    {
        $scheme = $parts['scheme'] ?? null;
        $host = $parts['host'] ?? null;
        if (!is_string($scheme) || !is_string($host) || !in_array(strtolower($scheme), ['http', 'https'], true)) {
            return false;
        }

        return array_intersect(array_keys($parts), ['user', 'pass', 'path', 'query', 'fragment']) === [];
    }
}
