<?php

declare(strict_types=1);

namespace App\Console\Rules;

final readonly class PhpStandardRuleChecker
{
    /** @var list<string> */
    private const array CANONICAL_SCALAR_CASTS = ['(int)', '(bool)', '(float)'];

    public function __construct(
        private ImplicitNullableChecker $nullableChecker = new ImplicitNullableChecker(),
    ) {
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return list<string>
     */
    public function check(string $relativePath, string $source, array $tokens): array
    {
        $violations = $this->checkSortedImports($relativePath, $source);
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (!is_array($token)) {
                continue;
            }
            $violations = [
                ...$violations,
                ...$this->checkToken($relativePath, $tokens, $i, $token),
            ];
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function checkSortedImports(string $relativePath, string $source): array
    {
        $uses = [];
        foreach (explode("\n", $source) as $line) {
            if (preg_match('/^(?:final\s+|abstract\s+)?(?:readonly\s+)?(?:class|interface|trait|enum)\s+/', $line) === 1) {
                break;
            }
            if (preg_match('/^use\s+([^;]+);$/', $line, $matches) === 1) {
                $uses[] = $matches[1];
            }
        }

        $sorted = $uses;
        sort($sorted, SORT_STRING | SORT_FLAG_CASE);

        return $uses === $sorted ? [] : [$relativePath . ': use imports must be sorted alphabetically.'];
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @param array{0: int, 1: string, 2: int} $token
     * @return list<string>
     */
    private function checkToken(string $rel, array $tokens, int $idx, array $token): array
    {
        $castViolation = $this->checkCanonicalCast($rel, $token);
        if ($castViolation !== null) {
            return [$castViolation];
        }
        if ($this->isInArrayToken($token) && $this->isStandaloneInArray($tokens, $idx)) {
            $strictErr = $this->checkStrictInArray($rel, $tokens, $idx, $token[2]);
            return $strictErr !== null ? [$strictErr] : [];
        }
        if ($token[0] === T_FUNCTION) {
            return $this->nullableChecker->checkFunction($rel, $tokens, $idx);
        }

        return [];
    }

    /**
     * @param array{0: int, 1: string, 2: int} $token
     */
    private function checkCanonicalCast(string $rel, array $token): ?string
    {
        if (!in_array($token[0], [T_INT_CAST, T_BOOL_CAST, T_DOUBLE_CAST], true)) {
            return null;
        }

        $cleaned = preg_replace('/\s+/', '', $token[1]);
        $normalized = strtolower(is_string($cleaned) ? $cleaned : $token[1]);
        if (in_array($normalized, self::CANONICAL_SCALAR_CASTS, true)) {
            return null;
        }

        return sprintf('%s:%d non-canonical cast "%s" forbidden.', $rel, $token[2], $token[1]);
    }

    /**
     * @param array{0: int, 1: string, 2: int} $token
     */
    private function isInArrayToken(array $token): bool
    {
        if ($token[0] === T_STRING) {
            return strtolower($token[1]) === 'in_array';
        }

        return $token[0] === T_NAME_FULLY_QUALIFIED && strtolower($token[1]) === '\\in_array';
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function isStandaloneInArray(array $tokens, int $idx): bool
    {
        if ($this->adjacentToken($tokens, $idx + 1, 1) !== '(') {
            return false;
        }

        $prev = $this->adjacentToken($tokens, $idx - 1, -1);
        if (!is_array($prev)) {
            return true;
        }

        return !in_array($prev[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NULLSAFE_OBJECT_OPERATOR], true);
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return array{0: int, 1: string, 2: int}|string|null
     */
    private function adjacentToken(array $tokens, int $start, int $step): array|string|null
    {
        $count = count($tokens);
        for ($i = $start; $i >= 0 && $i < $count; $i += $step) {
            if (!is_array($tokens[$i]) || !in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $tokens[$i];
            }
        }

        return null;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function checkStrictInArray(string $rel, array $tokens, int $idx, int $line): ?string
    {
        $pos = $idx + 1;
        $count = count($tokens);
        while ($pos < $count && is_array($tokens[$pos]) && $tokens[$pos][0] === T_WHITESPACE) {
            $pos++;
        }
        if (($tokens[$pos] ?? null) !== '(') {
            return null;
        }

        return $this->isThirdArgTrue($tokens, $pos)
            ? null
            : sprintf('%s:%d in_array() must pass strict true as 3rd argument.', $rel, $line);
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function isThirdArgTrue(array $tokens, int $openIdx): bool
    {
        $depth = 0;
        $commas = 0;
        $thirdArg = '';
        $count = count($tokens);

        for ($i = $openIdx; $i < $count; $i++) {
            $tk = $tokens[$i];
            $depth += $this->nestingDelta($tk);
            if ($depth === 0) {
                break;
            }
            $commas += ($tk === ',' && $depth === 1) ? 1 : 0;
            $thirdArg .= $this->thirdArgFragment($commas, $tk);
        }

        return $commas >= 2 && strtolower($thirdArg) === 'true';
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $tk
     */
    private function thirdArgFragment(int $commas, array|string $tk): string
    {
        if ($commas !== 2 || !is_array($tk) || in_array($tk[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            return '';
        }

        return $tk[1];
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $tk
     */
    private function nestingDelta(array|string $tk): int
    {
        if (is_array($tk)) {
            return in_array($tk[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true) ? 1 : 0;
        }

        return match ($tk) {
            '(', '[', '{' => 1,
            ')', ']', '}' => -1,
            default => 0,
        };
    }
}
