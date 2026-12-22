<?php

declare(strict_types=1);

namespace App\Security;

use App\Exceptions\DomainRuleException;

final readonly class UrlAllowlist
{
    /** @var list<string> */
    private array $allowedHosts;

    /**
     * @param list<string> $allowedHosts
     */
    public function __construct(
        array $allowedHosts,
        private int $connectTimeoutSeconds = 3,
        private int $requestTimeoutSeconds = 10,
    ) {
        $normalized = [];
        foreach ($allowedHosts as $host) {
            $clean = strtolower(rtrim(trim($host), '.'));
            if ($clean !== '' && !in_array($clean, $normalized, true)) {
                $normalized[] = $clean;
            }
        }
        $this->allowedHosts = $normalized;
    }

    public function assertAllowed(string $url): void
    {
        $host = strtolower(rtrim($this->extractStrictHttpsHost($url), '.'));
        $trimmedIp = trim($host, '[]');

        if (filter_var($trimmedIp, FILTER_VALIDATE_IP) !== false) {
            throw new DomainRuleException('Direct IP literals are forbidden by the SSRF allowlist.', 403, 'SSRF_BLOCKED');
        }

        if (!in_array($host, $this->allowedHosts, true)) {
            throw new DomainRuleException('Outbound host is not on the EU SSRF allowlist.', 403, 'SSRF_BLOCKED');
        }
    }

    public function isPrivateOrReservedIp(string $ip): bool
    {
        $clean = trim($ip, '[]');
        if (filter_var($clean, FILTER_VALIDATE_IP) === false) {
            return true;
        }

        $publicFlags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if (filter_var($clean, FILTER_VALIDATE_IP, $publicFlags) === false) {
            return true;
        }

        return $this->isSpecialRangeIp($clean);
    }

    /**
     * @return array<int, mixed>
     */
    public function curlOptions(): array
    {
        $options = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
            CURLOPT_CONNECTTIMEOUT => max(1, $this->connectTimeoutSeconds),
            CURLOPT_TIMEOUT => max(1, $this->requestTimeoutSeconds),
            CURLOPT_RETURNTRANSFER => true,
        ];

        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'https';
        } elseif (defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }

        return $options;
    }

    private function extractStrictHttpsHost(string $url): string
    {
        if ($url === '' || $url !== trim($url) || preg_match('/[\x00-\x1F\x7F\\\\]/', $url) !== 0) {
            throw new DomainRuleException('Malformed outbound URL rejected by SSRF guard.', 403, 'SSRF_BLOCKED');
        }

        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            throw new DomainRuleException('Unparseable outbound URL rejected by SSRF guard.', 403, 'SSRF_BLOCKED');
        }

        $this->assertHttpsPortAndNoAuth($parts);

        return $parts['host'];
    }

    /**
     * @param array{scheme: string, host: string, port?: int, user?: string, pass?: string} $parts
     */
    private function assertHttpsPortAndNoAuth(array $parts): void
    {
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? 443;
        if ($scheme !== 'https' || $port !== 443 || isset($parts['user']) || isset($parts['pass'])) {
            throw new DomainRuleException('Only HTTPS port 443 URLs without credentials are allowed.', 403, 'SSRF_BLOCKED');
        }
    }

    private function isSpecialRangeIp(string $ip): bool
    {
        $packed = inet_pton($ip);
        if (!is_string($packed)) {
            return true;
        }

        if (strlen($packed) === 16) {
            return $this->isSpecialIpv6($packed);
        }

        return $this->isSpecialIpv4($packed);
    }

    private function isSpecialIpv4(string $packed): bool
    {
        if (strlen($packed) !== 4) {
            return true;
        }

        $first = ord($packed[0]);
        $second = ord($packed[1]);

        // Block CGNAT 100.64.0.0/10, multicast 224.0.0.0/4, and reserved 240.0.0.0/4
        return ($first === 100 && $second >= 64 && $second <= 127) || $first >= 224;
    }

    private function isSpecialIpv6(string $packed): bool
    {
        if (str_starts_with($packed, "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff")) {
            $mappedV4 = inet_ntop(substr($packed, 12, 4));
            return !is_string($mappedV4) || $this->isPrivateOrReservedIp($mappedV4);
        }

        $firstByte = ord($packed[0]);
        $secondByte = ord($packed[1]);
        $isUla = ($firstByte & 0xfe) === 0xfc;
        $isLinkLocal = $firstByte === 0xfe && ($secondByte & 0xc0) === 0x80;

        return $isUla || $isLinkLocal;
    }
}
