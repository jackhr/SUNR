<?php

declare(strict_types=1);

/*
 * Tropical core bootstrap. Loaded once by the site's app/bootstrap.php (and by the CLI scripts in core/bin).
 * Sets up autoloading, reads .env and config/config.php, and configures error handling.
 * Nothing in core/ may be specific to one site.
 */

if (PHP_VERSION_ID < 80100) {
    fwrite(STDERR, "PHP 8.1 or newer is required.\n");
    exit(1);
}

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Core\\')) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, 5)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require __DIR__ . '/src/helpers.php';

Core\Env::load(BASE_PATH . '/.env');
Core\Config::load(BASE_PATH . '/config/config.php');

date_default_timezone_set((string) Core\Config::get('app.timezone', 'UTC'));

$coreLogDir = BASE_PATH . '/storage/logs';
if (!is_dir($coreLogDir)) {
    @mkdir($coreLogDir, 0775, true);
}

error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', $coreLogDir . '/php-error.log');
ini_set('display_errors', Core\Config::get('app.env') === 'local' || PHP_SAPI === 'cli' ? '1' : '0');

unset($coreLogDir);
