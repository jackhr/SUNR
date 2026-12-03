<?php

declare(strict_types=1);

namespace Core;

/**
 * Runs one web request: canonical host, routing, error pages, sending the response.
 * Called from public/index.php after app/bootstrap.php.
 */
final class App
{
    public static function run(): void
    {
        $request = Request::fromGlobals();

        try {
            // The deploy doorbell is handled before routing, so it still works if a site's routes are broken.
            $response = $request->path === Deploy::PATH
                ? Deploy::handle($request)
                : self::canonicalRedirect($request) ?? self::trailingSlashRedirect($request) ?? self::router()->dispatch($request);
        } catch (\Throwable $e) {
            error_log((string) $e);
            $response = self::serverError($e);
        }

        if (!Config::isProduction()) {
            $response->header('X-Robots-Tag', 'noindex, nofollow');
        }
        $response->send($request->method !== 'HEAD');
    }

    /** Builds the router from app/routes.php (which may mount the admin) and app/redirects.php. */
    public static function router(): Router
    {
        $router = new Router();

        $redirectsFile = BASE_PATH . '/app/redirects.php';
        if (is_file($redirectsFile)) {
            foreach (require $redirectsFile as $from => $to) {
                $router->get($from, static function (Request $request) use ($to): Response {
                    $query = (string) parse_url($request->uri(), PHP_URL_QUERY);
                    return Response::redirect($to . ($query !== '' ? '?' . $query : ''), 301);
                });
            }
        }

        $routes = require BASE_PATH . '/app/routes.php';
        $routes($router);

        return $router;
    }

    public static function notFound(): Response
    {
        $page = BASE_PATH . '/app/pages/404.php';
        if (is_file($page)) {
            return View::page('404', [], 404);
        }
        return Response::text('Page not found', 404);
    }

    private static function serverError(\Throwable $e): Response
    {
        $detail = Config::isLocal() ? '<pre>' . e((string) $e) . '</pre>' : '';
        return Response::html(
            '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Something went wrong</title></head>'
            . '<body><h1>Something went wrong</h1><p>Please try again in a moment.</p>' . $detail . '</body></html>',
            500
        );
    }

    /** Outside local development, send every GET to the host in APP_URL (www → bare domain, etc.). */
    private static function canonicalRedirect(Request $request): ?Response
    {
        if (Config::isLocal() || !in_array($request->method, ['GET', 'HEAD'], true)) {
            return null;
        }
        $canonical = (string) Config::get('app.url', '');
        $host = strtolower((string) parse_url($canonical, PHP_URL_HOST));
        $port = parse_url($canonical, PHP_URL_PORT);
        if ($host === '' || $request->host() === $host . ($port ? ':' . $port : '')) {
            return null;
        }
        return Response::redirect(rtrim($canonical, '/') . $request->uri(), 301);
    }

    /** /faq/ → /faq (but not for real folders such as /admin/, which Apache adds the slash to). */
    private static function trailingSlashRedirect(Request $request): ?Response
    {
        $path = $request->path;
        if ($path === '/' || !str_ends_with($path, '/') || !in_array($request->method, ['GET', 'HEAD'], true)) {
            return null;
        }
        if (is_dir(BASE_PATH . '/public' . $path)) {
            return null;
        }
        $query = (string) parse_url($request->uri(), PHP_URL_QUERY);
        // Always a single leading slash, so the target can never become a "//other-host" URL.
        $target = '/' . encode_path(trim($path, '/'));
        return Response::redirect($target . ($query !== '' ? '?' . $query : ''), 301);
    }
}
