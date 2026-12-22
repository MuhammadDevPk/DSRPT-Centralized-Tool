<?php

declare(strict_types=1);

use App\Http\Application;
use App\Http\Middleware\CsrfProtectionMiddleware;
use App\Http\Middleware\ErrorHandlerMiddleware;
use App\Http\Middleware\RateLimiterMiddleware;
use App\Http\Middleware\RequestIdMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Pipeline;
use App\Http\Request;
use App\Http\Responses\Response;
use App\Http\Responses\ViewRenderer;
use App\Http\Router;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteConnection;
use App\Repositories\Sqlite\SqliteRateLimitRepository;
use App\Security\CsrfTokenManager;
use App\Security\PiiRedactor;
use App\Security\SessionManager;
use App\Support\Clock;
use App\Support\Config;
use App\Support\StructuredLogger;

return static function (?Config $configOverride = null, ?SqliteConnection $connectionOverride = null, ?Clock $clockOverride = null): Application {
    $rootPath = dirname(__DIR__);
    $config = $configOverride ?? Config::fromDirectory($rootPath . '/config');
    $clock = $clockOverride ?? new Clock(null, $config->string('app.timezone', 'Europe/Berlin'));
    $connection = $connectionOverride ?? new SqliteConnection($config->string('app.paths.db_path'));

    (new MigrationRunner($connection, $clock, $config->string('app.paths.migrations_path')))->migrate();

    $redactor = new PiiRedactor();
    $logger = new StructuredLogger($config->string('app.paths.log_path'), $redactor, $clock);
    $views = new ViewRenderer($config->string('app.paths.views_path'));
    $sessions = new SessionManager($config, $clock);
    $csrf = new CsrfTokenManager($sessions);
    $rateLimits = new SqliteRateLimitRepository($connection);

    $pipeline = new Pipeline([
        new RequestIdMiddleware(),
        new SecurityHeadersMiddleware($config),
        new ErrorHandlerMiddleware($logger, $views),
        new RateLimiterMiddleware($rateLimits, $config, $clock),
        new CsrfProtectionMiddleware($sessions, $csrf),
    ]);

    $router = new Router();
    $router->get('/health', static fn (Request $request): Response => Response::json([
        'status' => 'ok',
        'storage' => 'sqlite_wal',
        'privacy_mode' => 'tier_0_1_only',
        'timestamp_utc' => $clock->nowUtcIso(),
    ]));

    return new Application($pipeline, $router, $config);
};
