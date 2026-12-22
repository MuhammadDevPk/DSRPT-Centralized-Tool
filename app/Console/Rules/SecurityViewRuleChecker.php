<?php

declare(strict_types=1);

namespace App\Console\Rules;

final class SecurityViewRuleChecker
{
    /** @var array<string, string> */
    private const array VIEW_PATTERNS = [
        'raw unescaped echo' => '/<\?=\s*+(?!e\()/',
        'inline <script> block' => '/<script(?![^>]*\bsrc=)/i',
        'external script source URL' => '/<script[^>]*\bsrc\s*=\s*["\']?\s*(?:https?:)?\/\//i',
        'unsafe javascript/vbscript URI' => '/\b(?:href|src|action)\s*=\s*["\']?\s*(?:javascript|vbscript):/i',
        'inline <style> or style attribute' => '/<style\b|\sstyle\s*=/i',
        'inline on* event handler' => '/\son[a-z]+\s*=/i',
        'external CDN or font URL' => '/fonts\.googleapis|fonts\.gstatic|cdn\.jsdelivr|unpkg\.com|cdnjs\./i',
        'forbidden query/superglobal in view' => '/\b(extract|PDO|SqliteConnection)\b|\$_(GET|POST|REQUEST|SERVER|SESSION|COOKIE)/',
    ];

    /** @var array<string, string> */
    private const array JS_PATTERNS = [
        'unsafe HTML sink (innerHTML/outerHTML/insertAdjacentHTML/document.write)' => '/\b(innerHTML|outerHTML|insertAdjacentHTML|document\.write)\b/i',
        'dynamic code execution (eval/Function)' => '/\b(eval\s*\(|new\s+Function\s*\()/i',
    ];

    /** @var array<string, string> */
    private const array CSS_PATTERNS = [
        'external @import or CDN font URL' => '/@import\s+url\(\s*["\']?https?:|fonts\.googleapis|fonts\.gstatic/i',
    ];

    /**
     * @return list<string>
     */
    public function checkView(string $relativePath, string $content): array
    {
        return [
            ...$this->matchRules($relativePath, $content, self::VIEW_PATTERNS),
            ...$this->checkViewPhpTokens($relativePath, $content),
        ];
    }

    /**
     * @return list<string>
     */
    private function checkViewPhpTokens(string $rel, string $content): array
    {
        $violations = [];
        $tokens = token_get_all($content);
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $tk = $tokens[$i];
            if (!is_array($tk)) {
                continue;
            }
            if (in_array($tk[0], [T_ECHO, T_PRINT], true)) {
                $violations[] = sprintf('%s:%d raw unescaped echo/print statement in view.', $rel, $tk[2]);
            } elseif ($tk[0] === T_OPEN_TAG_WITH_ECHO && !$this->isSoleEscapedEcho($tokens, $i + 1)) {
                $violations[] = sprintf('%s:%d raw unescaped echo outside e(...) in view.', $rel, $tk[2]);
            }
        }

        return $violations;
    }

    /**
     * Ensures <?= ... ?> contains only a single e(...) call with no unescaped trailing concatenation.
     *
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function isSoleEscapedEcho(array $tokens, int $start): bool
    {
        $expr = $this->collectShortEchoTokens($tokens, $start);
        if (!$this->startsWithEscapeCall($expr)) {
            return false;
        }

        $closeIdx = $this->findCallCloseIndex($expr);
        $lastIdx = count($expr) - 1;

        return $closeIdx === $lastIdx || ($closeIdx === $lastIdx - 1 && $expr[$lastIdx] === ';');
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $expr
     */
    private function startsWithEscapeCall(array $expr): bool
    {
        if (count($expr) < 3 || !is_array($expr[0])) {
            return false;
        }

        return $expr[0][0] === T_STRING && $expr[0][1] === 'e' && $expr[1] === '(';
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $expr
     */
    private function findCallCloseIndex(array $expr): int
    {
        $depth = 0;
        foreach ($expr as $idx => $tk) {
            $depth += $tk === '(' ? 1 : ($tk === ')' ? -1 : 0);
            if ($idx > 1 && $depth === 0) {
                return $idx;
            }
        }

        return -1;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return list<array{0: int, 1: string, 2: int}|string>
     */
    private function collectShortEchoTokens(array $tokens, int $start): array
    {
        $collected = [];
        $count = count($tokens);
        for ($i = $start; $i < $count; $i++) {
            $tk = $tokens[$i];
            if (is_array($tk) && $tk[0] === T_CLOSE_TAG) {
                break;
            }
            if (!is_array($tk) || $tk[0] !== T_WHITESPACE) {
                $collected[] = $tk;
            }
        }

        return $collected;
    }

    /**
     * @return list<string>
     */
    public function checkAsset(string $relativePath, string $content): array
    {
        if (str_ends_with($relativePath, '.js')) {
            return $this->matchRules($relativePath, $content, self::JS_PATTERNS);
        }
        if (str_ends_with($relativePath, '.css')) {
            return $this->matchRules($relativePath, $content, self::CSS_PATTERNS);
        }

        return [];
    }

    /**
     * @param array<string, string> $rules
     * @return list<string>
     */
    private function matchRules(string $relativePath, string $content, array $rules): array
    {
        $violations = [];
        foreach ($rules as $label => $pattern) {
            if (preg_match($pattern, $content) === 1) {
                $violations[] = sprintf('%s: %s detected.', $relativePath, $label);
            }
        }

        return $violations;
    }
}
