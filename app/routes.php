<?php

declare(strict_types=1);

use Core\Admin\AdminRoutes;
use Core\Request;
use Core\Response;
use Core\Router;
use Core\Session;
use Core\View;

/*
 * URL => page. Page templates live in app/pages/; the booking logic in app/data/reservations.php.
 */

return static function (Router $router): void {
    $router->get('/', static fn (): Response => View::page('home', ['vehicles' => vehicles_for_landing()]));
    $router->get('/about', static fn (): Response => View::page('about'));
    $router->get('/faq', static fn (): Response => View::page('faq'));
    $router->get('/contact', static fn (): Response => View::page('contact'));
    $router->get('/under-construction', static fn (): Response => View::page('under-construction'));

    // The booking flow. The home page form arrives with ?itinerary[...]; a car on the home page with ?vehicle_id=.
    $router->get('/reservation', static function (Request $request): Response {
        Session::start();
        if ($request->query('reset-data') === 'true') {
            reservation_reset();
            return Response::redirect('/reservation', 302);
        }
        $reservation = reservation_get();
        $fromHomePage = isset($request->query['itinerary']);
        if ($fromHomePage && ($itinerary = itinerary_clean($request->query['itinerary'])) !== null) {
            $reservation['itinerary'] = $itinerary;
            if (isset($reservation['vehicle'])) {
                $reservation = reservation_set_vehicle($reservation, $reservation['vehicle']);
            }
        }
        if ($request->query('vehicle_id') !== '' && ($vehicle = vehicle_find_bookable((int) $request->query('vehicle_id'))) !== null) {
            $reservation = reservation_set_vehicle($reservation, $vehicle);
            if (($reservation['step'] ?? null) == 2) {
                $reservation['step'] = 1;
            }
        }
        $reservation = reservation_step($reservation, $request->query('step'));
        reservation_put($reservation);
        return View::page('reservation', [
            'reservation' => $reservation,
            'seeAllVehicles' => $fromHomePage && $request->query('see-all-vehicles') === 'true',
            'vehicles' => vehicles_bookable(),
            'addOns' => add_ons_all(),
        ]);
    });

    $router->get('/confirmation', static function (Request $request): Response {
        $key = isset($request->query['key']) ? $request->query('key') : null;
        return View::page('confirmation', ['key' => $key, 'found' => $key !== null ? order_by_key($key) : null]);
    });

    // JSON endpoints used by public/assets/js/site.js. They only accept JSON, which a form on another
    // site cannot send, so they need no CSRF token.
    $router->post('/api/reservation', static function (Request $request): Response {
        if (($data = json_body($request)) === null) {
            return Response::json(['error' => 'Invalid JSON input'], 400);
        }
        Session::start();
        return Response::json((object) reservation_action($data));
    });

    $router->post('/api/reservation/send', static function (Request $request): Response {
        $data = json_body($request);
        if ($data === null || ($data['h826r2whj4fi_cjz8jxs2zuwahhhk6'] ?? null) !== '') {
            return Response::json(['success' => false, 'message' => 'error', 'status' => 400, 'data' => []], 400);
        }
        Session::start();
        [$customer, $error] = customer_from_form($data);
        if ($customer !== null) {
            [$key, $error] = reservation_place(reservation_get(), $customer);
        }
        if ($error !== null) {
            return Response::json(['success' => false, 'message' => $error, 'status' => 422, 'data' => []], 422);
        }
        return Response::json(['success' => true, 'message' => 'success', 'status' => 200, 'data' => ['key' => $key, 'debugging' => false]]);
    });

    $router->post('/api/contact', static function (Request $request): Response {
        $data = json_body($request);
        if ($data === null || ($data['h826r2whj4fi_cjz8jxs2zuwahhhk6'] ?? null) !== '') {
            return Response::json(['success' => false, 'message' => 'error', 'status' => 400, 'data' => []], 400);
        }
        $error = contact_send($data);
        return $error === null
            ? Response::json(['success' => true, 'message' => 'success', 'status' => 200, 'data' => []])
            : Response::json(['success' => false, 'message' => $error, 'status' => 422, 'data' => []], 422);
    });

    // Old URLs that need more than a fixed redirect (the fixed ones are in app/redirects.php).
    foreach (['about', 'contact', 'faq', 'reservation', 'confirmation'] as $old) {
        $router->get('/' . $old . '/index.php', static fn (Request $r): Response => old_url_redirect($r, '/' . $old));
    }
    $router->get('/assets/images/vehicles/{file}', static fn (Request $r, array $p): Response => Response::redirect(
        upload('vehicles/700/' . preg_replace('/\.jpg$/', '.avif', $p['file'])),
        301
    ));
    $router->get('/assets/images/{folder}/{file}', static fn (Request $r, array $p): Response
        => Response::redirect(asset('img/' . $p['folder'] . '/' . $p['file']), 301));
    $router->get('/assets/images/{file}', static fn (Request $r, array $p): Response => Response::redirect(asset('img/' . $p['file']), 301));

    // The admin portal at /admin, defined in app/admin/.
    (require __DIR__ . '/admin/routes.php')(new AdminRoutes($router));
};

