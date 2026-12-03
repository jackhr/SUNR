<?php

declare(strict_types=1);

namespace Core\Admin;

use Core\Auth;
use Core\Csrf;
use Core\Request;
use Core\Response;
use Core\Router;
use Core\Session;

/**
 * Registers the site's admin routes under /admin. The admin itself (screens, layout, styling, menu) belongs to
 * the site, in app/admin/; core only guarantees the security around it. Every route added here is wrapped by
 * guard(), so a screen cannot forget it:
 *   - starts the session and requires a logged-in admin (unless registered with public: true, e.g. the login page)
 *   - checks the CSRF token on every POST, and rejects uploads larger than post_max_size with a clear message
 *   - sends X-Robots-Tag: noindex and Cache-Control: no-store
 *
 *   $admin = new AdminRoutes($router);
 *   $admin->get('/products', 'admin_products_index');          // GET  /admin/products
 *   $admin->post('/login', 'admin_login', public: true);       // POST /admin/login, no login required
 */
final class AdminRoutes
{
    public function __construct(private Router $router)
    {
    }

    public function get(string $path, callable $handler, bool $public = false): void
    {
        $this->router->get('/admin' . $path, self::guard($handler, $public));
    }

    public function post(string $path, callable $handler, bool $public = false): void
    {
        $this->router->post('/admin' . $path, self::guard($handler, $public));
    }

    /** Wraps a handler with the session, login check, CSRF check and admin headers. */
    public static function guard(callable $handler, bool $public = false): callable
    {
        return static function (Request $request, array $params) use ($handler, $public): Response {
            Session::start();
            if (!$public && Auth::user() === null) {
                $response = $request->method === 'GET'
                    ? Response::redirect('/admin/login', 302)
                    : Response::text('Your session has ended. Please log in again.', 401);
            } elseif ($request->isPost() && $request->post === [] && $request->files === [] && (int) ($request->server['CONTENT_LENGTH'] ?? 0) > 0) {
                // PHP drops the whole body when it exceeds post_max_size.
                $response = Response::text('That upload was larger than the server accepts (' . ini_get('post_max_size') . ' in total). Go back and upload fewer or smaller files.', 413);
            } elseif ($request->isPost() && !Csrf::verify($request)) {
                $response = Response::text('This form has expired. Go back, reload the page and try again.', 400);
            } else {
                $response = $handler($request, $params);
            }
            return $response
                ->header('X-Robots-Tag', 'noindex, nofollow')
                ->header('Cache-Control', 'no-store');
        };
    }
}
