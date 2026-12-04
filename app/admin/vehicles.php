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
 * Vehicles: details, photo and multi-day discounts. Vehicles are never deleted (old bookings point at them);
 * untick "Bookable" to take one off the site.
 */

const VEHICLE_NUMBERS = [
    // field => [label, min, max, whole number?]
    'base_price_USD' => ['Price per day (US$)', 0, 100000, false],
    'base_price_XCD' => ['Price per day (EC$)', 0, 100000, false],
    'insurance' => ['Collision insurance per day (US$)', 0, 127, true],
    'people' => ['Seats', 1, 127, true],
    'doors' => ['Doors', 1, 127, true],
];

function admin_vehicles(Request $request): Response
{
    $vehicles = Db::all(
        'SELECT v.*, (SELECT COUNT(*) FROM order_requests o WHERE o.car_id = v.id) AS bookings
           FROM vehicles v ORDER BY v.showing DESC, v.landing_order IS NULL, v.landing_order, v.base_price_USD, v.name'
    );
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
    if (vehicle_find($id) === null) {
        return admin_back('/admin/vehicles', 'That vehicle no longer exists.', 'error');
    }
    [$fields, $error] = admin_vehicle_fields($request);
    if ($error !== null) {
        return admin_back('/admin/vehicles/' . $id, $error, 'error');
    }
    $set = implode(', ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($fields)));
    Db::exec("UPDATE vehicles SET $set WHERE id = ?", [...array_values($fields), $id]);
    Audit::log('vehicle_updated', 'vehicle', $id, ['name' => $fields['name']]);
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
    $order = $request->input('landing_order');
    if ($order !== '' && (!ctype_digit($order) || (int) $order < 1 || (int) $order > 99)) {
        return [null, 'Home page position must be a number from 1 to 99, or empty to leave it off the home page.'];
    }
    $fields['landing_order'] = $order === '' ? null : (int) $order;
    foreach (['showing', '4wd', 'ac', 'manual'] as $flag) {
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
    Audit::log('vehicle_photo_changed', 'vehicle', $id);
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
// Discounts: "rent for N days or more and the daily price is X".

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
    [$d, $error] = admin_discount_fields($request);
    if ($error !== null) {
        return admin_back($back, $error, 'error');
    }
    Db::exec(
        'UPDATE vehicle_discounts SET days = ?, price_USD = ?, price_XCD = ? WHERE id = ? AND vehicle_id = ?',
        [$d['days'], $d['price_USD'], $d['price_XCD'], (int) $params['discountId'], $id]
    );
    Audit::log('vehicle_discount_updated', 'vehicle', $id, $d);
    return admin_back($back, 'Discount saved.');
}

/** @param array<string, string> $params */
function admin_vehicle_discount_delete(Request $request, array $params): Response
{
    $id = (int) $params['id'];
    if (Db::exec('DELETE FROM vehicle_discounts WHERE id = ? AND vehicle_id = ?', [(int) $params['discountId'], $id]) > 0) {
        Audit::log('vehicle_discount_removed', 'vehicle', $id);
    }
    return admin_back('/admin/vehicles/' . $id, 'Discount removed.');
}
