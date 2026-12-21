<?php

declare(strict_types=1);

namespace App\Repositories\Sqlite;

use App\Exceptions\AppException;
use App\Exceptions\StorageException;
use PDO;
use PDOException;
use Throwable;

final class SqliteConnection
{
    private ?PDO $pdo = null;

    private int $transactionDepth = 0;

    public function __construct(
        private readonly string $dbPath,
    ) {
        if ($dbPath === '' || $dbPath !== trim($dbPath) || str_contains($dbPath, "\0")) {
            throw new StorageException('SQLite database path must be a non-empty valid path.');
        }
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $this->prepareDirectory();
            $pdo = $this->openConnection();
            $this->applyPragmas($pdo);
            $this->pdo = $pdo;
            $this->hardenPermissions();
        }

        return $this->pdo;
    }

    public function dbPath(): string
    {
        return $this->dbPath;
    }

    /**
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $pdo = $this->pdo();
        $depth = $this->transactionDepth;
        $savepoint = 'sp_' . $depth;
        $this->beginLevel($pdo, $depth, $savepoint);
        $this->transactionDepth++;

        try {
            $result = $callback($pdo);
            $this->commitLevel($pdo, $depth, $savepoint);

            return $result;
        } catch (Throwable $e) {
            $this->rollbackLevel($pdo, $depth, $savepoint);
            if ($e instanceof AppException) {
                throw $e;
            }
            throw new StorageException('Database transaction failed.', $e);
        } finally {
            $this->transactionDepth = max(0, $this->transactionDepth - 1);
        }
    }

    /**
     * @return array<string, int|string>
     */
    public function pragmas(): array
    {
        return [
            'journal_mode' => strtolower($this->queryPragmaString('PRAGMA journal_mode')),
            'foreign_keys' => $this->queryPragmaInt('PRAGMA foreign_keys'),
            'secure_delete' => $this->queryPragmaInt('PRAGMA secure_delete'),
            'busy_timeout' => $this->queryPragmaInt('PRAGMA busy_timeout'),
            'synchronous' => $this->queryPragmaInt('PRAGMA synchronous'),
        ];
    }

    private function queryPragmaString(string $pragmaSql): string
    {
        $value = $this->queryScalar($pragmaSql);
        if (is_string($value)) {
            return $value;
        }

        throw new StorageException('Unexpected non-string SQLite PRAGMA result.');
    }

    private function queryPragmaInt(string $pragmaSql): int
    {
        $value = $this->queryScalar($pragmaSql);
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        throw new StorageException('Unexpected non-integer SQLite PRAGMA result.');
    }

    private function queryScalar(string $pragmaSql): mixed
    {
        $stmt = $this->pdo()->query($pragmaSql);
        if ($stmt === false) {
            throw new StorageException('Failed to read SQLite PRAGMA state.');
        }

        return $stmt->fetchColumn();
    }

    private function prepareDirectory(): void
    {
        if ($this->dbPath === ':memory:') {
            return;
        }

        $dir = dirname($this->dbPath);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new StorageException('Unable to create SQLite storage directory.');
        }
    }

    private function openConnection(): PDO
    {
        try {
            return new PDO('sqlite:' . $this->dbPath, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new StorageException('Unable to open SQLite database connection.', $e);
        }
    }

    private function applyPragmas(PDO $pdo): void
    {
        try {
            $pdo->exec('PRAGMA busy_timeout = 5000;');
            $pdo->exec('PRAGMA foreign_keys = ON;');
            $pdo->exec('PRAGMA synchronous = NORMAL;');
            $pdo->exec('PRAGMA secure_delete = ON;');
            $pdo->exec('PRAGMA journal_mode = WAL;');
        } catch (PDOException $e) {
            throw new StorageException('Unable to apply mandatory SQLite PRAGMAs.', $e);
        }
    }

    private function hardenPermissions(): void
    {
        if ($this->dbPath === ':memory:') {
            return;
        }

        foreach ([$this->dbPath, $this->dbPath . '-wal', $this->dbPath . '-shm'] as $file) {
            $this->hardenFileMode($file);
        }
    }

    private function hardenFileMode(string $file): void
    {
        if (!is_file($file)) {
            return;
        }

        $perms = fileperms($file);
        if (!is_int($perms) || ($perms & 0777) === 0640) {
            return;
        }

        if (function_exists('posix_geteuid') && fileowner($file) !== posix_geteuid()) {
            return;
        }

        chmod($file, 0640);
    }

    private function beginLevel(PDO $pdo, int $depth, string $savepoint): void
    {
        try {
            $pdo->exec($depth === 0 ? 'BEGIN IMMEDIATE' : 'SAVEPOINT ' . $savepoint);
        } catch (PDOException $e) {
            throw new StorageException('Unable to start SQLite write transaction.', $e);
        }
    }

    private function commitLevel(PDO $pdo, int $depth, string $savepoint): void
    {
        try {
            $pdo->exec($depth === 0 ? 'COMMIT' : 'RELEASE SAVEPOINT ' . $savepoint);
        } catch (PDOException $e) {
            throw new StorageException('Unable to commit SQLite write transaction.', $e);
        }
    }

    private function rollbackLevel(PDO $pdo, int $depth, string $savepoint): void
    {
        try {
            if ($depth === 0) {
                $pdo->exec('ROLLBACK');
                return;
            }
            $pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
        } catch (PDOException) {
            // Preserve the original failure when SQLite has already auto-rolled back.
        }
    }
}
