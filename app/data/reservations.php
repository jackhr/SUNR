<?php

declare(strict_types=1);

use Core\Config;
use Core\Db;
use Core\Mail;
use Core\Session;
use Core\View;

/*
 * The booking flow. A visitor's reservation-in-progress lives in the session under "reservation":
 *   itinerary  pick-up/return place and time (from the date pickers)
 *   vehicle    the chosen vehicle row (+ imgSrc), discount: its multi-day discount row or null
 *   add_ons    chosen add-on rows, keyed by id
 *   step       which step of /reservation to open on
 * The browser reads and changes it through POST /api/reservation (public/assets/js/site.js).
 */

const RESERVATION_LOCATIONS = ['Choose Office', 'Airport'];

// ---------------------------------------------------------------------------------------------------------
// Prices

/** "$USD55" style price, as the site has always shown it. */
function price_string(mixed $rate, int $days = 1): string
{
    return '$USD' . ((int) $rate * $days);
}

/**
 * Rental days between pick-up and return: every started 24 hours counts as a day (10 AM Monday to 3 PM Thursday
 * is 4 days). Always worked out here, never taken from the browser.
 */
function days_between(string $pickUp, string $return): int
{
    try {
        $seconds = (new DateTime($return))->getTimestamp() - (new DateTime($pickUp))->getTimestamp();
    } catch (Exception) {
        return 1;
    }
    return max(1, (int) ceil($seconds / 86400));
}

/** Daily price for a vehicle: its discount price when a discount applies. */
function vehicle_day_price(array $vehicle, ?array $discount): int
{
    return (int) ($discount !== null ? $discount['price_USD'] : $vehicle['base_price_USD']);
}

function is_collision_insurance(array $addOn): bool
{
    return $addOn['name'] === 'Collision Insurance';
}

/** Daily (or fixed) rate of an add-on: collision insurance costs the vehicle's insurance rate. */
function add_on_rate(array $addOn, ?array $vehicle): int
{
    if (is_collision_insurance($addOn)) {
        return $vehicle !== null ? (int) $vehicle['insurance'] : 0;
    }
    return (int) $addOn['cost'];
}

/** What an add-on costs for the whole rental. Only collision insurance is charged per day. */
function add_on_total(array $addOn, int $days, ?array $vehicle): int
{
    if (is_collision_insurance($addOn)) {
        return $vehicle !== null ? (int) $vehicle['insurance'] * $days : 0;
    }
    return (int) $addOn['cost'];
}

/** @param iterable<array> $addOns */
function add_ons_total(iterable $addOns, int $days, ?array $vehicle): int
{
    $total = 0;
    foreach ($addOns as $addOn) {
        $total += add_on_total($addOn, $days, $vehicle);
    }
    return $total;
}

/** "1 x GPS Navigation" or "1 x Collision Insurance for 3 day(s)". */
function add_on_line(array $addOn, int|string $days): string
{
    $line = '1 x ' . $addOn['name'];
    if ((string) $addOn['fixed_price'] !== '1') {
        $line .= ' for ' . $days . ' day(s)';
    }
    return $line;
}

// ---------------------------------------------------------------------------------------------------------
// The reservation in the session

function reservation_get(): array
{
    $reservation = Session::get('reservation', []);
    return is_array($reservation) ? $reservation : [];
}

function reservation_put(array $reservation): void
{
    Session::set('reservation', $reservation);
}

function reservation_reset(): void
{
    Session::forget('reservation');
}

/**
 * The date and time picked, as "Y-m-d H:i:s", or null. It comes from the picker's "value" ("2026-12-24 14:30"),
 * which is the time in Antigua the customer means. Never use the picker's "ts" or "date" for this: they are moments
 * in the time zone of the customer's browser, so 10:00 picked in London would become 06:00 here.
 */
function itinerary_time(mixed $picked): ?string
{
    $value = is_array($picked) && is_string($picked['value'] ?? null) ? $picked['value'] : '';
    $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $value);
    return $time !== false && $time->format('Y-m-d H:i') === $value ? $time->format('Y-m-d H:i:s') : null;
}

/** The itinerary as sent by the date pickers, cleaned: only the expected keys, short strings, numbers as numbers. */
function itinerary_clean(mixed $data): ?array
{
    if (!is_array($data)) {
        return null;
    }
    $text = static fn (mixed $v, int $max = 60): string => is_scalar($v) ? mb_substr(trim(strip_tags((string) $v)), 0, $max) : '';
    $date = static function (mixed $d) use ($text): array {
        $d = is_array($d) ? $d : [];
        return [
            'date' => $text($d['date'] ?? ''),
            'ts' => is_numeric($d['ts'] ?? null) ? (int) $d['ts'] : 0,
            'value' => $text($d['value'] ?? ''),
            'altValue' => $text($d['altValue'] ?? ''),
        ];
    };
    $same = is_array($data['returnToSameLocation'] ?? null) ? $data['returnToSameLocation'] : [];
    $sameOn = ($same['value'] ?? '') === 'on';
    $itinerary = [
        'pickUpLocation' => $text($data['pickUpLocation'] ?? '', 50),
        'returnLocation' => $text($data['returnLocation'] ?? '', 50),
        'returnToSameLocation' => ['checked' => $sameOn, 'value' => $sameOn ? 'on' : 'off'],
        'pickUpDate' => $date($data['pickUpDate'] ?? []),
        'returnDate' => $date($data['returnDate'] ?? []),
    ];
    $pickUp = itinerary_time($itinerary['pickUpDate']);
    $return = itinerary_time($itinerary['returnDate']);
    $itinerary['days'] = $pickUp !== null && $return !== null ? days_between($pickUp, $return) : 1;
    return $itinerary;
}

/** Choose a vehicle; re-checks its discount against the itinerary. */
function reservation_set_vehicle(array $reservation, array $vehicle): array
{
    $vehicle['imgSrc'] = vehicle_image_url($vehicle);
    $reservation['vehicle'] = $vehicle;
    if (isset($reservation['itinerary'])) {
        $reservation['discount'] = vehicle_discount((int) $vehicle['id'], (int) ($reservation['itinerary']['days'] ?? 0));
    }
    return $reservation;
}

/**
 * Handles one action from the booking page's script and returns the reservation to send back.
 * Actions: itinerary, vehicle, add_add_on, remove_add_on, get_reservation, reset_reservation.
 */
function reservation_action(array $data): array
{
    $reservation = reservation_get();
    if (isset($data['step']) && is_numeric($data['step'])) {
        $reservation['step'] = (int) $data['step'];
    }
    $action = (string) ($data['action'] ?? '');

    switch ($action) {
        case 'itinerary':
            $itinerary = itinerary_clean($data);
            if ($itinerary === null) {
                break;
            }
            $reservation['itinerary'] = $itinerary;
            if (isset($reservation['vehicle'])) {
                $reservation['discount'] = vehicle_discount((int) $reservation['vehicle']['id'], $itinerary['days']);
            }
            break;

        case 'vehicle':
            $vehicle = vehicle_find_bookable((int) ($data['id'] ?? 0));
            if ($vehicle !== null) {
                $reservation = reservation_set_vehicle($reservation, $vehicle);
            }
            break;

        case 'add_add_on':
            $addOn = add_on_find((int) ($data['id'] ?? 0));
            if ($addOn !== null) {
                $reservation['add_ons'][(int) $addOn['id']] = $addOn;
                ksort($reservation['add_ons']);
            }
            break;

        case 'remove_add_on':
            unset($reservation['add_ons'][(int) ($data['id'] ?? 0)]);
            break;

        case 'reset_reservation':
            reservation_reset();
            return [];
    }

    reservation_put($reservation);
    return $reservation;
}

/** Works out which step /reservation opens on (as the original site did) and stores it. */
function reservation_step(array $reservation, string $requestedStep): array
{
    $hasVehicleOrAddOns = isset($reservation['vehicle']) || isset($reservation['add_ons']);
    if (isset($reservation['itinerary'])) {
        $reservation['step'] = $hasVehicleOrAddOns ? 3 : 2;
    } elseif ($hasVehicleOrAddOns) {
        $reservation['step'] = isset($reservation['vehicle']) && count($reservation['add_ons'] ?? []) > 0 ? 3 : 1;
    } elseif ($requestedStep !== '' && ctype_digit($requestedStep)) {
        $reservation['step'] = (int) $requestedStep;
    } else {
        $reservation['step'] = 1;
    }
    return $reservation;
}

// ---------------------------------------------------------------------------------------------------------
// The price summary box (app/partials/reservation-summary.php)

/**
 * Everything the summary box shows, for the reservation in progress.
 * @return array<string, mixed>
 */
function summary_for_session(array $reservation, string $emptyName, string $emptyType): array
{
    $vehicle = $reservation['vehicle'] ?? null;
    $discount = $reservation['discount'] ?? null;
    $addOns = count($reservation['add_ons'] ?? []) > 0 ? $reservation['add_ons'] : null;
    $summary = [
        'changeButton' => true,
        'name' => $emptyName,
        'type' => $emptyType,
        'image' => null,
        'rate' => null,
        'addOns' => null,
        'total' => '--',
    ];

    $total = null;
    $days = 1;
    if ($vehicle !== null) {
        $dayPrice = vehicle_day_price($vehicle, $discount);
        $days = isset($reservation['itinerary']) ? (int) ($reservation['itinerary']['days'] ?? 1) : 1;
        $summary['name'] = $vehicle['name'];
        $summary['type'] = $vehicle['type'] . ' - USD$' . $vehicle['insurance'] . '/day Insurance';
        $summary['image'] = $vehicle['imgSrc'] ?? vehicle_image_url($vehicle);
        $summary['rate'] = [
            'days' => $days,
            'rate' => price_string($dayPrice),
            'discounted' => $discount !== null,
            'subtotal' => price_string($dayPrice, $days),
        ];
        $total = $dayPrice * $days;
    }
    if ($addOns !== null) {
        $addOnDays = (int) ($reservation['itinerary']['days'] ?? 1);
        $summary['addOns'] = summary_add_on_rows($addOns, $summary['rate']['days'] ?? '', $addOnDays, $vehicle);
        $total = ($total ?? 0) + $summary['addOns']['subtotal'];
    }
    if ($total !== null) {
        $summary['total'] = price_string($total);
    }
    return $summary;
}

/** The summary box for a placed order (the confirmation page). */
function summary_for_order(array $order, array $vehicle, array $addOns): array
{
    $days = (int) $order['days'];
    $discount = vehicle_discount((int) $vehicle['id'], $days);
    $dayPrice = vehicle_day_price($vehicle, $discount);
    $hasInsurance = false;
    foreach ($addOns as $addOn) {
        $hasInsurance = $hasInsurance || is_collision_insurance($addOn);
    }
    $rows = $addOns !== [] ? summary_add_on_rows($addOns, $days, $days, $vehicle) : null;
    return [
        'changeButton' => false,
        'name' => $vehicle['name'],
        'type' => $vehicle['type'] . ($hasInsurance ? ' - USD$' . $vehicle['insurance'] . '/day Insurance' : ''),
        'image' => vehicle_image_url($vehicle),
        'rate' => [
            'days' => $days,
            'rate' => price_string($dayPrice),
            'discounted' => $discount !== null,
            'subtotal' => price_string($dayPrice, $days),
        ],
        'addOns' => $rows,
        'total' => price_string($dayPrice * $days + ($rows['subtotal'] ?? 0)),
    ];
}

/** @return array{rows: list<array{id: int, line: string, rate: string, subtotal: string}>, subtotal: int} */
function summary_add_on_rows(array $addOns, int|string $lineDays, int $days, ?array $vehicle): array
{
    $rows = [];
    foreach ($addOns as $addOn) {
        $rows[] = [
            'id' => (int) $addOn['id'],
            'line' => add_on_line($addOn, $lineDays),
            'rate' => price_string(add_on_rate($addOn, $vehicle)),
            'subtotal' => price_string(add_on_total($addOn, $days, $vehicle)),
        ];
    }
    return ['rows' => $rows, 'subtotal' => add_ons_total($addOns, $days, $vehicle)];
}

// ---------------------------------------------------------------------------------------------------------
// Placing the request

const CUSTOMER_FIELDS = [
    // form field => [column, required, max length]
    'first-name' => ['first_name', true, 50],
    'last-name' => ['last_name', true, 50],
    'driver-license' => ['driver_license', false, 50],
    'hotel' => ['hotel', false, 50],
    'country-region' => ['country_or_region', true, 50],
    'street' => ['street', true, 100],
    'town-city' => ['town_or_city', true, 50],
    'state-county' => ['state_or_county', false, 50],
    'phone' => ['phone', true, 20],
    'email' => ['email', true, 100],
];

/**
 * Cleans the "Final Details" form. Returns [customer columns, null] or [null, error message].
 * @return array{0: ?array<string, ?string>, 1: ?string}
 */
function customer_from_form(array $data): array
{
    $customer = [];
    foreach (CUSTOMER_FIELDS as $field => [$column, $required, $max]) {
        $value = is_scalar($data[$field] ?? null) ? trim((string) $data[$field]) : '';
        if ($required && $value === '') {
            return [null, 'Please fill in all the required fields.'];
        }
        $customer[$column] = $value === '' ? null : mb_substr($value, 0, $max);
    }
    if (!Mail::isEmail((string) $customer['email'])) {
        return [null, 'Please enter a valid email address.'];
    }
    return [$customer, null];
}

/**
 * Saves the order request, emails the customer and the office, and returns the order's key.
 * Returns [key, null] or [null, error message].
 * @return array{0: ?string, 1: ?string}
 */
function reservation_place(array $reservation, array $customer): array
{
    $itinerary = $reservation['itinerary'] ?? null;
    $vehicle = isset($reservation['vehicle']['id']) ? vehicle_find_bookable((int) $reservation['vehicle']['id']) : null;
    $pickUp = itinerary_time($itinerary['pickUpDate'] ?? null);
    $return = itinerary_time($itinerary['returnDate'] ?? null);
    if ($itinerary === null || $pickUp === null || $return === null) {
        return [null, 'Please complete the itinerary section of the booking before submitting.'];
    }
    if ($vehicle === null) {
        return [null, 'Please complete the vehicle selection section of the booking before submitting.'];
    }

    // Prices come from the database, never from the browser.
    $days = days_between($pickUp, $return);
    $addOns = [];
    foreach (array_keys($reservation['add_ons'] ?? []) as $id) {
        if (($addOn = add_on_find((int) $id)) !== null) {
            $addOns[(int) $addOn['id']] = $addOn;
        }
    }
    $discount = vehicle_discount((int) $vehicle['id'], $days);
    $vehicleSubtotal = vehicle_day_price($vehicle, $discount) * $days;
    $subtotal = $vehicleSubtotal + add_ons_total($addOns, $days, $vehicle);

    $key = Db::transaction(static function () use ($customer, $itinerary, $pickUp, $return, $vehicle, $addOns, $days, $subtotal): string {
        Db::exec(
            'INSERT INTO contact_info (first_name, last_name, driver_license, hotel, country_or_region, street,
                town_or_city, state_or_county, phone, email) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array_values($customer)
        );
        $contactId = Db::insertId();
        do {
            $key = order_key();
        } while (Db::value('SELECT id FROM order_requests WHERE `key` = ?', [$key]) !== null);
        Db::exec(
            'INSERT INTO order_requests (`key`, pick_up, drop_off, pick_up_location, drop_off_location, confirmed,
                contact_info_id, sub_total, car_id, days) VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?)',
            [
                $key, $pickUp, $return,
                $itinerary['pickUpLocation'], $itinerary['returnLocation'], $contactId, $subtotal, (int) $vehicle['id'], $days,
            ]
        );
        $orderId = Db::insertId();
        foreach (array_keys($addOns) as $addOnId) {
            Db::exec('INSERT INTO order_request_add_ons (order_request_id, add_on_id) VALUES (?, ?)', [$orderId, $addOnId]);
        }
        return $key;
    });

    $order = Db::one('SELECT * FROM order_requests WHERE `key` = ?', [$key]);
    $email = [
        'order' => $order,
        'customer' => $customer,
        'vehicle' => $vehicle,
        'addOns' => $addOns,
        'itinerary' => $itinerary,
        'days' => $days,
        'vehicleSubtotal' => $vehicleSubtotal,
        'subtotal' => $subtotal,
        'link' => url('/confirmation?key=' . rawurlencode($key)),
    ];
    $subject = 'Car Rental Request at ' . Config::get('app.name');
    Mail::send((string) $customer['email'], $subject, View::render(BASE_PATH . '/app/partials/emails/booking.php', $email + ['forOffice' => false]));
    $office = notify_addresses('bookings');
    if ($office !== []) {
        Mail::send($office, $subject, View::render(BASE_PATH . '/app/partials/emails/booking.php', $email + ['forOffice' => true]), replyTo: (string) $customer['email']);
    }
    return [$key, null];
}

/** 24 random letters and digits: the order's private link. */
function order_key(int $length = 24): string
{
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $key = '';
    for ($i = 0; $i < $length; $i++) {
        $key .= $characters[random_int(0, strlen($characters) - 1)];
    }
    return $key;
}

/** @return array{order: array, vehicle: array, addOns: list<array>, contact: array}|null */
function order_by_key(string $key): ?array
{
    if ($key === '' || strlen($key) > 100) {
        return null;
    }
    $order = Db::one('SELECT * FROM order_requests WHERE `key` = ?', [$key]);
    if ($order === null) {
        return null;
    }
    return [
        'order' => $order,
        'vehicle' => vehicle_find((int) $order['car_id']) ?? [],
        'addOns' => Db::all(
            'SELECT a.* FROM order_request_add_ons o JOIN add_ons a ON a.id = o.add_on_id WHERE o.order_request_id = ? ORDER BY o.id',
            [(int) $order['id']]
        ),
        'contact' => Db::one('SELECT * FROM contact_info WHERE id = ?', [(int) $order['contact_info_id']]) ?? [],
    ];
}

/** Addresses from config notify.<which> (comma-separated in .env). @return list<string> */
function notify_addresses(string $which): array
{
    $list = array_map('trim', explode(',', (string) Config::get('notify.' . $which, '')));
    return array_values(array_filter($list, [Mail::class, 'isEmail']));
}

// ---------------------------------------------------------------------------------------------------------
// Contact form

/** Returns null when sent, or an error message. */
function contact_send(array $data): ?string
{
    $field = static fn (string $k, int $max): string => is_scalar($data[$k] ?? null) ? mb_substr(trim((string) $data[$k]), 0, $max) : '';
    $name = $field('name', 100);
    $email = $field('email', 100);
    $message = $field('message', 5000);
    if ($name === '' || $message === '' || !Mail::isEmail($email)) {
        return 'Please fill in your name, a valid email address and your message.';
    }
    $to = notify_addresses('contact');
    if ($to === []) {
        error_log('Contact form: CONTACT_EMAIL is not set');
        return 'Sorry, the message could not be sent. Please call or email us instead.';
    }
    $site = (string) Config::get('app.name');
    $html = View::render(BASE_PATH . '/app/partials/emails/contact.php', compact('site', 'name', 'email', 'message'));
    return Mail::send($to, "Someone Has Contacted You From $site Website", $html, replyTo: $email)
        ? null
        : 'Sorry, the message could not be sent. Please call or email us instead.';
}
