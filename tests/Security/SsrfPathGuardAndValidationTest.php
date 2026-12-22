<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Exceptions\DomainRuleException;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteConnection;
use App\Security\CsrfTokenManager;
use App\Security\PathGuard;
use App\Security\RetentionPruner;
use App\Security\SessionManager;
use App\Security\UrlAllowlist;
use App\Support\Clock;
use App\Support\Config;
use Database\Seeders\DsrptBaselineSeeder;
use Tests\TestCase;

final class SsrfPathGuardAndValidationTest extends TestCase
{
    private string $tempBaseDir = '';

    private string $tempSiblingDir = '';

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(6));
        $this->tempBaseDir = sys_get_temp_dir() . '/dsrpt_pg_' . $suffix;
        $this->tempSiblingDir = $this->tempBaseDir . '_evil';
        mkdir($this->tempBaseDir . '/sub', 0750, true);
        mkdir($this->tempSiblingDir, 0750, true);
        file_put_contents($this->tempBaseDir . '/sub/ok.txt', 'ok');
        file_put_contents($this->tempSiblingDir . '/secret.txt', 'nope');
    }

    protected function tearDown(): void
    {
        foreach ([
            $this->tempBaseDir . '/sub/ok.txt',
            $this->tempBaseDir . '/escape.txt',
            $this->tempSiblingDir . '/secret.txt',
        ] as $file) {
            if (is_link($file) || is_file($file)) {
                unlink($file);
            }
        }
        foreach ([$this->tempBaseDir . '/sub', $this->tempBaseDir, $this->tempSiblingDir] as $dir) {
            if (is_dir($dir)) {
                rmdir($dir);
            }
        }
    }

    public function testUrlAllowlistBlocksSsrfVectorsAndEnforcesHardenedCurlOptions(): void
    {
        $allowlist = new UrlAllowlist(['eu.api.openai.com', 'de.sentry.io'], 3, 10);
        $allowlist->assertAllowed('https://eu.api.openai.com/v1/responses');
        $allowlist->assertAllowed('https://de.sentry.io/api/0/envelope/');

        foreach ($this->blockedUrls() as $url) {
            $this->assertUrlBlocked($allowlist, $url);
        }

        $opts = $allowlist->curlOptions();
        $this->assertSame(false, $opts[CURLOPT_FOLLOWLOCATION]);
        $this->assertSame(true, $opts[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(2, $opts[CURLOPT_SSL_VERIFYHOST]);
    }

    public function testUrlAllowlistClassifiesPrivateCgnatAndIpv4MappedIpv6Ranges(): void
    {
        $allowlist = new UrlAllowlist(['eu.api.openai.com']);

        foreach (['127.0.0.1', '169.254.169.254', '100.64.10.5', '224.0.0.1', '240.0.0.1', '::ffff:127.0.0.1', '::ffff:7f00:0001', 'fc00::1', 'fe80::1'] as $ip) {
            $this->assertTrue($allowlist->isPrivateOrReservedIp($ip), 'Expected private/reserved IP: ' . $ip);
        }
        $this->assertFalse($allowlist->isPrivateOrReservedIp('1.1.1.1'));
    }

    public function testPathGuardResolvesValidFilesAndBlocksTraversalAndSymlinks(): void
    {
        $resolved = PathGuard::resolveWithin($this->tempBaseDir, 'sub/ok.txt');
        $this->assertSame(realpath($this->tempBaseDir . '/sub/ok.txt'), $resolved);

        symlink($this->tempSiblingDir . '/secret.txt', $this->tempBaseDir . '/escape.txt');
        foreach (['../.env', 'sub/../../etc/passwd', "sub/ok.txt\0.php", '/etc/passwd', 'escape.txt', ''] as $candidate) {
            $this->assertPathBlocked($candidate);
        }
    }

    public function testSessionCookiePolicyCsrfAndFetchMetadataValidation(): void
    {
        $config = Config::fromDirectory(dirname(__DIR__, 2) . '/config');
        $sessions = new SessionManager($config, Clock::fixed(1766323200, 'UTC'), true);

        $httpsPolicy = $sessions->cookiePolicy(true);
        $this->assertSame('__Host-dsrpt_ops_sid', $httpsPolicy['name']);
        $this->assertTrue($httpsPolicy['secure']);
        $this->assertSame('Strict', $httpsPolicy['samesite']);
        $this->assertFalse($sessions->cookiePolicy(false)['secure']);

        $demoKey = $sessions->demoSessionKey();
        $this->assertSame($demoKey, $sessions->demoSessionKey());
        $this->assertTrue(preg_match('/^sess_[a-f0-9]{32}$/', $demoKey) === 1);

        $csrf = new CsrfTokenManager($sessions);
        $token = $csrf->token();
        $this->assertTrue($csrf->verify($token));
        $this->assertFalse($csrf->verify(str_repeat('0', 64)));
        $this->assertFalse($csrf->verify(null));

        $this->assertTrue($csrf->verifyFetchMetadata('same-origin', 'https://demo.dsrpt.eu:443', 'https://demo.dsrpt.eu'));
        $this->assertTrue($csrf->verifyFetchMetadata(null, null, 'https://demo.dsrpt.eu'));
        $this->assertFalse($csrf->verifyFetchMetadata('cross-site', 'https://demo.dsrpt.eu', 'https://demo.dsrpt.eu'));
        $this->assertFalse($csrf->verifyFetchMetadata('same-origin', 'https://evil.example', 'https://demo.dsrpt.eu'));
        $this->assertFalse($csrf->verifyFetchMetadata('same-origin', 'https://user@demo.dsrpt.eu', 'https://demo.dsrpt.eu'));
        $this->assertFalse($csrf->verifyFetchMetadata('same-origin', 'https://demo.dsrpt.eu/path', 'https://demo.dsrpt.eu'));
    }

    public function testRetentionPrunerCascadesInactiveSessionsAndExpiredRecords(): void
    {
        $conn = new SqliteConnection(':memory:');
        $root = dirname(__DIR__, 2);
        $config = Config::fromDirectory($root . '/config');
        $oldClock = Clock::fixed(1766323200 - 3600, 'UTC');
        $nowClock = Clock::fixed(1766323200, 'UTC');

        (new MigrationRunner($conn, $oldClock, $root . '/database/migrations'))->migrate();
        (new DsrptBaselineSeeder($conn, $config, $oldClock))->seed('stale-session-01');
        (new DsrptBaselineSeeder($conn, $config, $nowClock))->seed('active-session-1');

        $conn->pdo()->exec("INSERT INTO rate_limits (bucket_key, hit_count, window_reset_at) VALUES ('old_bucket', 5, 1766323000)");
        $conn->pdo()->exec("INSERT INTO rate_limits (bucket_key, hit_count, window_reset_at) VALUES ('live_bucket', 1, 1766323500)");

        $pruned = (new RetentionPruner($conn, $config, $nowClock))->prune();
        $this->assertSame(1, $pruned['demo_sessions']);
        $this->assertSame(1, $pruned['rate_limits']);

        $staleStmt = $conn->pdo()->query("SELECT COUNT(*) FROM services WHERE session_key = 'stale-session-01'");
        $activeStmt = $conn->pdo()->query("SELECT COUNT(*) FROM services WHERE session_key = 'active-session-1'");
        $this->assertTrue($staleStmt !== false && $staleStmt->fetchColumn() === 0);
        $this->assertTrue($activeStmt !== false && $activeStmt->fetchColumn() === 8);
    }

    /** @return list<string> */
    private function blockedUrls(): array
    {
        return [
            'http://eu.api.openai.com/v1/responses',
            'file:///etc/passwd',
            'https://127.0.0.1/v1',
            'https://169.254.169.254/latest/meta-data/',
            'https://[::1]/v1',
            'https://eu.api.openai.com.evil.test/v1',
            'https://user@eu.api.openai.com/v1',
            'https://eu.api.openai.com:8443/v1',
            "https://eu.api.openai.com/v1\r\nX-Bad: 1",
        ];
    }

    private function assertUrlBlocked(UrlAllowlist $allowlist, string $url): void
    {
        $rejected = false;
        try {
            $allowlist->assertAllowed($url);
        } catch (DomainRuleException) {
            $rejected = true;
        }
        $this->assertTrue($rejected, 'Expected SSRF allowlist to reject: ' . $url);
    }

    private function assertPathBlocked(string $candidate): void
    {
        $rejected = false;
        try {
            PathGuard::resolveWithin($this->tempBaseDir, $candidate);
        } catch (DomainRuleException) {
            $rejected = true;
        }
        $this->assertTrue($rejected, 'Expected PathGuard to block: ' . $candidate);
    }
}
