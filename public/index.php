<?php

declare(strict_types=1);

use App\Http\Application;
use App\Http\Request;
use App\Http\Responses\Response;
use App\Http\StaticAssetResponder;

require_once dirname(__DIR__) . '/bootstrap/autoload.php';

try {
    /** @var callable(): Application $bootApp */
    $bootApp = require dirname(__DIR__) . '/bootstrap/app.php';
    $app = $bootApp();
    $config = $app->config();

    $request = Request::fromGlobals(
        $config->bool('security.session.trust_proxy_https', false),
        $config->int('security.request.max_json_bytes', 16384),
    );

    if (PHP_SAPI === 'cli-server') {
        $assets = new StaticAssetResponder($config->string('app.paths.public_path') . '/assets');
        $assetResponse = $assets->tryRespond($request);
        if ($assetResponse !== null) {
            $assetResponse->emit();
            return;
        }
    }

    $app->handle($request)->emit();
} catch (Throwable) {
    Response::text('Service temporarily unavailable.', 500)
        ->withHeaders([
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'no-store, max-age=0',
        ])
        ->emit();
}
