<?php

declare(strict_types=1);

namespace App\Security;

use App\Exceptions\DomainRuleException;

final class PathGuard
{
    public static function resolveWithin(string $baseDir, string $relativePath, bool $mustBeFile = true): string
    {
        self::assertSafeRelativePath($relativePath);

        $realBase = realpath($baseDir);
        if ($realBase === false || !is_dir($realBase)) {
            throw new DomainRuleException('Base directory is unavailable.', 403, 'PATH_TRAVERSAL_BLOCKED');
        }

        $normalizedBase = rtrim($realBase, DIRECTORY_SEPARATOR);
        $realTarget = realpath($normalizedBase . DIRECTORY_SEPARATOR . $relativePath);
        if ($realTarget === false || !str_starts_with($realTarget, $normalizedBase . DIRECTORY_SEPARATOR)) {
            throw new DomainRuleException('Requested path escapes permitted root.', 403, 'PATH_TRAVERSAL_BLOCKED');
        }

        if ($mustBeFile && !is_file($realTarget)) {
            throw new DomainRuleException('Requested target is not a regular file.', 403, 'PATH_TRAVERSAL_BLOCKED');
        }

        return $realTarget;
    }

    private static function assertSafeRelativePath(string $relativePath): void
    {
        if ($relativePath === '' || str_contains($relativePath, "\0") || str_contains($relativePath, '\\')) {
            throw new DomainRuleException('Invalid path characters rejected.', 403, 'PATH_TRAVERSAL_BLOCKED');
        }

        if (str_starts_with($relativePath, '/') || preg_match('/^[A-Za-z]:/', $relativePath) === 1) {
            throw new DomainRuleException('Absolute path rejected by PathGuard.', 403, 'PATH_TRAVERSAL_BLOCKED');
        }

        self::assertNoTraversalSegments($relativePath);
    }

    private static function assertNoTraversalSegments(string $relativePath): void
    {
        foreach (explode('/', $relativePath) as $segment) {
            if ($segment === '..' || $segment === '.') {
                throw new DomainRuleException('Relative traversal segment rejected.', 403, 'PATH_TRAVERSAL_BLOCKED');
            }
        }
    }
}
