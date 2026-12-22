<?php

declare(strict_types=1);

namespace Tests\Security;

use App\DTOs\SentrySimulationResult;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteConnection;
use App\Security\CanaryAuditScanner;
use App\Security\CsrfTokenManager;
use App\Security\PiiRedactor;
use App\Support\Clock;
use App\Support\Config;
use App\Support\Env;
use App\Support\StructuredLogger;
use Database\Seeders\DsrptBaselineSeeder;
use ReflectionMethod;
use SensitiveParameter;
use stdClass;
use Tests\TestCase;

final class PiiRedactorTest extends TestCase
{
    private string $tempLogPath = '';

    protected function setUp(): void
    {
        $this->tempLogPath = sys_get_temp_dir() . '/dsrpt_p3_log_' . bin2hex(random_bytes(8)) . '.log';
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempLogPath)) {
            unlink($this->tempLogPath);
        }
    }

    public function testLayer1RedactsDeniedKeysAndPreservesOperationalMetadata(): void
    {
        $redactor = new PiiRedactor();
        $result = $redactor->redactContext([
            'service_slug' => 'ojs-backend',
            'http_status' => 502,
            'timestamp_utc' => '2026-12-21T10:00:00Z',
            'request_id' => 'req-eu-0001',
            'author_email' => 'canary.author@example.invalid',
            'Reviewer_Name' => 'Dr. Klara Beispiel',
            'nested' => [
                'manuscript_excerpt' => 'Confidential study text',
                'iban' => 'DE89 3704 0044 0532 0130 00',
                'arbitrary_obj' => new stdClass(),
            ],
        ]);

        $ctx = $result['context'];
        $this->assertSame('ojs-backend', $ctx['service_slug']);
        $this->assertSame(502, $ctx['http_status']);
        $this->assertSame('2026-12-21T10:00:00Z', $ctx['timestamp_utc']);
        $this->assertSame('req-eu-0001', $ctx['request_id']);
        $this->assertSame('[REDACTED:KEY]', $ctx['author_email']);
        $this->assertSame('[REDACTED:KEY]', $ctx['Reviewer_Name']);
        $nested = $ctx['nested'];
        $this->assertTrue(is_array($nested) && $nested['manuscript_excerpt'] === '[REDACTED:KEY]');
        $this->assertTrue(is_array($nested) && $nested['iban'] === '[REDACTED:KEY]');
        $this->assertTrue(is_array($nested) && $nested['arbitrary_obj'] === '[REDACTED:OBJECT]');

        $hyphenCtx = $redactor->redactContext([
            'X-Api-Key' => 'sk-short',
            'X-Forwarded-For' => 'host.internal',
            'Client-IP' => 'unknown',
        ])['context'];
        $this->assertSame('[REDACTED:KEY]', $hyphenCtx['X-Api-Key']);
        $this->assertSame('[REDACTED:KEY]', $hyphenCtx['X-Forwarded-For']);
        $this->assertSame('[REDACTED:KEY]', $hyphenCtx['Client-IP']);
    }

    public function testLayer2ScrubsSecretsJwtEmailOrcidIbanIpPhoneAndPersons(): void
    {
        $redactor = new PiiRedactor();
        $raw = 'Key sk-proj-canary99887766554433221100 JWT eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiJjYW5hcnkifQ.signature12345 '
            . 'Email canary.author@example.invalid ORCID 0000-0002-1825-0097 IBAN DE89 3704 0044 0532 0130 00 '
            . 'IP 203.0.113.77 Phone +49 30 901820 Reviewer #2: Dr. Klara Beispiel at 2026-12-21T10:00:00Z';

        $scrubbed = $redactor->redactString($raw, false);
        $out = $scrubbed['value'];

        $this->assertStringContainsString('[REDACTED:SECRET]', $out);
        $this->assertStringContainsString('[REDACTED:JWT]', $out);
        $this->assertStringContainsString('[REDACTED:EMAIL]', $out);
        $this->assertStringContainsString('[REDACTED:ORCID]', $out);
        $this->assertStringContainsString('[REDACTED:IBAN]', $out);
        $this->assertStringContainsString('[REDACTED:IP]', $out);
        $this->assertStringContainsString('[REDACTED:PHONE]', $out);
        $this->assertStringContainsString('[REDACTED:PERSON]', $out);
        $this->assertStringContainsString('2026-12-21T10:00:00Z', $out);
        $this->assertStringNotContainsString('sk-proj-', $out);
        $this->assertStringNotContainsString('Klara Beispiel', $out);
        $this->assertStringNotContainsString('DE89', $out);

        $edgeRaw = 'de89 3704 0044 0532 0130 00 | 2001:db8::8a2e:370:7334 | ::ffff:192.0.2.128 | ::1 | Dr. Müller';
        $edgeOut = $redactor->redactString($edgeRaw, false)['value'];
        $this->assertSame('[REDACTED:IBAN] | [REDACTED:IP] | [REDACTED:IP] | [REDACTED:IP] | [REDACTED:PERSON]', $edgeOut);

        $safePhp = 'PDO::exec in App\\Services\\OjsSyncService::run() at 2026-12-21T10:00:00Z (Author queue req-eu-base-0001)';
        $this->assertSame($safePhp, $redactor->redactString($safePhp, false)['value']);
    }

    public function testLayer3Enforces256ByteManuscriptCapAndCrlfNeutralization(): void
    {
        $redactor = new PiiRedactor();
        $blob = "Line1\r\nFAKE_LOG\x00 " . str_repeat('Unpublished manuscript data üöäß ', 14);
        $result = $redactor->redactString($blob, true);

        $this->assertTrue(strlen($result['value']) <= PiiRedactor::MAX_LOG_FIELD_BYTES);
        $this->assertStringContainsString('[REDACTED:BLOB_CAP_256B]', $result['value']);
        $this->assertStringNotContainsString("\r", $result['value']);
        $this->assertStringNotContainsString("\n", $result['value']);
        $this->assertStringNotContainsString("\0", $result['value']);
        $this->assertTrue(mb_check_encoding($result['value'], 'UTF-8'));
    }

    public function testStructuredLoggerAndCanaryScannerGuaranteeZeroDiskLeaks(): void
    {
        $clock = Clock::fixed(1766323200, 'UTC');
        $redactor = new PiiRedactor();
        $logger = new StructuredLogger($this->tempLogPath, $redactor, $clock);

        $logger->warning(
            'sentry.probe',
            "Crash for canary.author@example.invalid IBAN DE89 3704 0044 0532 0130 00\r\nInjected",
            ['manuscript' => 'UNPUBLISHED_MANUSCRIPT_CANARY_DSRPT', 'service' => 'ojs-backend'],
        );

        $conn = new SqliteConnection(':memory:');
        $root = dirname(__DIR__, 2);
        (new MigrationRunner($conn, $clock, $root . '/database/migrations'))->migrate();
        (new DsrptBaselineSeeder($conn, Config::fromDirectory($root . '/config'), $clock))->seed('session-audit-01');

        $scanner = new CanaryAuditScanner($conn, $clock, $this->tempLogPath);
        $cleanReport = $scanner->scan();
        $this->assertTrue($cleanReport->clean);
        $this->assertSame(0, $cleanReport->canaryMatches);
        $this->assertSame(5, $cleanReport->tablesScanned);
        $this->assertTrue($cleanReport->logBytesScanned > 0);

        // Verify scanner actually detects a raw canary if ever leaked to disk
        file_put_contents($this->tempLogPath, "RAW LEAK canary.author@example.invalid\n", FILE_APPEND);
        $dirtyReport = $scanner->scan();
        $this->assertFalse($dirtyReport->clean);
        $this->assertSame(1, $dirtyReport->canaryMatches);
    }

    public function testSensitiveParameterAttributesPresentOnSecretAndPiiMethods(): void
    {
        /** @var list<array{0: class-string, 1: string, 2: int}> $targets */
        $targets = [
            [PiiRedactor::class, 'redactString', 0],
            [PiiRedactor::class, 'redactContext', 0],
            [CsrfTokenManager::class, 'verify', 0],
            [StructuredLogger::class, 'log', 2],
            [StructuredLogger::class, 'log', 3],
            [Env::class, 'set', 1],
            [Env::class, 'secret', 1],
            [SentrySimulationResult::class, '__construct', 0],
        ];

        foreach ($targets as [$class, $method, $paramIndex]) {
            $reflection = new ReflectionMethod($class, $method);
            $params = $reflection->getParameters();
            $attrs = $params[$paramIndex]->getAttributes(SensitiveParameter::class);
            $this->assertCount(1, $attrs, sprintf('Missing #[SensitiveParameter] on %s::%s(#%d)', $class, $method, $paramIndex));
        }
    }
}
