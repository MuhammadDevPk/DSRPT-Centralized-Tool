<?php

declare(strict_types=1);

use App\Support\Env;

if (defined('DSRPT_AUTOLOAD_INITIALIZED')) {
    return;
}

define('DSRPT_AUTOLOAD_INITIALIZED', true);

(static function (): void {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');

    $rootDir = dirname(__DIR__);
    $composerAutoload = $rootDir . '/vendor/autoload.php';

    if (is_file($composerAutoload)) {
        require_once $composerAutoload;
    } else {
        $prefixes = [
            'App\\' => $rootDir . '/app/',
            'Database\\' => $rootDir . '/database/',
            'Tests\\' => $rootDir . '/tests/',
        ];

        spl_autoload_register(static function (string $class) use ($prefixes): void {
            foreach ($prefixes as $prefix => $baseDir) {
                if (!str_starts_with($class, $prefix)) {
                    continue;
                }

                $relative = substr($class, strlen($prefix));
                $file = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
                if (is_file($file)) {
                    require_once $file;
                }

                return;
            }
        });

        require_once $rootDir . '/app/Support/helpers.php';
    }

    Env::loadIfPresent($rootDir . '/.env');

    $timezone = trim(Env::string('APP_TIMEZONE', 'Europe/Berlin'));
    if ($timezone === '' || !in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
        $timezone = 'Europe/Berlin';
    }

    date_default_timezone_set($timezone);
})();
