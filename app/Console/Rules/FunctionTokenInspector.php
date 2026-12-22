<?php

declare(strict_types=1);

namespace App\Console\Rules;

final class FunctionTokenInspector
{
    /** @var list<int> */
    private const array BRANCH_TOKENS = [
        T_IF, T_ELSEIF, T_FOR, T_FOREACH, T_WHILE, T_DO, T_CASE, T_CATCH,
        T_BOOLEAN_AND, T_BOOLEAN_OR, T_COALESCE,
    ];

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return ?array{name: string, line: int, params: int, length: int, cc: int, depth: int}
     */
    public function inspect(array $tokens, int $fnIndex): ?array
    {
        $fnToken = $tokens[$fnIndex];
        if (!is_array($fnToken)) {
            return null;
        }
        $nameToken = $this->findFunctionName($tokens, $fnIndex + 1);
        if ($nameToken === null) {
            return null;
        }

        [$params, $afterParams] = $this->countParameters($tokens, $nameToken['index'] + 1);
        $bodyStart = $this->findBodyOpenBrace($tokens, $afterParams);
        if ($bodyStart === null) {
            return ['name' => $nameToken['name'], 'line' => $fnToken[2], 'params' => $params, 'length' => 0, 'cc' => 1, 'depth' => 0];
        }

        $body = $this->scanBodyMetrics($tokens, $bodyStart, $fnToken[2]);

        return [
            'name' => $nameToken['name'],
            'line' => $fnToken[2],
            'params' => $params,
            'length' => $body['end_line'] - $fnToken[2] + 1,
            'cc' => $body['cc'],
            'depth' => $body['max_depth'],
        ];
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return ?array{name: string, index: int}
     */
    private function findFunctionName(array $tokens, int $start): ?array
    {
        $count = count($tokens);
        for ($i = $start; $i < $count; $i++) {
            $tk = $tokens[$i];
            if ($this->isIgnorableBeforeName($tk)) {
                continue;
            }
            if (!is_array($tk)) {
                return null;
            }

            return $tk[0] === T_STRING ? ['name' => $tk[1], 'index' => $i] : null;
        }

        return null;
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $token
     */
    private function isIgnorableBeforeName(array|string $token): bool
    {
        if ($token === '&') {
            return true;
        }

        return is_array($token)
            && in_array($token[0], [T_WHITESPACE, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG], true);
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return array{0: int, 1: int}
     */
    private function countParameters(array $tokens, int $start): array
    {
        $count = count($tokens);
        $openIdx = $this->findTokenChar($tokens, $start, '(');
        $depth = 0;
        $params = 0;

        for ($i = $openIdx; $i < $count; $i++) {
            $delta = $this->parenDelta($tokens[$i]);
            $depth += $delta;
            if ($delta < 0 && $depth === 0) {
                return [$params, $i + 1];
            }
            $params += $this->isTopLevelParam($depth, $tokens[$i]) ? 1 : 0;
        }

        return [$params, $count];
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function findTokenChar(array $tokens, int $start, string $target): int
    {
        $count = count($tokens);
        for ($i = $start; $i < $count; $i++) {
            if ($tokens[$i] === $target) {
                return $i;
            }
        }

        return $count;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function findBodyOpenBrace(array $tokens, int $start): ?int
    {
        $count = count($tokens);
        for ($i = $start; $i < $count; $i++) {
            if ($tokens[$i] === '{') {
                return $i;
            }
            if ($tokens[$i] === ';') {
                return null;
            }
        }

        return null;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return array{end_line: int, cc: int, max_depth: int}
     */
    private function scanBodyMetrics(array $tokens, int $braceIndex, int $startLine): array
    {
        $count = count($tokens);
        $depth = 0;
        $maxDepth = 0;
        $cc = 1;
        $endLine = $startLine;

        for ($i = $braceIndex; $i < $count; $i++) {
            $tk = $tokens[$i];
            $depth += $this->braceDelta($tk);
            $maxDepth = max($maxDepth, $depth - 1);
            if ($tk === '}' && $depth === 0) {
                break;
            }
            $endLine = is_array($tk) ? $tk[2] : $endLine;
            $cc += $this->branchWeight($tk);
        }

        return ['end_line' => $endLine, 'cc' => $cc, 'max_depth' => $maxDepth];
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $token
     */
    private function parenDelta(array|string $token): int
    {
        return match ($token) {
            '(' => 1,
            ')' => -1,
            default => 0,
        };
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $token
     */
    private function isTopLevelParam(int $depth, array|string $token): bool
    {
        return $depth === 1 && is_array($token) && $token[0] === T_VARIABLE;
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $token
     */
    private function braceDelta(array|string $token): int
    {
        if ($token === '}') {
            return -1;
        }
        if ($token === '{') {
            return 1;
        }
        if (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
            return 1;
        }

        return 0;
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string $token
     */
    private function branchWeight(array|string $token): int
    {
        if ($token === '?') {
            return 1;
        }

        return is_array($token) && in_array($token[0], self::BRANCH_TOKENS, true) ? 1 : 0;
    }
}
