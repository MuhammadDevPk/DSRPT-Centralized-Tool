<?php

declare(strict_types=1);

namespace App\Security;

final class PiiPatternRegistry
{
    /** @var list<string> */
    private const array EXACT_DENIED_KEYS = [
        'ip',
        'tel',
        'dsn',
        'bic',
        'vat',
        'csrf',
    ];

    /** @var list<string> */
    private const array DENIED_KEY_FRAGMENTS = [
        'email',
        'e_mail',
        'author',
        'reviewer',
        'iban',
        'bank_account',
        'tax_id',
        'orcid',
        'manuscript',
        'abstract',
        'paper_text',
        'review_text',
        'prompt',
        'messages',
        'completion',
        'content',
        'payload',
        'authorization',
        'cookie',
        'session',
        'token',
        'secret',
        'api_key',
        'apikey',
        'openai_key',
        'private_key',
        'password',
        'passwd',
        'ip_address',
        'client_ip',
        'remote_addr',
        'x_forwarded_for',
        'phone',
        'address',
    ];

    /**
     * Ordered regex rules: high-specificity secrets & IDs run before broader patterns.
     *
     * @return array<string, string>
     */
    public static function valuePatterns(): array
    {
        return [
            'SECRET' => '/\b(?:sk-(?:proj-)?[A-Za-z0-9_-]{16,}|Bearer\s+[A-Za-z0-9\-._~+\/]+=*)\b/i',
            'JWT' => '/\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\b/',
            'EMAIL' => '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
            'ORCID' => '/\b\d{4}-\d{4}-\d{4}-\d{3}[\dX]\b/',
            'IBAN' => '/\b[A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){2,7}(?:\s?[A-Z0-9]{1,4})?\b/i',
            'IP' => '/(?:'
                . '(?<![A-Za-z0-9_:])(?:'
                . '(?:[0-9a-fA-F]{1,4}:){1,6}:(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)'
                . '|::(?:[0-9a-fA-F]{1,4}:){0,5}(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)'
                . '|(?:[0-9a-fA-F]{1,4}:){7}[0-9a-fA-F]{1,4}'
                . '|(?:[0-9a-fA-F]{1,4}:){1,6}(?::[0-9a-fA-F]{1,4}){1,6}'
                . '|(?:[0-9a-fA-F]{1,4}:){1,7}:'
                . '|::(?:[0-9a-fA-F]{1,4}:){0,6}[0-9a-fA-F]{1,4}'
                . '|::'
                . ')(?![A-Za-z0-9_:.])'
                . '|\b(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)\b'
                . ')/',
            'PERSON' => '/\b(?:(?:Author|Reviewer(?:\s*#\d+)?|Editor)\s*:?\s*(?:(?:Prof\.|Dr\.)\s+)*|(?:Prof\.|Dr\.)\s+)[A-ZÄÖÜ][a-zäöüß-]+(?:\s+[A-ZÄÖÜ][a-zäöüß-]+)*/u',
            'PHONE' => '/(?<!\d)(?:\+\d{1,3}[\s\-()\/]?\d[\d\s\-()\/]{6,16}\d|0\d{2,4}[\s\-\/]\d{4,10})(?!\d)/',
        ];
    }

    public static function isDeniedKey(string $key): bool
    {
        $normalized = str_replace(['-', ' '], '_', strtolower(trim($key)));
        if (in_array($normalized, self::EXACT_DENIED_KEYS, true)) {
            return true;
        }

        foreach (self::DENIED_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalized, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Synthetic Tier 2/3 canary markers verified to never exist in SQLite or logs.
     *
     * @return list<string>
     */
    public static function canaryMarkers(): array
    {
        return [
            'canary.author@example.invalid',
            'canary.reviewer@example.invalid',
            '0000-0002-1825-0097',
            'DE89 3704 0044 0532 0130 00',
            'DE89370400440532013000',
            'sk-proj-canary99887766554433221100',
            'Klara Beispiel',
            'Markus Muster',
            '+49 30 901820',
            '203.0.113.77',
            'UNPUBLISHED_MANUSCRIPT_CANARY_DSRPT',
            'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiJjYW5hcnk',
        ];
    }
}
