<?php

declare(strict_types=1);

use App\Exceptions\StorageException;
use App\Http\Application;
use App\Http\Controllers\AiGatewayController;
use App\Http\Controllers\ApiControllers;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardStateController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HeartbeatSimulationController;
use App\Http\Controllers\ResetSimulationController;
use App\Http\Controllers\SentrySimulationController;
use App\Http\Middleware\CsrfProtectionMiddleware;
use App\Http\Middleware\ErrorHandlerMiddleware;
use App\Http\Middleware\RateLimiterMiddleware;
use App\Http\Middleware\RequestIdMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Pipeline;
use App\Http\Requests\RequestValidator;
use App\Http\Responses\ViewRenderer;
use App\Http\Router;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteAiGatewayRepository;
use App\Repositories\Sqlite\SqliteAlertRepository;
use App\Repositories\Sqlite\SqliteConnection;
use App\Repositories\Sqlite\SqliteIncidentRepository;
use App\Repositories\Sqlite\SqliteRateLimitRepository;
use App\Repositories\Sqlite\SqliteSentryEventRepository;
use App\Repositories\Sqlite\SqliteServiceRepository;
use App\Security\CanaryAuditScanner;
use App\Security\CsrfTokenManager;
use App\Security\PiiRedactor;
use App\Security\RetentionPruner;
use App\Security\SecurityRuntime;
use App\Security\SessionManager;
use App\Security\UrlAllowlist;
use App\Services\AiGatewayService;
use App\Services\AlertRoutingService;
use App\Services\ControlRoomRepositories;
use App\Services\DashboardService;
use App\Services\DemoWorkspaceGuard;
use App\Services\HealthCheckService;
use App\Services\HeartbeatSimulationService;
use App\Services\SentrySimulationService;
use App\Services\SimulationResetService;
use App\Support\Clock;
use App\Support\Config;
use App\Support\StructuredLogger;
use Database\Seeders\DsrptBaselineSeeder;

$buildRepositories = static fn (SqliteConnection $connection): ControlRoomRepositories => new ControlRoomRepositories(
    new SqliteServiceRepository($connection),
    new SqliteIncidentRepository($connection),
    new SqliteAlertRepository($connection),
    new SqliteSentryEventRepository($connection),
    new SqliteAiGatewayRepository($connection),
);

$buildAllowlist = static function (Config $config): UrlAllowlist {
    $hosts = array_values(array_filter($config->array('security.ssrf.allowed_hosts'), 'is_string'));
    $connectTimeout = $config->int('security.ssrf.connect_timeout_seconds', 3);
    $requestTimeout = $config->int('security.ssrf.request_timeout_seconds', 10);

    return new UrlAllowlist(
        $hosts !== [] ? $hosts : ['eu.api.openai.com', 'de.sentry.io'],
        $connectTimeout,
        $requestTimeout,
    );
};

$rootPath = dirname(__DIR__);

$registerRoutes = static function (
    Router $router,
    DashboardController $dashboard,
    HealthController $health,
    ApiControllers $api,
) use ($rootPath): void {
    $webRoutes = require $rootPath . '/routes/web.php';
    $apiRoutes = require $rootPath . '/routes/api.php';
    if (!is_callable($webRoutes) || !is_callable($apiRoutes)) {
        throw new StorageException('Route registration files must return callables.');
    }

    $webRoutes($router, $dashboard, $health);
    $apiRoutes($router, $api);
};

return static function (
    ?Config $configOverride = null,
    ?SqliteConnection $connectionOverride = null,
    ?Clock $clockOverride = null,
    ?SessionManager $sessionOverride = null,
) use ($rootPath, $buildRepositories, $buildAllowlist, $registerRoutes): Application {
    $config = $configOverride ?? Config::fromDirectory($rootPath . '/config');
    $clock = $clockOverride ?? new Clock(null, $config->string('app.timezone', 'Europe/Berlin'));
    $connection = $connectionOverride ?? new SqliteConnection($config->string('app.paths.db_path'));

    (new MigrationRunner($connection, $clock, $config->string('app.paths.migrations_path')))->migrate();

    $redactor = new PiiRedactor();
    $logPath = $config->string('app.paths.log_path');
    $logger = new StructuredLogger($logPath, $redactor, $clock);
    $views = new ViewRenderer($config->string('app.paths.views_path'));
    $sessions = $sessionOverride ?? new SessionManager($config, $clock);
    $csrf = new CsrfTokenManager($sessions);
    $validator = new RequestValidator($config);

    $repos = $buildRepositories($connection);
    $seeder = new DsrptBaselineSeeder($connection, $config, $clock);
    $pruner = new RetentionPruner($connection, $config, $clock);
    $workspace = new DemoWorkspaceGuard($seeder, $pruner);
    $auditScanner = new CanaryAuditScanner($connection, $clock, $logPath);
    $security = new SecurityRuntime($redactor, $buildAllowlist($config), $auditScanner, $config, $clock);

    $alertRouter = new AlertRoutingService($repos->alerts, $config, $clock, $logger);
    $dashboardService = new DashboardService($repos, $workspace, $auditScanner, $config, $clock);
    $heartbeatService = new HeartbeatSimulationService($connection, $repos, $alertRouter, $workspace, $clock);
    $sentryService = new SentrySimulationService($connection, $repos, $alertRouter, $workspace, $security);
    $aiGatewayService = new AiGatewayService($connection, $repos, $alertRouter, $workspace, $security);
    $resetService = new SimulationResetService($seeder, $pruner, $dashboardService);

    $pipeline = new Pipeline([
        new RequestIdMiddleware(),
        new SecurityHeadersMiddleware($config),
        new ErrorHandlerMiddleware($logger, $views),
        new RateLimiterMiddleware(new SqliteRateLimitRepository($connection), $config, $clock),
        new CsrfProtectionMiddleware($sessions, $csrf),
    ]);

    $router = new Router();
    $registerRoutes(
        $router,
        new DashboardController($dashboardService, $views, $sessions, $csrf),
        new HealthController(new HealthCheckService($connection, $clock)),
        new ApiControllers(
            new DashboardStateController($dashboardService, $sessions),
            new HeartbeatSimulationController($heartbeatService, $dashboardService, $validator, $sessions),
            new SentrySimulationController($sentryService, $dashboardService, $validator, $sessions),
            new AiGatewayController($aiGatewayService, $dashboardService, $validator, $sessions, $config),
            new ResetSimulationController($resetService, $validator, $sessions, $config),
        ),
    );

    return new Application($pipeline, $router, $config);
};
