<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Clock;
use App\Support\Config;
use App\Support\Env;
use App\Support\Escaper;
use App\Support\Json;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

final class FoundationSupportTest extends TestCase
{
    protected function setUp(): void
    {
        Env::reset();
    }

    protected function tearDown(): void
    {
        Env::reset();
    }

    public function testConfigLoadsEightDsrptServicesAndFourVerifiedJournals(): void
    {
        $config = Config::fromDirectory(dirname(__DIR__, 2) . '/config');

        $catalog = $config->array('services.catalog');
        $journals = $config->array('services.journals');

        $this->assertCount(8, $catalog);
        $this->assertSame([
            'Journal of Circular Economy',
            'Journal of Sustainability',
            'Public Policy Journal',
            'Business Administration Journal',
        ], $journals);
        $this->assertSame('eu.api.openai.com', $config->string('ai_gateway.endpoint_host'));
        $this->assertTrue($config->bool('ai_gateway.store_disabled'));
        $this->assertTrue($config->bool('ai_gateway.zdr_enforced'));
        $this->assertFalse($config->bool('app.debug'));
    }

    public function testConfigRejectsMissingDirectory(): void
    {
        $this->expectException(RuntimeException::class);
        Config::fromDirectory(dirname(__DIR__, 2) . '/nonexistent-config-dir');
    }

    public function testAppConfigPreservesMemorySqliteAndFallsBackOnBlankOrInvalidValues(): void
    {
        Env::set('DB_PATH', ':memory:');
        Env::set('APP_TIMEZONE', 'Mars/Olympus');
        $config = Config::fromDirectory(dirname(__DIR__, 2) . '/config');

        $this->assertSame(':memory:', $config->string('app.paths.db_path'));
        $this->assertSame('Europe/Berlin', $config->string('app.timezone'));

        Env::set('DB_PATH', '   ');
        $fallbackConfig = Config::fromDirectory(dirname(__DIR__, 2) . '/config');
        $this->assertStringContainsString('storage/data/dsrpt_ops.sqlite', $fallbackConfig->string('app.paths.db_path'));
    }

    public function testEscaperNeutralizesHtmlAndUnsafeUrlSchemes(): void
    {
        $xss = '<script>alert("xss")</script>';
        $escaped = Escaper::html($xss);

        $this->assertStringNotContainsString('<script>', $escaped);
        $this->assertSame($escaped, e($xss));
        $this->assertSame('#', Escaper::url('javascript:alert(1)'));
        $this->assertSame('#', Escaper::url('//evil.example/path'));
        $this->assertSame('#', Escaper::url('/\\evil.example/path'));
        $this->assertSame('#', Escaper::url("/\t/evil.example"));
        $this->assertSame('#', Escaper::url("/\n/evil.example"));
        $this->assertSame('#', Escaper::url('http:evil.example'));
        $this->assertSame('#', Escaper::url('https://\\evil.example'));
        $this->assertSame('#', Escaper::url('https://dsrpt-publishing.com@evil.example'));
        $this->assertSame('#', Escaper::url("https://example.com\r\nX-Injected: 1"));
        $this->assertSame('/assets/css/app.css', Escaper::url('/assets/css/app.css'));
        $this->assertSame('https://dsrpt-publishing.com/a?x=1&amp;y=2', Escaper::url('https://dsrpt-publishing.com/a?x=1&y=2'));
    }

    public function testJsonEncodesWithHexFlagsAndDecodesValidObjects(): void
    {
        $encoded = Json::encode(['msg' => '</script>&"\'']);

        $this->assertStringNotContainsString('</script>', $encoded);
        $this->assertSame([], Json::decodeObject('{}'));
        $this->assertSame(['ok' => true], Json::decodeObject('{"ok":true}'));
        $this->assertSame([0 => 'a'], Json::decodeObject('{"0":"a"}'));
    }

    public function testJsonRejectsEmptyArrayAsObject(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Json::decodeObject('  []  ');
    }

    public function testJsonRejectsListArrayAsObject(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Json::decodeObject('[1,2,3]');
    }

    public function testJsonRejectsNonPositiveDepth(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Json::decodeObject('{}', 0);
    }

    public function testClockFixedIsDeterministicAndDstSafe(): void
    {
        $utcClock = Clock::fixed(1766323200, 'UTC');
        $this->assertSame(1766323200, $utcClock->nowTimestamp());
        $this->assertSame('2025-12-21T13:20:00+00:00', $utcClock->nowIso());
        $this->assertSame('2025-12-21T12:50:00+00:00', $utcClock->minusSecondsIso(1800));
        $this->assertSame('2025-11-21T13:20:00+00:00', $utcClock->minusDaysIso(30));

        // Europe/Berlin DST spring-forward boundary: 2025-03-30 03:00+02:00 minus 30m must be 01:30+01:00
        $berlinDstClock = Clock::fixed(1743296400, 'Europe/Berlin');
        $this->assertSame('2025-03-30T03:00:00+02:00', $berlinDstClock->nowIso());
        $this->assertSame('2025-03-30T01:30:00+01:00', $berlinDstClock->minusSecondsIso(1800));
    }

    public function testEnvParsesTypedValuesAndRejectsIntOverflow(): void
    {
        Env::set('DSRPT_TEST_BOOL', 'true');
        Env::set('DSRPT_TEST_INT', '30');
        Env::set('DSRPT_TEST_OVERFLOW', '999999999999999999999999999');
        Env::set('DSRPT_TEST_SECRET', 'secret-value');

        $this->assertTrue(Env::bool('DSRPT_TEST_BOOL', false));
        $this->assertSame(30, Env::int('DSRPT_TEST_INT', 0));
        $this->assertSame(42, Env::int('DSRPT_TEST_OVERFLOW', 42));
        $this->assertSame('secret-value', Env::secret('DSRPT_TEST_SECRET'));
    }

    public function testEnvLoadsDotenvWithBomExportQuotesAndInlineComments(): void
    {
        $tmpEnv = tempnam(sys_get_temp_dir(), 'dsrpt_env_');
        if (!is_string($tmpEnv)) {
            $this->fail('Unable to create temporary .env fixture.');
        }

        try {
            $dotenv = "\xEF\xBB\xBFDSRPT_BOM=ok\n"
                . "export DSRPT_EXPORT=yes\n"
                . "DSRPT_INLINE_BOOL=false # prod comment\n"
                . "DSRPT_QUOTED=\"DSRPT #1 \\\"Ops\\\"\" # trailing\n"
                . "DSRPT_SINGLE='raw \\\"val\\\"' # trailing\n"
                . "DSRPT_HASH=abc#123\n";
            file_put_contents($tmpEnv, $dotenv);

            Env::loadIfPresent($tmpEnv . '.missing');
            Env::loadIfPresent($tmpEnv);

            $this->assertSame('ok', Env::string('DSRPT_BOM'));
            $this->assertTrue(Env::bool('DSRPT_EXPORT', false));
            $this->assertFalse(Env::bool('DSRPT_INLINE_BOOL', true));
            $this->assertSame('DSRPT #1 "Ops"', Env::string('DSRPT_QUOTED'));
            $this->assertSame('raw \\"val\\"', Env::string('DSRPT_SINGLE'));
            $this->assertSame('abc#123', Env::string('DSRPT_HASH'));
        } finally {
            unlink($tmpEnv);
        }
    }
}
