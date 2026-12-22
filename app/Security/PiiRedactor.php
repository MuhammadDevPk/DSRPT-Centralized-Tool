<?php

declare(strict_types=1);

namespace App\Security;

use SensitiveParameter;

final class PiiRedactor
{
    public const int MAX_LOG_FIELD_BYTES = 256;

    private const int MAX_DEPTH = 8;

    private const string BLOB_CAP_TAG = ' [REDACTED:BLOB_CAP_256B]';

    /**
     * @return array{value: string, count: int}
     */
    public function redactString(#[SensitiveParameter] string $input, bool $enforceBlobCap = true): array
    {
        $count = 0;
        $value = $this->stripControlChars($input, $count);
        $value = $this->applyRegexPatterns($value, $count);

        if ($enforceBlobCap && strlen($value) > self::MAX_LOG_FIELD_BYTES) {
            $prefixBudget = self::MAX_LOG_FIELD_BYTES - strlen(self::BLOB_CAP_TAG);
            $value = rtrim(mb_strcut($value, 0, $prefixBudget, 'UTF-8')) . self::BLOB_CAP_TAG;
            $count++;
        }

        return ['value' => $value, 'count' => $count];
    }

    /**
     * @param array<int|string, mixed> $context
     * @return array{context: array<int|string, mixed>, count: int}
     */
    public function redactContext(#[SensitiveParameter] array $context, int $depth = 0): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return ['context' => ['truncated' => '[REDACTED:MAX_DEPTH]'], 'count' => 1];
        }

        $sanitized = [];
        $count = 0;

        foreach ($context as $key => $val) {
            $safeKey = is_string($key) ? $this->sanitizeKey($key) : $key;
            if (is_string($key) && PiiPatternRegistry::isDeniedKey($key)) {
                $sanitized[$safeKey] = '[REDACTED:KEY]';
                $count++;
                continue;
            }
            $entry = $this->redactValue($val, $depth);
            $sanitized[$safeKey] = $entry['value'];
            $count += $entry['count'];
        }

        return ['context' => $sanitized, 'count' => $count];
    }

    private function stripControlChars(#[SensitiveParameter] string $input, int &$count): string
    {
        $utf8Safe = mb_check_encoding($input, 'UTF-8') ? $input : mb_scrub($input, 'UTF-8');
        $replaced = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $utf8Safe, -1, $hits);
        if (is_string($replaced)) {
            $count += $hits;
            return $replaced;
        }

        return '[REDACTED:ENCODING_ERROR]';
    }

    private function applyRegexPatterns(#[SensitiveParameter] string $value, int &$count): string
    {
        foreach (PiiPatternRegistry::valuePatterns() as $tag => $pattern) {
            $replaced = preg_replace($pattern, '[REDACTED:' . $tag . ']', $value, -1, $hits);
            if (!is_string($replaced)) {
                $count++;
                return '[REDACTED:REGEX_ERROR]';
            }
            $value = $replaced;
            $count += $hits;
        }

        return $value;
    }

    /**
     * @return array{value: mixed, count: int}
     */
    private function redactValue(#[SensitiveParameter] mixed $value, int $depth): array
    {
        if (is_string($value)) {
            return $this->redactString($value, true);
        }

        if (is_array($value)) {
            $nested = $this->redactContext($value, $depth + 1);
            return ['value' => $nested['context'], 'count' => $nested['count']];
        }

        if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
            return ['value' => $value, 'count' => 0];
        }

        return ['value' => '[REDACTED:OBJECT]', 'count' => 1];
    }

    private function sanitizeKey(string $key): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', '_', $key);

        return is_string($clean) ? $clean : 'invalid_key';
    }
}
