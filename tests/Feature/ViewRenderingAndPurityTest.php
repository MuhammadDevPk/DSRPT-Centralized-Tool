<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Application;
use App\Http\Request;
use App\Http\StaticAssetResponder;
use App\Repositories\Sqlite\SqliteConnection;
use App\Support\Clock;
use App\Support\Config;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

final class ViewRenderingAndPurityTest extends TestCase
{
    private string $tempDbPath = '';

    private string $tempLogPath = '';

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(8));
        $this->tempDbPath = sys_get_temp_dir() . '/dsrpt_p9_ui_' . $suffix . '.sqlite';
        $this->tempLogPath = sys_get_temp_dir() . '/dsrpt_p9_ui_' . $suffix . '.log';
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempDbPath, $this->tempDbPath . '-wal', $this->tempDbPath . '-shm', $this->tempLogPath] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testDashboardRendersEditorialBlueprintWithMatchingCspNonceAndJournals(): void
    {
        $app = $this->bootApp();
        $response = $app->handle(new Request('GET', '/', ['accept' => 'text/html'], '', '127.0.0.1', false, 'localhost'));

        $this->assertSame(200, $response->status);
        $csp = $response->header('Content-Security-Policy') ?? '';
        $this->assertTrue(preg_match("/'nonce-([A-Za-z0-9+\/=]+)'/", $csp, $cspMatch) === 1);
        $nonce = $cspMatch[1];

        $html = $response->body;
        $this->assertStringContainsString('<link rel="stylesheet" href="/assets/css/app.css">', $html);
        $this->assertStringContainsString('<script src="/assets/js/app.js" nonce="' . $nonce . '" defer></script>', $html);
        $this->assertStringContainsString('Not "Tool #9"', $html);
        $this->assertStringContainsString('Journal of Circular Economy', $html);
        $this->assertStringContainsString('Journal of Sustainability', $html);
        $this->assertStringContainsString('Public Policy Journal', $html);
        $this->assertStringContainsString('Business Administration Journal', $html);
        $this->assertStringContainsString('eu.api.openai.com', $html);
        $this->assertStringContainsString('de.sentry.io', $html);
        $this->assertStringContainsString('BlnBDI', $html);
        $this->assertStringContainsString('304 / 304 (42s)', $html);
        $this->assertStringContainsString('Days 1-3', $html);
        $this->assertStringContainsString('Maintainer (Malik)', $html);
        $this->assertStringContainsString('8/8 DSRPT services healthy across EU monitors', $html);
        $this->assertStringContainsString('id="panel-overview" role="tabpanel" aria-labelledby="tab-overview" tabindex="0"', $html);
        $this->assertStringContainsString('id="panel-alerts" role="tabpanel" aria-labelledby="tab-alerts" hidden="until-found"', $html);

        preg_match_all('/\bid="([^"]+)"/', $html, $idMatches);
        $ids = $idMatches[1];
        $this->assertSame(count($ids), count(array_unique($ids)), 'Duplicate HTML element IDs found in rendered dashboard.');
    }

    public function testErrorPageAndStaticExternalAssetsServeWithStrictHeaders(): void
    {
        $app = $this->bootApp();
        $errResp = $app->handle(new Request('GET', '/missing-route', ['accept' => 'text/html'], '', '127.0.0.1', false, 'localhost'));
        $this->assertSame(404, $errResp->status);
        $this->assertStringContainsString('Return to Control Room', $errResp->body);
        $this->assertStringContainsString('Request ID:', $errResp->body);

        $responder = new StaticAssetResponder(dirname(__DIR__, 2) . '/public/assets');
        $css = $responder->tryRespond(new Request('GET', '/assets/css/app.css', [], '', '127.0.0.1', false, 'localhost'));
        $js = $responder->tryRespond(new Request('GET', '/assets/js/app.js', [], '', '127.0.0.1', false, 'localhost'));
        if ($css === null || $js === null) {
            $this->fail('Expected StaticAssetResponder to serve app.css and app.js.');
        }

        $this->assertSame(200, $css->status);
        $this->assertSame('text/css; charset=utf-8', $css->header('Content-Type'));
        $this->assertSame('nosniff', $css->header('X-Content-Type-Options'));
        $this->assertSame(200, $js->status);
        $this->assertSame('application/javascript; charset=utf-8', $js->header('Content-Type'));
    }

    public function testAllViewTemplatesAndJsEnforceZeroRawEchoZeroInlineAndZeroInnerHtml(): void
    {
        $root = dirname(__DIR__, 2);
        $viewFiles = $this->collectFiles($root . '/resources/views', '.php');
        $this->assertTrue(count($viewFiles) >= 9);

        foreach ($viewFiles as $file) {
            $content = file_get_contents($file);
            if (!is_string($content)) {
                $this->fail('Unable to read view file: ' . $file);
            }
            $this->assertTrue(preg_match('/<\?=\s*+(?!e\()/', $content) === 0, 'Raw unescaped echo in ' . $file);
            $this->assertTrue(preg_match('/<script(?![^>]*\bsrc=)/i', $content) === 0, 'Inline script in ' . $file);
            $this->assertTrue(preg_match('/<style\b|\sstyle\s*=/i', $content) === 0, 'Inline style in ' . $file);
            $this->assertTrue(preg_match('/\son[a-z]+\s*=/i', $content) === 0, 'Inline event handler in ' . $file);
            $this->assertTrue(preg_match('/fonts\.googleapis|cdn\.jsdelivr|unpkg\.com|cdnjs\./i', $content) === 0, 'External CDN in ' . $file);
            $this->assertTrue(preg_match('/\b(extract|PDO|SqliteConnection)\b|\$_(GET|POST|SERVER|SESSION|COOKIE)/', $content) === 0, 'Forbidden construct in ' . $file);
        }

        $js = file_get_contents($root . '/public/assets/js/app.js');
        if (!is_string($js)) {
            $this->fail('Unable to read public/assets/js/app.js');
        }
        $this->assertTrue(preg_match('/\b(innerHTML|outerHTML|insertAdjacentHTML|document\.write|eval\s*\()/i', $js) === 0);
    }

    private function bootApp(): Application
    {
        $root = dirname(__DIR__, 2);
        $base = Config::fromDirectory($root . '/config');
        /** @var array<string, mixed> $appCfg */
        $appCfg = $base->array('app');
        $paths = is_array($appCfg['paths'] ?? null) ? $appCfg['paths'] : [];
        $paths['db_path'] = $this->tempDbPath;
        $paths['log_path'] = $this->tempLogPath;
        $appCfg['paths'] = $paths;
        /** @var array<string, mixed> $secCfg */
        $secCfg = $base->array('security');
        /** @var array<string, mixed> $svcCfg */
        $svcCfg = $base->array('services');
        /** @var array<string, mixed> $gwCfg */
        $gwCfg = $base->array('ai_gateway');

        $config = new Config(['app' => $appCfg, 'security' => $secCfg, 'services' => $svcCfg, 'ai_gateway' => $gwCfg]);
        $factory = require $root . '/bootstrap/app.php';
        if (!is_callable($factory)) {
            $this->fail('bootstrap/app.php must return callable.');
        }

        $app = $factory($config, new SqliteConnection($this->tempDbPath), Clock::fixed(1766323200, 'UTC'));
        if (!$app instanceof Application) {
            $this->fail('bootstrap/app.php must return Application.');
        }

        return $app;
    }

    /**
     * @return list<string>
     */
    private function collectFiles(string $dir, string $suffix): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
        foreach ($iterator as $item) {
            if ($item instanceof SplFileInfo && $item->isFile() && str_ends_with($item->getPathname(), $suffix)) {
                $files[] = $item->getPathname();
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }
}
