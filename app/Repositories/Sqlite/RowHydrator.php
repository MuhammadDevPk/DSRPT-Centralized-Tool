<?php

declare(strict_types=1);

namespace App\Repositories\Sqlite;

use App\Exceptions\StorageException;
use PDO;
use PDOStatement;

final class RowHydrator
{
    /**
     * @param array<string, mixed> $row
     */
    public static function str(array $row, string $column): string
    {
        $val = $row[$column] ?? null;

        return is_string($val) ? $val : throw new StorageException(sprintf('Expected string column "%s".', $column));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableStr(array $row, string $column): ?string
    {
        $val = $row[$column] ?? null;
        if ($val === null) {
            return null;
        }

        return is_string($val) ? $val : throw new StorageException(sprintf('Expected nullable string column "%s".', $column));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function int(array $row, string $column): int
    {
        $val = $row[$column] ?? null;
        if (is_int($val)) {
            return $val;
        }
        if (is_string($val)) {
            $parsed = filter_var($val, FILTER_VALIDATE_INT);
            if (is_int($parsed)) {
                return $parsed;
            }
        }

        throw new StorageException(sprintf('Expected integer column "%s".', $column));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableInt(array $row, string $column): ?int
    {
        if (!array_key_exists($column, $row) || $row[$column] === null) {
            return null;
        }

        return self::int($row, $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function bool(array $row, string $column): bool
    {
        return self::int($row, $column) !== 0;
    }

    public static function clampLimit(int $limit, int $max = 50): int
    {
        return max(1, min($max, $limit));
    }

    public static function insertId(PDO $pdo): int
    {
        $raw = $pdo->lastInsertId();
        if (!is_string($raw)) {
            throw new StorageException('SQLite failed to return a valid row insert ID.');
        }

        $parsed = filter_var($raw, FILTER_VALIDATE_INT);
        if (!is_int($parsed) || $parsed < 1) {
            throw new StorageException('SQLite returned an invalid row insert ID.');
        }

        return $parsed;
    }

    public static function fetchCount(PDOStatement $stmt): int
    {
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return 0;
        }

        /** @var array<string, mixed> $row */
        return self::int($row, 'total');
    }
}
