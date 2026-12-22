<?php

declare(strict_types=1);

namespace App\Repositories\Sqlite;

use App\Exceptions\StorageException;
use App\Support\Clock;
use PDO;

final readonly class MigrationRunner
{
    public function __construct(
        private SqliteConnection $connection,
        private Clock $clock,
        private string $migrationsPath,
    ) {
    }

    /**
     * @return list<string>
     */
    public function migrate(): array
    {
        $files = $this->discoverMigrationFiles();
        $pending = $this->pendingMigrationFiles($files);
        if ($pending === []) {
            return [];
        }

        $this->ensureMigrationsTable();
        $executed = [];

        foreach ($pending as $filename) {
            if ($this->applyIfPending($filename)) {
                $executed[] = $filename;
            }
        }

        return $executed;
    }

    /**
     * Lock-free read-only fast path so steady-state HTTP requests avoid write locks.
     *
     * @param list<string> $files
     * @return list<string>
     */
    private function pendingMigrationFiles(array $files): array
    {
        $applied = $this->readAppliedVersionsReadOnly();
        if ($applied === null) {
            return $files;
        }

        $pending = [];
        foreach ($files as $filename) {
            if (!isset($applied[$filename])) {
                $pending[] = $filename;
            }
        }

        return $pending;
    }

    /**
     * @return array<string, true>|null
     */
    private function readAppliedVersionsReadOnly(): ?array
    {
        $pdo = $this->connection->pdo();
        $tableStmt = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'schema_migrations' LIMIT 1");
        if ($tableStmt === false || $tableStmt->fetchColumn() === false) {
            return null;
        }

        $stmt = $pdo->query('SELECT version FROM schema_migrations');
        if ($stmt === false) {
            return null;
        }

        $applied = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $version) {
            if (is_string($version)) {
                $applied[$version] = true;
            }
        }

        return $applied;
    }

    private function ensureMigrationsTable(): void
    {
        $this->connection->transaction(static function (PDO $pdo): void {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS schema_migrations (version TEXT PRIMARY KEY, applied_at TEXT NOT NULL)',
            );
        });
    }

    /**
     * @return list<string>
     */
    private function discoverMigrationFiles(): array
    {
        $entries = $this->scanMigrationsDirectory();
        $baseDir = rtrim($this->migrationsPath, DIRECTORY_SEPARATOR);
        $files = [];

        foreach ($entries as $entry) {
            if ($this->isMigrationFile($baseDir, $entry)) {
                $files[] = $entry;
            }
        }

        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * @return list<string>
     */
    private function scanMigrationsDirectory(): array
    {
        if (!is_dir($this->migrationsPath) || !is_readable($this->migrationsPath)) {
            throw new StorageException('Migrations directory does not exist or is not readable.');
        }

        $entries = scandir($this->migrationsPath);
        if ($entries === false) {
            throw new StorageException('Unable to read migrations directory.');
        }

        return $entries;
    }

    private function isMigrationFile(string $baseDir, string $entry): bool
    {
        if (preg_match('/^\d{3}_[a-z0-9_]+\.sql$/', $entry) !== 1) {
            return false;
        }

        return is_file($baseDir . DIRECTORY_SEPARATOR . $entry);
    }

    private function applyIfPending(string $filename): bool
    {
        $fullPath = rtrim($this->migrationsPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;
        $sql = file_get_contents($fullPath);
        if (!is_string($sql) || trim($sql) === '') {
            throw new StorageException(sprintf('Migration file "%s" is empty or unreadable.', $filename));
        }

        $appliedAt = $this->clock->nowUtcIso();

        return $this->connection->transaction(static function (PDO $pdo) use ($sql, $filename, $appliedAt): bool {
            $check = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE version = :version LIMIT 1');
            $check->execute([':version' => $filename]);
            if ($check->fetchColumn() !== false) {
                return false;
            }

            $pdo->exec($sql);
            $stmt = $pdo->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (:version, :applied_at)');
            $stmt->execute([':version' => $filename, ':applied_at' => $appliedAt]);

            return true;
        });
    }
}
