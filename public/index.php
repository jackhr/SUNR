<?php

declare(strict_types=1);

// Front controller: every request that is not a real file arrives here.

// PHP's built-in server (php -S 127.0.0.1:8080 -t public public/index.php): let it serve real
// files itself, but apply the same refusals as public/.htaccess.
if (PHP_SAPI === 'cli-server') {
    $devPath = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    if (preg_match('~(^|/)\.(?!well-known/)~', $devPath) || preg_match('~^/uploads/.*\.(php\d?|phtml|phar|cgi|pl|py|sh)$~i', $devPath)) {
        http_response_code(403);
        return true;
    }
    if ($devPath !== '/' && !str_ends_with($devPath, '.php') && is_file(__DIR__ . $devPath)) {
        return false;
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';
Core\App::run();
