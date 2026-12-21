<?php

declare(strict_types=1);

use App\Support\Env;

$rootPath = dirname(__DIR__);

$nonEmpty = static function (string $value, string $default): string {
    $trimmed = trim($value);

    return $trimmed !== '' ? $trimmed : $default;
};

$resolvePath = static function (string $path, string $fallback) use ($rootPath): string {
    $trimmed = trim($path);
    if ($trimmed === '') {
        $trimmed = $fallback;
    }

    if ($trimmed === ':memory:' || str_starts_with($trimmed, DIRECTORY_SEPARATOR)) {
        return $trimmed;
    }

    return $rootPath . DIRECTORY_SEPARATOR . ltrim($trimmed, DIRECTORY_SEPARATOR);
};

$timezone = $nonEmpty(Env::string('APP_TIMEZONE', 'Europe/Berlin'), 'Europe/Berlin');
if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
    $timezone = 'Europe/Berlin';
}

$dbRelative = Env::string('DB_PATH', 'storage/data/dsrpt_ops.sqlite');
$logRelative = Env::string('LOG_PATH', 'storage/logs/app.log');

return [
    'name' => $nonEmpty(Env::string('APP_NAME', 'DSRPT Operations Control Room'), 'DSRPT Operations Control Room'),
    'env' => $nonEmpty(Env::string('APP_ENV', 'local'), 'local'),
    'debug' => Env::bool('APP_DEBUG', false),
    'url' => rtrim($nonEmpty(Env::string('APP_URL', 'http://127.0.0.1:8080'), 'http://127.0.0.1:8080'), '/'),
    'timezone' => $timezone,
    'publisher' => [
        'legal_name' => 'DSRPT UG',
        'city' => 'Berlin, Germany',
        'website' => 'https://dsrpt-publishing.com',
        'supervisory_authority' => 'BlnBDI (Berliner Beauftragte für Datenschutz und Informationsfreiheit)',
    ],
    'personas' => [
        'maintainer' => $nonEmpty(Env::string('MAINTAINER_NAME', 'Malik'), 'Malik'),
        'founder' => $nonEmpty(Env::string('FOUNDER_NAME', 'Sara'), 'Sara'),
    ],
    'demo_session_ttl_minutes' => max(5, Env::int('DEMO_SESSION_TTL_MINUTES', 30)),
    'paths' => [
        'root' => $rootPath,
        'db_path' => $resolvePath($dbRelative, 'storage/data/dsrpt_ops.sqlite'),
        'log_path' => $resolvePath($logRelative, 'storage/logs/app.log'),
        'views_path' => $rootPath . '/resources/views',
        'public_path' => $rootPath . '/public',
        'migrations_path' => $rootPath . '/database/migrations',
    ],
];
