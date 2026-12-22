<?php

declare(strict_types=1);

namespace App\Console\Rules;

final class ImplicitNullableChecker
{
    /** @var list<int> */
    private const array SKIPPED_TYPE_TOKENS = [
        T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_PUBLIC, T_PROTECTED, T_PRIVATE,
        T_READONLY, T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_ELLIPSIS,
    ];

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return list<string>
     */
    public function checkFunction(string $rel, array $tokens, int $fnIdx): array
    {
        $openIdx = $this->findParamOpenParen($tokens, $fnIdx + 1);
        if ($openIdx === null) {
            return [];
        }

        $violations = [];
        foreach ($this->splitParamSegments($tokens, $openIdx) as $segment) {
            $line = $this->findImplicitNullableLine($segment);
            if ($line !== null) {
                $violations[] = sprintf('%s:%d implicit nullable parameter deprecated in PHP 8.4+; use explicit ?Type.', $rel, $line);
            }
        }

        return $violations;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function findParamOpenParen(array $tokens, int $start): ?int
    {
        $count = count($tokens);
        for ($i = $start; $i < $count; $i++) {
            if ($tokens[$i] === '(') {
                return $i;
            }
            if (in_array($tokens[$i], ['{', ';'], true)) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return list<list<array{0: int, 1: string, 2: int}|string>>
     */
    private function splitParamSegments(array $tokens, int $openIdx): array
    {
        $segments = [];
        $current = [];
        $depth = 0;
        $count = count($tokens);

        for ($i = $openIdx; $i < $count; $i++) {
            $tk = $tokens[$i];
            $depth += $this->segmentNestingDelta($tk);
            if ($depth === 0) {
                break;
            }
            if ($i > $openIdx) {
                $this->pushSegmentToken($tk, $depth, $current, $segments);
            }
        }
        if ($current !== []) {
            $segments[] = $current;
        }

        return $segments;
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $tk
     */
    private function segmentNestingDelta(array|string $tk): int
    {
        if (is_array($tk)) {
            return in_array($tk[0], [T_ATTRIBUTE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true) ? 1 : 0;
        }

        return match ($tk) {
            '(', '[', '{' => 1,
            ')', ']', '}' => -1,
            default => 0,
        };
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $tk
     * @param list<array{0: int, 1: string, 2: int}|string> $current
     * @param list<list<array{0: int, 1: string, 2: int}|string>> $segments
     */
    private function pushSegmentToken(array|string $tk, int $depth, array &$current, array &$segments): void
    {
        if ($tk === ',' && $depth === 1) {
            $segments[] = $current;
            $current = [];
            return;
        }
        $current[] = $tk;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $segment
     */
    private function findImplicitNullableLine(array $segment): ?int
    {
        $varIdx = $this->findParamVarIndex($segment);
        if ($varIdx === null || !$this->defaultsToNull($segment, $varIdx + 1)) {
            return null;
        }

        return $this->hasNonNullableType(array_slice($segment, 0, $varIdx)) ? $this->firstTokenLine($segment) : null;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $segment
     */
    private function findParamVarIndex(array $segment): ?int
    {
        foreach ($segment as $idx => $tk) {
            if (is_array($tk) && $tk[0] === T_VARIABLE) {
                return $idx;
            }
        }

        return null;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $segment
     */
    private function defaultsToNull(array $segment, int $start): bool
    {
        $filtered = [];
        $count = count($segment);
        for ($i = $start; $i < $count; $i++) {
            $tk = $segment[$i];
            if (!is_array($tk) || !in_array($tk[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $filtered[] = $tk;
            }
        }

        return count($filtered) === 2
            && $filtered[0] === '='
            && is_array($filtered[1])
            && strtolower($filtered[1][1]) === 'null';
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $typeTokens
     */
    private function hasNonNullableType(array $typeTokens): bool
    {
        $hasType = false;
        foreach ($this->stripAttributes($typeTokens) as $tk) {
            if ($tk === '?' || $this->isExplicitNullType($tk)) {
                return false;
            }
            if (!$this->isIgnoredTypeToken($tk)) {
                $hasType = true;
            }
        }

        return $hasType;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return list<array{0: int, 1: string, 2: int}|string>
     */
    private function stripAttributes(array $tokens): array
    {
        $cleaned = [];
        $attrDepth = 0;
        foreach ($tokens as $tk) {
            $attrDepth = $this->nextAttrDepth($tk, $attrDepth);
            if ($attrDepth === 0 && $tk !== ']') {
                $cleaned[] = $tk;
            }
        }

        return $cleaned;
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $tk
     */
    private function nextAttrDepth(array|string $tk, int $attrDepth): int
    {
        if (is_array($tk) && $tk[0] === T_ATTRIBUTE) {
            return $attrDepth + 1;
        }
        if ($attrDepth === 0) {
            return 0;
        }

        return $attrDepth + match ($tk) {
            '[' => 1,
            ']' => -1,
            default => 0,
        };
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $tk
     */
    private function isExplicitNullType(array|string $tk): bool
    {
        return is_array($tk) && in_array(strtolower($tk[1]), ['null', 'mixed'], true);
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $tk
     */
    private function isIgnoredTypeToken(array|string $tk): bool
    {
        return !is_array($tk) || in_array($tk[0], self::SKIPPED_TYPE_TOKENS, true);
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $segment
     */
    private function firstTokenLine(array $segment): ?int
    {
        foreach ($segment as $tk) {
            if (is_array($tk)) {
                return $tk[2];
            }
        }

        return null;
    }
}
