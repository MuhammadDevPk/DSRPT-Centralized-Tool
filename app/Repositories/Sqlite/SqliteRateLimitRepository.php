<?php

declare(strict_types=1);

namespace App\Repositories\Sqlite;

use App\Repositories\Contracts\RateLimitRepositoryInterface;
use Override;
use PDO;

final readonly class SqliteRateLimitRepository implements RateLimitRepositoryInterface
{
    public function __construct(
        private SqliteConnection $connection,
    ) {
    }

    #[Override]
    public function hit(string $bucketKey, int $limit, int $windowSeconds, int $now): array
    {
        $safeLimit = max(1, $limit);
        $safeWindow = max(1, $windowSeconds);

        return $this->connection->transaction(function (PDO $pdo) use ($bucketKey, $safeLimit, $safeWindow, $now): array {
            $row = $this->findActiveBucket($pdo, $bucketKey, $now);
            if ($row === null) {
                $this->resetBucket($pdo, $bucketKey, $now + $safeWindow);
                return ['allowed' => true, 'remaining' => $safeLimit - 1, 'retry_after' => 0];
            }

            if ($row['hit_count'] >= $safeLimit) {
                return ['allowed' => false, 'remaining' => 0, 'retry_after' => max(1, $row['window_reset_at'] - $now)];
            }

            $newCount = $row['hit_count'] + 1;
            $pdo->prepare('UPDATE rate_limits SET hit_count = :cnt WHERE bucket_key = :key')
                ->execute([':cnt' => $newCount, ':key' => $bucketKey]);

            return ['allowed' => true, 'remaining' => max(0, $safeLimit - $newCount), 'retry_after' => 0];
        });
    }

    #[Override]
    public function pruneExpired(int $now): int
    {
        return $this->connection->transaction(static function (PDO $pdo) use ($now): int {
            $stmt = $pdo->prepare('DELETE FROM rate_limits WHERE window_reset_at <= :now');
            $stmt->execute([':now' => $now]);

            return $stmt->rowCount();
        });
    }

    /**
     * @return array{hit_count: int, window_reset_at: int}|null
     */
    private function findActiveBucket(PDO $pdo, string $bucketKey, int $now): ?array
    {
        $stmt = $pdo->prepare('SELECT hit_count, window_reset_at FROM rate_limits WHERE bucket_key = :key LIMIT 1');
        $stmt->execute([':key' => $bucketKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row) || !is_int($row['hit_count'] ?? null) || !is_int($row['window_reset_at'] ?? null)) {
            return null;
        }

        if ($row['window_reset_at'] <= $now) {
            return null;
        }

        return ['hit_count' => $row['hit_count'], 'window_reset_at' => $row['window_reset_at']];
    }

    private function resetBucket(PDO $pdo, string $bucketKey, int $windowResetAt): void
    {
        $sql = 'INSERT INTO rate_limits (bucket_key, hit_count, window_reset_at) VALUES (:key, 1, :reset)'
            . ' ON CONFLICT(bucket_key) DO UPDATE SET hit_count = 1, window_reset_at = excluded.window_reset_at';
        $pdo->prepare($sql)->execute([':key' => $bucketKey, ':reset' => $windowResetAt]);
    }
}
