<?php

declare(strict_types=1);

use Core\Db;

/*
 * Vehicles, their multi-day discounts and the booking add-ons.
 */

/** URL of a vehicle's photo (public/uploads/vehicles/700/<image>). */
function vehicle_image_url(array $vehicle): string
{
    $image = (string) ($vehicle['image'] ?? '');
    return $image === '' ? asset('img/logo.avif') : upload('vehicles/700/' . $image);
}

/** Vehicles shown on the home page, in their landing order, with discount_days when they have a discount. */
function vehicles_for_landing(): array
{
    $vehicles = [];
    foreach (Db::all('SELECT * FROM vehicles WHERE showing = 1 AND landing_order IS NOT NULL ORDER BY landing_order ASC') as $row) {
        $vehicles[(int) $row['id']] = $row;
    }
    foreach (Db::all('SELECT vehicle_id, days FROM vehicle_discounts') as $row) {
        if (isset($vehicles[(int) $row['vehicle_id']])) {
            $vehicles[(int) $row['vehicle_id']]['discount_days'] = $row['days'];
        }
    }
    return array_values($vehicles);
}

/** Vehicles customers can book, cheapest first. */
function vehicles_bookable(): array
{
    return Db::all('SELECT * FROM vehicles WHERE showing = 1 ORDER BY base_price_USD, name ASC');
}

function vehicle_find(int $id): ?array
{
    return Db::one('SELECT * FROM vehicles WHERE id = ?', [$id]);
}

/** A vehicle customers may book (ticked "Bookable" in the admin), or null. */
function vehicle_find_bookable(int $id): ?array
{
    return Db::one('SELECT * FROM vehicles WHERE id = ? AND showing = 1', [$id]);
}

/** The best discount for renting this vehicle for $days days, or null. */
function vehicle_discount(int $vehicleId, int $days): ?array
{
    return Db::one(
        'SELECT * FROM vehicle_discounts WHERE vehicle_id = ? AND days <= ? ORDER BY days DESC LIMIT 1',
        [$vehicleId, $days]
    );
}

function add_ons_all(): array
{
    return Db::all('SELECT * FROM add_ons ORDER BY id');
}

function add_on_find(int $id): ?array
{
    return Db::one('SELECT * FROM add_ons WHERE id = ?', [$id]);
}

/**
 * Collision insurance costs a different amount per vehicle: list each daily rate with the vehicles it applies to.
 * @return list<array{rate: string, vehicles: string}>
 */
function insurance_rates(array $vehicles): array
{
    $rates = [];
    foreach ($vehicles as $vehicle) {
        $key = 'USD$' . $vehicle['insurance'] . '/day';
        $rates[$key] = isset($rates[$key]) ? $rates[$key] . ' / ' . $vehicle['name'] : $vehicle['name'];
    }
    $list = [];
    foreach ($rates as $rate => $names) {
        $list[] = ['rate' => $rate, 'vehicles' => $names];
    }
    return $list;
}
