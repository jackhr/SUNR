<?php

declare(strict_types=1);

use Core\Audit;
use Core\Config;
use Core\Db;
use Core\Request;
use Core\Response;
use Core\Session;
use Core\UploadError;
use Core\Uploads;

/*
 * Vehicles: details, photo, multi-day discounts and the home page lineup. Vehicles are never deleted (old
 * bookings point at them); untick "Bookable" to take one off the site.
 *
 * Home page: vehicles.landing_order holds each bookable vehicle's place in the lineup (1, 2, 3…; NULL = not on
 * the home page). It is managed on the Vehicles page: the star adds or removes a vehicle (new ones go to the end) and,
 * sorted by Home page, the lineup is dragged into order. Every change renumbers the lineup, so there are never gaps
 * or duplicates; hiding a vehicle takes it off.
 */

const VEHICLE_NUMBERS = [
    // field => [label, min, max, whole number?]
    'base_price_USD' => ['Price per day (US$)', 0, 100000, false],
    'base_price_XCD' => ['Price per day (EC$)', 0, 100000, false],
    'insurance' => ['Collision insurance per day (US$)', 0, 127, true],
    'people' => ['Seats', 1, 127, true],
    'doors' => ['Doors', 1, 127, true],
];

/** Labels for the audit log's "what changed" (column => label). */
const VEHICLE_LABELS = [
    'name' => 'Name', 'type' => 'Type', 'showing' => 'Bookable', 'landing_order' => 'Home page position',
    'base_price_USD' => 'Price per day (US$)', 'base_price_XCD' => 'Price per day (EC$)',
    'insurance' => 'Insurance per day (US$)', 'people' => 'Seats', 'bags' => 'Bags', 'doors' => 'Doors',
    '4wd' => '4WD', 'ac' => 'Air conditioning', 'manual' => 'Manual',
];
const VEHICLE_FLAGS = ['showing', '4wd', 'ac', 'manual'];

function admin_vehicles(Request $request): Response
{
    $vehicles = Db::all(
        'SELECT v.*, (SELECT COUNT(*) FROM order_requests o WHERE o.car_id = v.id) AS bookings
           FROM vehicles v ORDER BY v.landing_order IS NULL, v.landing_order, v.showing DESC, v.name, v.id'
    );   // = the "Home page" sort in admin.js: lineup in order, then bookable, then hidden
    // Tiles (default) or list; ?view= switches and is remembered for the rest of the session.
    $view = $request->query('view');
    if ($view === 'tiles' || $view === 'list') {
        Session::set('admin_vehicles_view', $view);
    }
    $view = Session::get('admin_vehicles_view') === 'list' ? 'list' : 'tiles';
    return admin_render('vehicles/index', ['vehicles' => $vehicles, 'view' => $view], 'Vehicles');
}

function admin_vehicle_new(Request $request): Response
{
    $blank = [
        'id' => null, 'name' => '', 'type' => '', 'showing' => 1, 'landing_order' => null, 'base_price_USD' => '',
        'base_price_XCD' => '', 'insurance' => 10, 'people' => 5, 'bags' => 2, 'doors' => 4, '4wd' => 0, 'ac' => 1,
        'manual' => 0, 'image' => null,
    ];
    return admin_render('vehicles/edit', ['vehicle' => $blank, 'discounts' => []], 'New vehicle');
}

/** @param array<string, string> $params */
function admin_vehicle_edit(Request $request, array $params): Response
{
    $vehicle = vehicle_find((int) $params['id']);
    if ($vehicle === null) {
        return admin_back('/admin/vehicles', 'That vehicle no longer exists.', 'error');
    }
    $discounts = Db::all('SELECT * FROM vehicle_discounts WHERE vehicle_id = ? ORDER BY days', [(int) $vehicle['id']]);
    return admin_render('vehicles/edit', ['vehicle' => $vehicle, 'discounts' => $discounts], $vehicle['name']);
}

function admin_vehicle_create(Request $request): Response
{
    [$fields, $error] = admin_vehicle_fields($request);
    if ($error !== null) {
        return admin_back('/admin/vehicles/new', $error, 'error');
    }
    $fields['slug'] = admin_vehicle_slug($fields['name']);
    $fields['landing_order'] = null;   // added to the home page from the Vehicles page
    $columns = array_keys($fields);
    Db::exec(
        'INSERT INTO vehicles (`' . implode('`, `', $columns) . '`) VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
        array_values($fields)
    );
    $id = Db::insertId();
    Audit::log('vehicle_added', 'vehicle', $id, ['name' => $fields['name']]);
    $photoError = admin_vehicle_save_photo($request, $id);
    return $photoError === null
        ? admin_back('/admin/vehicles/' . $id, 'Added ' . $fields['name'] . '.')
        : admin_back('/admin/vehicles/' . $id, 'Added ' . $fields['name'] . ', but the photo was not saved: ' . $photoError, 'error');
}

/** @param array<string, string> $params */
function admin_vehicle_update(Request $request, array $params): Response
{
    $id = (int) $params['id'];
    $before = vehicle_find($id);
    if ($before === null) {
        return admin_back('/admin/vehicles', 'That vehicle no longer exists.', 'error');
    }
    [$fields, $error] = admin_vehicle_fields($request);
    if ($error !== null) {
        return admin_back('/admin/vehicles/' . $id, $error, 'error');
    }
    // The home page place is managed on the Vehicles page; unticking Bookable takes it off (renumber below).
    Db::transaction(static function () use ($fields, $id): void {
        $set = implode(', ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($fields)));
        Db::exec("UPDATE vehicles SET $set WHERE id = ?", [...array_values($fields), $id]);
        admin_vehicles_renumber();
    });
    $after = vehicle_find($id) ?? $before;
    $changes = admin_changes($before, $after, VEHICLE_LABELS, VEHICLE_FLAGS);
    if ($changes !== []) {
        Audit::log('vehicle_updated', 'vehicle', $id, ['name' => $after['name'], 'changes' => $changes]);
    }
    $photoError = admin_vehicle_save_photo($request, $id);
    return $photoError === null
        ? admin_back('/admin/vehicles/' . $id, 'Saved ' . $fields['name'] . '.')
        : admin_back('/admin/vehicles/' . $id, 'The details were saved, but the photo was not: ' . $photoError, 'error');
}

/**
 * Reads and checks the vehicle form. Returns [columns => values, null] or [null, message].
 * @return array{0: ?array<string, mixed>, 1: ?string}
 */
function admin_vehicle_fields(Request $request): array
{
    $name = $request->input('name');
    $type = $request->input('type');
    if ($name === '' || mb_strlen($name) > 30) {
        return [null, 'Please enter a name (up to 30 characters).'];
    }
    if ($type === '' || mb_strlen($type) > 20) {
        return [null, 'Please enter a type such as "sedan" or "suv" (up to 20 characters).'];
    }
    $fields = ['name' => $name, 'type' => $type];
    foreach (VEHICLE_NUMBERS as $field => [$label, $min, $max, $whole]) {
        $value = $request->input($field);
        if (!is_numeric($value) || $value < $min || $value > $max || ($whole && (string) (int) $value !== ltrim($value, '+'))) {
            return [null, $label . ' must be a ' . ($whole ? 'whole ' : '') . 'number from ' . $min . ' to ' . $max . '.'];
        }
        $fields[$field] = $whole ? (int) $value : round((float) $value, 2);
    }
    $bags = $request->input('bags');
    if ($bags !== '' && (!ctype_digit($bags) || (int) $bags > 99)) {
        return [null, 'Bags must be a whole number (or empty).'];
    }
    $fields['bags'] = $bags === '' ? null : (int) $bags;
    foreach (VEHICLE_FLAGS as $flag) {
        $fields[$flag] = $request->input($flag) === '1' ? 1 : 0;
    }
    return [$fields, null];
}

/** Saves an uploaded photo (if one was chosen) as the vehicle's image. Returns null or an error message. */
function admin_vehicle_save_photo(Request $request, int $id): ?string
{
    $files = Uploads::files($request->files, 'photo');
    if ($files === []) {
        return null;
    }
    $settings = (array) Config::get('vehicle_photos');
    $dir = BASE_PATH . '/public/uploads/vehicles';
    try {
        $name = Uploads::saveImage($files[0], $dir, $settings['widths'], (int) $settings['max_bytes'], null, (string) ($settings['format'] ?? 'jpeg'));
    } catch (UploadError $e) {
        return $e->getMessage();
    }
    $old = (string) Db::value('SELECT image FROM vehicles WHERE id = ?', [$id]);
    Db::exec('UPDATE vehicles SET image = ? WHERE id = ?', [$name, $id]);
    // Two vehicles can share a photo (e.g. two identical cars): only delete the old file if nothing uses it.
    if ($old !== '' && Db::value('SELECT COUNT(*) FROM vehicles WHERE image = ?', [$old]) == 0) {
        Uploads::deleteImage($dir, $old, $settings['widths']);
    }
    Audit::log('vehicle_photo_changed', 'vehicle', $id, ['changes' => ['Photo' => [$old ?: '—', $name]]]);
    return null;
}

/** A unique slug for a new vehicle ("Toyota Yaris" → toyota_yaris). Kept for the old photo naming. */
function admin_vehicle_slug(string $name): string
{
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'vehicle';
    $slug = $base;
    for ($i = 2; Db::value('SELECT id FROM vehicles WHERE slug = ?', [$slug]) !== null; $i++) {
        $slug = $base . '_' . $i;
    }
    return $slug;
}

// ---------------------------------------------------------------------------------------------------------
// Home page lineup.

/** Home page lineup, in order: [id => name]. @return array<int, string> */
function admin_vehicles_lineup(): array
{
    $rows = Db::all('SELECT id, name FROM vehicles WHERE landing_order IS NOT NULL ORDER BY landing_order, id');
    return array_column($rows, 'name', 'id');
}

/**
 * Takes hidden vehicles off the home page and renumbers the rest 1, 2, 3…, keeping their order (or using
 * $order, a list of ids, when given).
 * @param ?list<int> $order
 */
function admin_vehicles_renumber(?array $order = null): void
{
    Db::exec('UPDATE vehicles SET landing_order = NULL WHERE showing = 0 AND landing_order IS NOT NULL');
    $ids = $order ?? array_map('intval', array_keys(admin_vehicles_lineup()));
    foreach (array_values($ids) as $i => $id) {
        Db::exec('UPDATE vehicles SET landing_order = ? WHERE id = ?', [$i + 1, $id]);
    }
}

/** Records the lineup change in the audit log. @param array<int, string> $before */
function admin_vehicles_lineup_logged(array $before, int $id): void
{
    $after = admin_vehicles_lineup();
    if ($after !== $before) {
        Audit::log('home_page_order_changed', 'vehicle', $id, ['changes' => ['Home page' => [
            $before === [] ? '—' : implode(', ', $before),
            $after === [] ? '—' : implode(', ', $after),
        ]]]);
    }
}

/** New order from dragging: order[] = vehicle ids, top first. Ids not in the lineup are ignored. */
function admin_home_page_order(Request $request): Response
{
    $before = admin_vehicles_lineup();
    $sent = $request->post['order'] ?? [];
    $sent = is_array($sent) ? array_map('intval', $sent) : [];
    $current = array_map('intval', array_keys($before));
    $order = array_values(array_unique(array_filter($sent, static fn (int $id): bool => in_array($id, $current, true))));
    $order = array_merge($order, array_values(array_diff($current, $order)));   // anything the page missed stays, at the end
    Db::transaction(static fn () => admin_vehicles_renumber($order));
    admin_vehicles_lineup_logged($before, $order[0] ?? 0);
    return admin_back('/admin/vehicles', 'Home page order saved.');
}

/** Quick reorder of the home page vehicles by daily price: dir=asc (lowest first) or desc. Ties go by name. */
function admin_home_page_sort(Request $request): Response
{
    $desc = $request->input('dir') === 'desc';
    $before = admin_vehicles_lineup();
    $rows = Db::all('SELECT id FROM vehicles WHERE landing_order IS NOT NULL AND showing = 1 ORDER BY base_price_USD '
        . ($desc ? 'DESC' : 'ASC') . ', name, id');
    $order = array_map('intval', array_column($rows, 'id'));
    Db::transaction(static fn () => admin_vehicles_renumber($order));
    admin_vehicles_lineup_logged($before, $order[0] ?? 0);
    return admin_back('/admin/vehicles', 'Home page ordered by price, ' . ($desc ? 'highest' : 'lowest') . ' first.');
}

/** Add a bookable vehicle to the end of the lineup. */
function admin_home_page_add(Request $request): Response
{
    $id = (int) $request->input('vehicle_id');
    $vehicle = vehicle_find_bookable($id);
    if ($vehicle === null) {
        return admin_back('/admin/vehicles', 'Choose a bookable vehicle to add.', 'error');
    }
    $before = admin_vehicles_lineup();
    if (isset($before[$id])) {
        return admin_back('/admin/vehicles', $vehicle['name'] . ' is already on the home page.');
    }
    Db::transaction(static fn () => admin_vehicles_renumber([...array_map('intval', array_keys($before)), $id]));
    admin_vehicles_lineup_logged($before, $id);
    return admin_back('/admin/vehicles', 'Added ' . $vehicle['name'] . ' to the home page.');
}

/** Take a vehicle off the home page. @param array<string, string> $params */
function admin_home_page_remove(Request $request, array $params): Response
{
    $id = (int) $params['id'];
    $before = admin_vehicles_lineup();
    if (!isset($before[$id])) {
        return admin_back('/admin/vehicles');
    }
    $rest = array_values(array_diff(array_map('intval', array_keys($before)), [$id]));
    Db::transaction(static function () use ($id, $rest): void {
        Db::exec('UPDATE vehicles SET landing_order = NULL WHERE id = ?', [$id]);
        admin_vehicles_renumber($rest);
    });
    admin_vehicles_lineup_logged($before, $id);
    return admin_back('/admin/vehicles', 'Took ' . $before[$id] . ' off the home page.');
}

// ---------------------------------------------------------------------------------------------------------
// Discounts: "rent for N days or more and the daily price is X".

const DISCOUNT_LABELS = ['days' => 'Days', 'price_USD' => 'Daily price (US$)', 'price_XCD' => 'Daily price (EC$)'];

/**
 * @return array{0: ?array{days: int, price_USD: float, price_XCD: float}, 1: ?string}
 */
function admin_discount_fields(Request $request): array
{
    $days = $request->input('days');
    $usd = $request->input('price_USD');
    $xcd = $request->input('price_XCD');
    if (!ctype_digit($days) || (int) $days < 1 || (int) $days > 127) {
        return [null, 'Days must be a whole number from 1 to 127.'];
    }
    if (!is_numeric($usd) || $usd < 0 || !is_numeric($xcd) || $xcd < 0) {
        return [null, 'Please enter both daily prices as numbers.'];
    }
    return [['days' => (int) $days, 'price_USD' => round((float) $usd, 2), 'price_XCD' => round((float) $xcd, 2)], null];
}

/** @param array<string, string> $params */
function admin_vehicle_discount_add(Request $request, array $params): Response
{
    $id = (int) $params['id'];
    $back = '/admin/vehicles/' . $id;
    if (vehicle_find($id) === null) {
        return admin_back('/admin/vehicles', 'That vehicle no longer exists.', 'error');
    }
    [$d, $error] = admin_discount_fields($request);
    if ($error !== null) {
        return admin_back($back, $error, 'error');
    }
    Db::exec('INSERT INTO vehicle_discounts (vehicle_id, days, price_USD, price_XCD) VALUES (?, ?, ?, ?)', [$id, $d['days'], $d['price_USD'], $d['price_XCD']]);
    Audit::log('vehicle_discount_added', 'vehicle', $id, $d);
    return admin_back($back, 'Discount added.');
}

/** @param array<string, string> $params */
function admin_vehicle_discount_update(Request $request, array $params): Response
{
    $id = (int) $params['id'];
    $back = '/admin/vehicles/' . $id;
    $before = Db::one('SELECT * FROM vehicle_discounts WHERE id = ? AND vehicle_id = ?', [(int) $params['discountId'], $id]);
    if ($before === null) {
        return admin_back($back, 'That discount no longer exists.', 'error');
    }
    [$d, $error] = admin_discount_fields($request);
    if ($error !== null) {
        return admin_back($back, $error, 'error');
    }
    Db::exec(
        'UPDATE vehicle_discounts SET days = ?, price_USD = ?, price_XCD = ? WHERE id = ? AND vehicle_id = ?',
        [$d['days'], $d['price_USD'], $d['price_XCD'], (int) $before['id'], $id]
    );
    $changes = admin_changes($before, $d, DISCOUNT_LABELS);
    if ($changes !== []) {
        Audit::log('vehicle_discount_updated', 'vehicle', $id, ['changes' => $changes]);
    }
    return admin_back($back, 'Discount saved.');
}

/** @param array<string, string> $params */
function admin_vehicle_discount_delete(Request $request, array $params): Response
{
    $id = (int) $params['id'];
    $before = Db::one('SELECT days, price_USD, price_XCD FROM vehicle_discounts WHERE id = ? AND vehicle_id = ?', [(int) $params['discountId'], $id]);
    if ($before !== null && Db::exec('DELETE FROM vehicle_discounts WHERE id = ? AND vehicle_id = ?', [(int) $params['discountId'], $id]) > 0) {
        Audit::log('vehicle_discount_removed', 'vehicle', $id, $before);
    }
    return admin_back('/admin/vehicles/' . $id, 'Discount removed.');
}
