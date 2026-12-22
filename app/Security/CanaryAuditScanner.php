<?php

declare(strict_types=1);

namespace App\Security;

use App\DTOs\AuditReportDto;
use App\Repositories\Sqlite\SqliteConnection;
use App\Support\Clock;
use PDO;

final readonly class CanaryAuditScanner
{
    /** @var list<string> */
    private const array AUDITED_TABLES = [
        'services',
        'incidents',
        'alerts',
        'error_events',
        'ai_gateway_logs',
    ];

    public function __construct(
        private SqliteConnection $connection,
        private Clock $clock,
        private string $logPath,
    ) {
    }

    public function scan(): AuditReportDto
    {
        $markers = PiiPatternRegistry::canaryMarkers();
        $pdo = $this->connection->pdo();
        $tablesScanned = 0;
        $matches = 0;

        foreach (self::AUDITED_TABLES as $table) {
            if (!$this->tableExists($pdo, $table)) {
                continue;
            }
            $tablesScanned++;
            $matches += $this->scanTable($pdo, $table, $markers);
        }

        $logScan = $this->scanLogFile($markers);
        $matches += $logScan['matches'];

        return new AuditReportDto(
            $matches === 0,
            $tablesScanned,
            $logScan['bytes'],
            $matches,
            $this->clock->nowUtcIso(),
        );
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
        $stmt->execute([':name' => $table]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param list<string> $markers
     */
    private function scanTable(PDO $pdo, string $table, array $markers): int
    {
        $stmt = $pdo->query('SELECT * FROM ' . $table);
        if ($stmt === false) {
            return 0;
        }

        $hits = 0;
        while (is_array($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            foreach ($row as $value) {
                if (is_string($value)) {
                    $hits += $this->countMarkers($value, $markers);
                }
            }
        }

        return $hits;
    }

    /**
     * @param list<string> $markers
     * @return array{bytes: int, matches: int}
     */
    private function scanLogFile(array $markers): array
    {
        if (!is_file($this->logPath) || !is_readable($this->logPath)) {
            return ['bytes' => 0, 'matches' => 0];
        }

        $handle = fopen($this->logPath, 'rb');
        if ($handle === false) {
            return ['bytes' => 0, 'matches' => 0];
        }

        $bytes = 0;
        $matches = 0;
        try {
            while (($line = fgets($handle)) !== false) {
                $bytes += strlen($line);
                $matches += $this->countMarkers($line, $markers);
            }
        } finally {
            fclose($handle);
        }

        return ['bytes' => $bytes, 'matches' => $matches];
    }

    /**
     * @param list<string> $markers
     */
    private function countMarkers(string $haystack, array $markers): int
    {
        $hits = 0;
        foreach ($markers as $marker) {
            if (stripos($haystack, $marker) !== false) {
                $hits++;
            }
        }

        return $hits;
    }
}
