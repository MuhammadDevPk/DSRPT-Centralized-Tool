<?php

declare(strict_types=1);

namespace App\Console\Rules;

final readonly class SyntaxRuleChecker
{
    /** @var list<string> */
    private const array FORBIDDEN_FUNCTIONS = [
        'eval', 'extract', 'compact', 'unserialize',
        'var_dump', 'print_r', 'dd', 'phpinfo',
        'md5', 'sha1', 'crc32', 'rand', 'mt_rand', 'uniqid',
    ];

    /** @var list<string> */
    private const array HTTP_OUTPUT_FUNCTIONS = ['header', 'http_response_code'];

    /** @var list<string> */
    private const array SUPERGLOBALS = ['$_GET', '$_POST', '$_REQUEST', '$_COOKIE', '$_SERVER', '$_SESSION', '$GLOBALS'];

    /** @var list<string> */
    private const array SUPERGLOBAL_ALLOWLIST = [
        'app/Http/Request.php', 'app/Security/SessionManager.php', 'public/index.php', 'bin/console', 'bin/test',
    ];

    public function __construct(
        private PhpStandardRuleChecker $standards = new PhpStandardRuleChecker(),
    ) {
    }

    /**
     * @return list<string>
     */
    public function checkFile(string $relativePath, string $source): array
    {
        $violations = $this->checkHeaderAndLineEndings($relativePath, $source);
        if (str_starts_with($relativePath, 'resources/views/')) {
            return $violations;
        }

        $tokens = token_get_all($source);
        $context = [
            'rel' => $relativePath,
            'disallow_output' => $this->disallowsDirectOutput($relativePath),
        ];

        return [
            ...$violations,
            ...$this->checkTokens($context, $tokens),
            ...$this->standards->check($relativePath, $source, $tokens),
        ];
    }

    /**
     * @return list<string>
     */
    private function checkHeaderAndLineEndings(string $relativePath, string $source): array
    {
        $violations = [];
        if (str_contains($source, "\r\n")) {
            $violations[] = $relativePath . ': CRLF line endings detected (LF required).';
        }
        $lines = explode("\n", $source);
        if (str_ends_with($relativePath, '.php') && ($lines[2] ?? '') !== 'declare(strict_types=1);') {
            $violations[] = $relativePath . ': missing declare(strict_types=1); on line 3.';
        }

        return $violations;
    }

    /**
     * @param array{rel: string, disallow_output: bool} $ctx
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     * @return list<string>
     */
    private function checkTokens(array $ctx, array $tokens): array
    {
        $violations = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $finding = is_array($tokens[$i])
                ? $this->inspectNamedToken($ctx, $tokens, $i)
                : $this->inspectCharToken($ctx['rel'], $tokens, $i);
            if ($finding !== null) {
                $violations[] = $finding;
            }
        }

        return $violations;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function inspectCharToken(string $rel, array $tokens, int $idx): ?string
    {
        $char = $tokens[$idx];
        if ($char === '@' || $char === '`') {
            return $rel . ': forbidden operator "' . $char . '".';
        }
        if ($char !== '$') {
            return null;
        }

        return $this->detectVariableVariable($rel, $tokens[$idx + 1] ?? null);
    }

    /**
     * @param array{0: int, 1: string, 2: int}|string|null $next
     */
    private function detectVariableVariable(string $rel, array|string|null $next): ?string
    {
        if (is_array($next) && $next[0] === T_VARIABLE) {
            return sprintf('%s:%d forbidden variable-variable "$$".', $rel, $next[2]);
        }

        return null;
    }

    /**
     * @param array{rel: string, disallow_output: bool} $ctx
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function inspectNamedToken(array $ctx, array $tokens, int $idx): ?string
    {
        $token = $tokens[$idx];
        if (!is_array($token)) {
            return null;
        }
        [$id, $text, $line] = $token;
        $rel = $ctx['rel'];

        if ($id === T_CLOSE_TAG) {
            return sprintf('%s:%d closing PHP tag forbidden in pure PHP file.', $rel, $line);
        }
        if (in_array($id, [T_IS_EQUAL, T_IS_NOT_EQUAL, T_GLOBAL, T_EVAL], true)) {
            return sprintf('%s:%d forbidden construct "%s".', $rel, $line, $text);
        }
        if ($ctx['disallow_output'] && in_array($id, [T_ECHO, T_PRINT, T_EXIT], true)) {
            return sprintf('%s:%d direct output/exit "%s" forbidden in application layer.', $rel, $line, $text);
        }

        return $this->inspectVariableOrCall($ctx, $tokens, $idx);
    }

    /**
     * @param array{rel: string, disallow_output: bool} $ctx
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function inspectVariableOrCall(array $ctx, array $tokens, int $idx): ?string
    {
        $token = $tokens[$idx];
        if (!is_array($token)) {
            return null;
        }
        [$id, $text, $line] = $token;
        if ($id === T_VARIABLE) {
            return $this->checkSuperglobal($ctx['rel'], $text, $line);
        }

        $callName = $this->extractCallName($id, $text);
        if ($callName === null || !$this->isStandaloneCall($tokens, $idx)) {
            return null;
        }

        return $this->checkBlockedCall($ctx, $callName, $line);
    }

    private function extractCallName(int $id, string $text): ?string
    {
        if ($id === T_STRING) {
            return strtolower($text);
        }
        if ($id === T_NAME_FULLY_QUALIFIED) {
            $trimmed = ltrim($text, '\\');
            return !str_contains($trimmed, '\\') ? strtolower($trimmed) : null;
        }

        return null;
    }

    private function checkSuperglobal(string $rel, string $varName, int $line): ?string
    {
        if (!in_array($varName, self::SUPERGLOBALS, true) || in_array($rel, self::SUPERGLOBAL_ALLOWLIST, true)) {
            return null;
        }

        return sprintf('%s:%d superglobal %s forbidden outside Request/SessionManager.', $rel, $line, $varName);
    }

    /**
     * @param array{rel: string, disallow_output: bool} $ctx
     */
    private function checkBlockedCall(array $ctx, string $lowerName, int $line): ?string
    {
        $blocked = in_array($lowerName, self::FORBIDDEN_FUNCTIONS, true)
            || ($ctx['disallow_output'] && in_array($lowerName, self::HTTP_OUTPUT_FUNCTIONS, true));

        return $blocked ? sprintf('%s:%d forbidden function call %s().', $ctx['rel'], $line, $lowerName) : null;
    }

    /**
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private function isStandaloneCall(array $tokens, int $idx): bool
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
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_WHITESPACE) {
                return $tokens[$i];
            }
        }

        return null;
    }

    private function disallowsDirectOutput(string $rel): bool
    {
        return str_starts_with($rel, 'app/Http/Controllers/')
            || str_starts_with($rel, 'app/Http/Middleware/')
            || str_starts_with($rel, 'app/Services/')
            || str_starts_with($rel, 'app/Repositories/');
    }
}
