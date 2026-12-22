<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Console\Commands\VerifyRulesCommand;
use App\Console\Rules\BudgetRuleChecker;
use App\Console\Rules\SecurityViewRuleChecker;
use App\Console\Rules\SyntaxRuleChecker;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteConnection;
use App\Security\CanaryAuditScanner;
use App\Support\Clock;
use Tests\TestCase;

final class RuleCheckersAndVerifyCommandTest extends TestCase
{
    private string $tempDbPath = '';

    private string $tempLogPath = '';

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(8));
        $this->tempDbPath = sys_get_temp_dir() . '/dsrpt_p10_rules_' . $suffix . '.sqlite';
        $this->tempLogPath = sys_get_temp_dir() . '/dsrpt_p10_rules_' . $suffix . '.log';
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempDbPath, $this->tempDbPath . '-wal', $this->tempDbPath . '-shm', $this->tempLogPath] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testSyntaxRuleCheckerCatchesForbiddenConstructsAndPhp8Standards(): void
    {
        $checker = new SyntaxRuleChecker();
        $badController = "<?php\n\nnamespace App\\Http\\Controllers;\n\nuse Z\\Beta;\nuse A\\Alpha;\n\nfinal class Bad {\n"
            . "    public function run(string \$x = null, #[Attr('a', 'b')] \$untyped = null): void {\n"
            . "        \$a = \$_POST['a'];\n"
            . "        \$b = (integer) \$a;\n"
            . "        \$c = \$this->in_array(1, [1, 2]) && in_array(1, [1, 2], true /* strict */);\n"
            . "        if (\$a == 1 || \\in_array(\$b, [1, 2])) { echo @\\md5('x'); }\n"
            . "    }\n}\n?>";

        $violations = $checker->checkFile('app/Http/Controllers/Bad.php', $badController);
        $joined = implode("\n", $violations);

        $this->assertStringContainsString('declare(strict_types=1);', $joined);
        $this->assertStringContainsString('use imports must be sorted', $joined);
        $this->assertStringContainsString('implicit nullable parameter', $joined);
        $this->assertSame(1, substr_count($joined, 'implicit nullable parameter'));
        $this->assertStringContainsString('non-canonical cast "(integer)"', $joined);
        $this->assertStringContainsString('in_array() must pass strict true', $joined);
        $this->assertSame(1, substr_count($joined, 'in_array() must pass strict true'));
        $this->assertStringContainsString('closing PHP tag', $joined);
        $this->assertStringContainsString('superglobal $_POST', $joined);
        $this->assertStringContainsString('forbidden construct "=="', $joined);
        $this->assertStringContainsString('direct output/exit "echo"', $joined);
        $this->assertStringContainsString('forbidden operator "@"', $joined);
        $this->assertStringContainsString('forbidden function call md5()', $joined);
    }

    public function testBudgetRuleCheckerEnforcesControllerLinesParamsDepthAndInterpolationSafety(): void
    {
        $checker = new BudgetRuleChecker();
        $badController = "<?php\n\ndeclare(strict_types=1);\nfinal class Heavy {\n"
            . "    public function &act(int \$a, int \$b, int \$c, int \$d, int \$e): int {\n"
            . "        \$pdo = new PDO('sqlite::memory:');\n"
            . "        \$s = \"hi {\$a}\";\n"
            . "        if (\$a) { if (\$b) { if (\$c) { if (\$d) { \$e++; } } } }\n"
            . str_repeat("        \$a++;\n", 18)
            . "        return \$e;\n    }\n}\n";

        $violations = $checker->checkFile('app/Http/Controllers/Heavy.php', $badController);
        $joined = implode("\n", $violations);

        $this->assertStringContainsString('PDO', $joined);
        $this->assertStringContainsString('5 params exceeds ceiling 4', $joined);
        $this->assertStringContainsString('exceeds ceiling 20', $joined);
        $this->assertStringContainsString('nesting depth 4 exceeds ceiling 3', $joined);
    }

    public function testSecurityViewRuleCheckerBlocksRawEchoInlineScriptsCdnAndInnerHtml(): void
    {
        $checker = new SecurityViewRuleChecker();
        $badView = '<script>alert(1)</script><script src="https://evil.example/a.js"></script>'
            . '<a href="javascript:alert(1)">x</a><div onclick="x()" style="color:red"><?= e($ok) . $raw ?><?php echo $raw; ?></div>'
            . '<link href="https://fonts.googleapis.com/css">';
        $viewViolations = implode("\n", $checker->checkView('resources/views/bad.php', $badView));

        $this->assertStringContainsString('raw unescaped echo outside e(...)', $viewViolations);
        $this->assertStringContainsString('raw unescaped echo/print statement', $viewViolations);
        $this->assertStringContainsString('inline <script>', $viewViolations);
        $this->assertStringContainsString('external script source URL', $viewViolations);
        $this->assertStringContainsString('unsafe javascript/vbscript URI', $viewViolations);
        $this->assertStringContainsString('inline <style> or style attribute', $viewViolations);
        $this->assertStringContainsString('inline on* event handler', $viewViolations);
        $this->assertStringContainsString('external CDN', $viewViolations);

        $jsViolations = implode("\n", $checker->checkAsset('public/assets/js/bad.js', 'node.innerHTML = data; eval("1");'));
        $this->assertStringContainsString('unsafe HTML sink', $jsViolations);
        $this->assertStringContainsString('dynamic code execution', $jsViolations);
    }

    public function testVerifyRulesCommandPassesSelfAuditAcrossEntireRepository(): void
    {
        $root = dirname(__DIR__, 2);
        $clock = Clock::fixed(1766323200, 'UTC');
        $conn = new SqliteConnection($this->tempDbPath);
        (new MigrationRunner($conn, $clock, $root . '/database/migrations'))->migrate();

        $command = new VerifyRulesCommand(
            new SyntaxRuleChecker(),
            new BudgetRuleChecker(),
            new SecurityViewRuleChecker(),
            new CanaryAuditScanner($conn, $clock, $this->tempLogPath),
            $root,
        );

        $report = $command->audit();
        $this->assertSame('verify:rules', $command->name());
        $this->assertTrue($report['php_count'] >= 150);
        $this->assertSame(2, $report['asset_count']);
        $this->assertSame(5, $report['tables_scanned']);
        $this->assertSame([], $report['violations']);
    }
}
