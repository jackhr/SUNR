<?php

declare(strict_types=1);

use Core\Audit;
use Core\Db;
use Core\Request;
use Core\Response;

/*
 * Booking add-ons (driving permit, extra driver, child seat…). Not deleted: removing one would also remove it
 * from past bookings. "Collision Insurance" is special (charged per day at each vehicle's insurance rate), so
 * its name cannot be changed here.
 */

function admin_add_ons(Request $request): Response
{
    return admin_render('add-ons/index', ['addOns' => add_ons_all()], 'Add-ons');
}

function admin_add_on_new(Request $request): Response
{
    $blank = ['id' => null, 'name' => '', 'abbr' => '', 'cost' => '0.00', 'fixed_price' => 1, 'description' => ''];
    return admin_render('add-ons/edit', ['addOn' => $blank], 'New add-on');
}

/** @param array<string, string> $params */
function admin_add_on_edit(Request $request, array $params): Response
{
    $addOn = add_on_find((int) $params['id']);
    return $addOn === null
        ? admin_back('/admin/add-ons', 'That add-on no longer exists.', 'error')
        : admin_render('add-ons/edit', ['addOn' => $addOn], $addOn['name']);
}

function admin_add_on_create(Request $request): Response
{
    [$fields, $error] = admin_add_on_fields($request, null);
    if ($error !== null) {
        return admin_back('/admin/add-ons/new', $error, 'error');
    }
    Db::exec(
        'INSERT INTO add_ons (name, abbr, cost, fixed_price, description) VALUES (?, ?, ?, ?, ?)',
        [$fields['name'], $fields['abbr'], $fields['cost'], $fields['fixed_price'], $fields['description']]
    );
    $id = Db::insertId();
    Audit::log('add_on_added', 'add_on', $id, ['name' => $fields['name']]);
    return admin_back('/admin/add-ons', 'Added ' . $fields['name'] . '.');
}

/** @param array<string, string> $params */
function admin_add_on_update(Request $request, array $params): Response
{
    $addOn = add_on_find((int) $params['id']);
    if ($addOn === null) {
        return admin_back('/admin/add-ons', 'That add-on no longer exists.', 'error');
    }
    [$fields, $error] = admin_add_on_fields($request, $addOn);
    if ($error !== null) {
        return admin_back('/admin/add-ons/' . $addOn['id'], $error, 'error');
    }
    Db::exec(
        'UPDATE add_ons SET name = ?, abbr = ?, cost = ?, fixed_price = ?, description = ? WHERE id = ?',
        [$fields['name'], $fields['abbr'], $fields['cost'], $fields['fixed_price'], $fields['description'], (int) $addOn['id']]
    );
    $changes = admin_changes($addOn, $fields, ['name' => 'Name', 'abbr' => 'Short name', 'cost' => 'Price (US$)', 'description' => 'Description']);
    if ($changes !== []) {
        Audit::log('add_on_updated', 'add_on', (int) $addOn['id'], ['name' => $fields['name'], 'changes' => $changes]);
    }
    return admin_back('/admin/add-ons', 'Saved ' . $fields['name'] . '.');
}

/** @return array{0: ?array<string, mixed>, 1: ?string} */
function admin_add_on_fields(Request $request, ?array $current): array
{
    $isInsurance = $current !== null && is_collision_insurance($current);
    $name = $isInsurance ? $current['name'] : $request->input('name');
    $abbr = $request->input('abbr');
    $cost = $request->input('cost');
    $description = $request->input('description');
    if ($name === '' || mb_strlen($name) > 100) {
        return [null, 'Please enter a name (up to 100 characters).'];
    }
    if (!$isInsurance && is_collision_insurance(['name' => $name])) {
        return [null, 'There is already a Collision Insurance add-on.'];
    }
    if ($abbr === '' || mb_strlen($abbr) > 100) {
        return [null, 'Please enter a short name for the booking steps (up to 100 characters).'];
    }
    if ($description === '') {
        return [null, 'Please enter a description.'];
    }
    if ($isInsurance) {
        $costValue = null;          // charged at each vehicle's insurance rate instead
    } elseif (is_numeric($cost) && $cost >= 0 && $cost < 100000) {
        $costValue = round((float) $cost, 2);
    } else {
        return [null, 'Price must be a number (0 for free).'];
    }
    return [[
        'name' => $name,
        'abbr' => $abbr,
        'cost' => $costValue,
        'fixed_price' => $isInsurance ? 0 : 1,   // only collision insurance is charged per day
        'description' => $description,
    ], null];
}
