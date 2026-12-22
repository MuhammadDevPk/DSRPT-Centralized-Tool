<?php

declare(strict_types=1);

namespace App\Console\Rules;

final readonly class BudgetRuleChecker
{
    private const int MAX_CLASS_LINES = 250;

    private const int MAX_CONTROLLER_LINES = 20;

    private const int MAX_METHOD_LINES = 45;

    private const int MAX_CYCLOMATIC = 7;

    private const int MAX_DEPTH = 3;

    private const int MAX_CONSTRUCTOR_DEPS = 5;

    private const int MAX_METHOD_PARAMS = 4;

    public function __construct(
        private FunctionTokenInspector $inspector = new FunctionTokenInspector(),
    ) {
    }

    /**
     * @return list<string>
     */
    public function checkFile(string $relativePath, string $source): array
    {
        if (str_starts_with($relativePath, 'resources/views/')) {
            return [];
        }

        $violations = $this->checkFileLevelRules($relativePath, $source);
        $tokens = token_get_all($source);
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
                continue;
            }
            $fn = $this->inspector->inspect($tokens, $i);
            if ($fn !== null) {
                $violations = [...$violations, ...$this->evaluateMetrics($relativePath, $fn)];
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function checkFileLevelRules(string $relativePath, string $source): array
    {
        $violations = [];
        $lineCount = count(explode("\n", rtrim($source, "\n")));
        if (str_starts_with($relativePath, 'app/') && $lineCount > self::MAX_CLASS_LINES) {
            $violations[] = sprintf('%s: file length %d exceeds hard ceiling %d.', $relativePath, $lineCount, self::MAX_CLASS_LINES);
        }
        if (str_starts_with($relativePath, 'app/Http/Controllers/') && (str_contains($source, 'PDO') || str_contains($source, 'SqliteConnection'))) {
            $violations[] = $relativePath . ': controllers must not reference PDO or SqliteConnection.';
        }

        return $violations;
    }

    /**
     * @param array{name: string, line: int, params: int, length: int, cc: int, depth: int} $fn
     * @return list<string>
     */
    private function evaluateMetrics(string $rel, array $fn): array
    {
        $violations = [];
        $paramViolation = $this->checkParamCeiling($rel, $fn);
        if ($paramViolation !== null) {
            $violations[] = $paramViolation;
        }

        $maxLines = str_starts_with($rel, 'app/Http/Controllers/') ? self::MAX_CONTROLLER_LINES : self::MAX_METHOD_LINES;
        if ($fn['length'] > $maxLines) {
            $violations[] = sprintf('%s:%d %s(): %d lines exceeds ceiling %d.', $rel, $fn['line'], $fn['name'], $fn['length'], $maxLines);
        }
        if ($fn['cc'] > self::MAX_CYCLOMATIC) {
            $violations[] = sprintf('%s:%d %s(): cyclomatic complexity %d exceeds ceiling %d.', $rel, $fn['line'], $fn['name'], $fn['cc'], self::MAX_CYCLOMATIC);
        }
        if ($fn['depth'] > self::MAX_DEPTH) {
            $violations[] = sprintf('%s:%d %s(): nesting depth %d exceeds ceiling %d.', $rel, $fn['line'], $fn['name'], $fn['depth'], self::MAX_DEPTH);
        }

        return $violations;
    }

    /**
     * @param array{name: string, line: int, params: int, length: int, cc: int, depth: int} $fn
     */
    private function checkParamCeiling(string $rel, array $fn): ?string
    {
        if ($this->isDtoConstructor($rel, $fn['name'])) {
            return null;
        }
        $maxParams = $fn['name'] === '__construct' ? self::MAX_CONSTRUCTOR_DEPS : self::MAX_METHOD_PARAMS;
        if ($fn['params'] <= $maxParams) {
            return null;
        }

        return sprintf('%s:%d %s(): %d params exceeds ceiling %d.', $rel, $fn['line'], $fn['name'], $fn['params'], $maxParams);
    }

    private function isDtoConstructor(string $rel, string $fnName): bool
    {
        if ($fnName !== '__construct') {
            return false;
        }

        return str_starts_with($rel, 'app/DTOs/') || $rel === 'app/Http/Request.php';
    }
}
