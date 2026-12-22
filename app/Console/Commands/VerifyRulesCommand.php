<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Rules\BudgetRuleChecker;
use App\Console\Rules\SecurityViewRuleChecker;
use App\Console\Rules\SyntaxRuleChecker;
use App\Security\CanaryAuditScanner;
use Override;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final readonly class VerifyRulesCommand implements CommandInterface
{
    /** @var list<string> */
    private const array PHP_SCAN_DIRS = [
        'app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'tests',
    ];

    public function __construct(
        private SyntaxRuleChecker $syntax,
        private BudgetRuleChecker $budgets,
        private SecurityViewRuleChecker $viewRules,
        private CanaryAuditScanner $canaryScanner,
        private string $rootPath,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'verify:rules';
    }

    #[Override]
    public function description(): string
    {
        return 'Audit codebase for AGENTS.md budgets, PHP 8.x standards, view purity, and zero PII canaries.';
    }

    #[Override]
    public function execute(array $args): int
    {
        if ($args !== []) {
            fwrite(STDERR, "Unknown option(s) for verify:rules. Usage: php bin/console verify:rules\n");
            return 1;
        }

        $report = $this->audit();

        return $this->emitReport(
            $report['php_count'],
            $report['asset_count'],
            $report['tables_scanned'],
            $report['violations'],
        );
    }

    /**
     * @return array{php_count: int, asset_count: int, tables_scanned: int, violations: list<string>}
     */
    public function audit(): array
    {
        $phpFiles = $this->collectPhpFiles();
        $assetFiles = $this->collectAssetFiles();
        $violations = [...$this->auditPhpFiles($phpFiles), ...$this->auditAssetFiles($assetFiles)];
        $audit = $this->canaryScanner->scan();

        if (!$audit->clean) {
            $violations[] = sprintf('CanaryAuditScanner detected %d synthetic PII/manuscript leak(s).', $audit->canaryMatches);
        }

        return [
            'php_count' => count($phpFiles),
            'asset_count' => count($assetFiles),
            'tables_scanned' => $audit->tablesScanned,
            'violations' => $violations,
        ];
    }

    /**
     * @param list<string> $files
     * @return list<string>
     */
    private function auditPhpFiles(array $files): array
    {
        $violations = [];
        foreach ($files as $rel) {
            $source = file_get_contents($this->rootPath . '/' . $rel);
            if (!is_string($source)) {
                $violations[] = $rel . ': unable to read file.';
                continue;
            }
            $violations = [
                ...$violations,
                ...$this->syntax->checkFile($rel, $source),
                ...$this->budgets->checkFile($rel, $source),
                ...(str_starts_with($rel, 'resources/views/') ? $this->viewRules->checkView($rel, $source) : []),
            ];
        }

        return $violations;
    }

    /**
     * @param list<string> $files
     * @return list<string>
     */
    private function auditAssetFiles(array $files): array
    {
        $violations = [];
        foreach ($files as $rel) {
            $content = file_get_contents($this->rootPath . '/' . $rel);
            if (!is_string($content)) {
                $violations[] = $rel . ': unable to read asset.';
                continue;
            }
            $violations = [...$violations, ...$this->viewRules->checkAsset($rel, $content)];
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function collectPhpFiles(): array
    {
        $files = [];
        foreach (self::PHP_SCAN_DIRS as $dir) {
            $files = [...$files, ...$this->scanDirectory($dir, ['.php'])];
        }
        foreach (['bin/console', 'bin/test'] as $bin) {
            if (is_file($this->rootPath . '/' . $bin)) {
                $files[] = $bin;
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * @return list<string>
     */
    private function collectAssetFiles(): array
    {
        $files = $this->scanDirectory('public/assets', ['.js', '.css']);
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * @param list<string> $extensions
     * @return list<string>
     */
    private function scanDirectory(string $subDir, array $extensions): array
    {
        $absDir = $this->rootPath . '/' . $subDir;
        if (!is_dir($absDir)) {
            return [];
        }

        $matched = [];
        $prefixLen = strlen($this->rootPath) + 1;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absDir));
        foreach ($iterator as $item) {
            if (!$item instanceof SplFileInfo || !$item->isFile()) {
                continue;
            }
            $path = $item->getPathname();
            if ($this->hasAllowedExtension($path, $extensions)) {
                $matched[] = substr($path, $prefixLen);
            }
        }

        return $matched;
    }

    /**
     * @param list<string> $extensions
     */
    private function hasAllowedExtension(string $path, array $extensions): bool
    {
        foreach ($extensions as $ext) {
            if (str_ends_with($path, $ext)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $violations
     */
    private function emitReport(int $phpCount, int $assetCount, int $tablesScanned, array $violations): int
    {
        if ($violations === []) {
            fwrite(STDOUT, sprintf(
                "PASS verify:rules — audited %d PHP/view files, %d JS/CSS assets, and %d SQLite tables: 0 violations, 0 PII canary leaks.\n",
                $phpCount,
                $assetCount,
                $tablesScanned,
            ));
            return 0;
        }

        fwrite(STDERR, sprintf("FAIL verify:rules — %d violation(s) found:\n", count($violations)));
        foreach ($violations as $violation) {
            fwrite(STDERR, '  - ' . $violation . "\n");
        }

        return 1;
    }
}
