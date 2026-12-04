<?php

declare(strict_types=1);

use Core\Audit;
use Core\Db;
use Core\Request;
use Core\Response;

/*
 * Booking requests (order_requests with their contact_info and add-ons): list, details, mark confirmed.
 * Customers' details are personal data: shown here only, never logged in the audit details.
 */

function admin_bookings(Request $request): Response
{
    $show = $request->query('show') === 'open' ? 'open' : 'all';
    $where = $show === 'open' ? 'WHERE o.confirmed = 0' : '';
    $perPage = 50;
    $total = (int) Db::value("SELECT COUNT(*) FROM order_requests o $where");
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, (int) $request->query('page')), $pages);
    $sort = admin_sort($request, [
        'id' => [['o.id'], 'desc'],
        'requested' => [['o.created_at'], 'desc'],
        'customer' => [['c.first_name', 'c.last_name'], 'asc'],
        'vehicle' => [['v.name'], 'asc'],
        'pick_up' => [['o.pick_up'], 'desc'],
        'return' => [['o.drop_off'], 'desc'],
        'days' => [['o.days'], 'desc'],
        'total' => [['o.sub_total'], 'desc'],
        'status' => [['o.confirmed'], 'asc'],   // New first
    ], 'id', 'o.id DESC');
    $rows = Db::all(
        "SELECT o.id, o.created_at, o.pick_up, o.drop_off, o.pick_up_location, o.days, o.sub_total, o.confirmed,
                c.first_name, c.last_name, v.name AS vehicle_name
           FROM order_requests o
           LEFT JOIN contact_info c ON c.id = o.contact_info_id
           LEFT JOIN vehicles v ON v.id = o.car_id
           $where
          ORDER BY {$sort['sql']} LIMIT ? OFFSET ?",
        [$perPage, ($page - 1) * $perPage]
    );
    return admin_render('bookings/index', [
        'rows' => $rows,
        'sort' => $sort,
        'show' => $show,
        'page' => $page,
        'pages' => $pages,
        'total' => $total,
        'from' => $total === 0 ? 0 : ($page - 1) * $perPage + 1,
        'to' => min($total, $page * $perPage),
        'open' => (int) Db::value('SELECT COUNT(*) FROM order_requests WHERE confirmed = 0'),
    ], 'Bookings');
}

/** @param array<string, string> $params */
function admin_booking(Request $request, array $params): Response
{
    $order = Db::one('SELECT * FROM order_requests WHERE id = ?', [(int) $params['id']]);
    if ($order === null) {
        return admin_back('/admin/bookings', 'That booking no longer exists.', 'error');
    }
    $found = order_by_key((string) $order['key']);
    return admin_render('bookings/show', $found + ['link' => url('/confirmation?key=' . rawurlencode((string) $order['key']))], 'Booking #' . $order['id']);
}

/** Mark a booking confirmed (or back to not confirmed). @param array<string, string> $params */
function admin_booking_confirm(Request $request, array $params): Response
{
    $id = (int) $params['id'];
    $confirmed = $request->input('confirmed') === '1' ? 1 : 0;
    if (Db::exec('UPDATE order_requests SET confirmed = ? WHERE id = ?', [$confirmed, $id]) > 0) {
        Audit::log($confirmed ? 'booking_confirmed' : 'booking_unconfirmed', 'order_request', $id);
    }
    return admin_back('/admin/bookings/' . $id, $confirmed ? 'Marked as confirmed.' : 'Marked as not confirmed.');
}
