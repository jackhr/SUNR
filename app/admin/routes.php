<?php

declare(strict_types=1);

use Core\Admin\AdminRoutes;

/*
 * Every URL of the Sun Reef Rentals admin portal at /admin. Each route registered on $admin requires a logged-in admin
 * and a valid CSRF token on POST (core enforces both); only routes marked public: true skip the login check.
 * Handlers: app/admin/<topic>.php. Views: app/admin/views/. Menu: views/layout.php.
 */

require __DIR__ . '/admin.php';
require __DIR__ . '/account.php';
require __DIR__ . '/bookings.php';
require __DIR__ . '/vehicles.php';
require __DIR__ . '/add-ons.php';

return static function (AdminRoutes $admin): void {
    // Account screens (keep these on every site).
    $admin->get('/login', 'admin_login_form', public: true);
    $admin->post('/login', 'admin_login', public: true);
    $admin->post('/logout', 'admin_logout');
    $admin->get('', 'admin_home');
    $admin->get('/password', 'admin_password_form');
    $admin->post('/password', 'admin_password');
    $admin->get('/users', 'admin_users');
    $admin->post('/users', 'admin_user_add');
    $admin->post('/users/{id}/delete', 'admin_user_delete');
    $admin->get('/audit', 'admin_audit');

    // Booking requests.
    $admin->get('/bookings', 'admin_bookings');
    $admin->get('/bookings/{id}', 'admin_booking');
    $admin->post('/bookings/{id}/confirm', 'admin_booking_confirm');

    // Vehicles, their photos and multi-day discounts.
    $admin->get('/vehicles', 'admin_vehicles');
    $admin->post('/home-page/order', 'admin_home_page_order');
    $admin->post('/home-page/sort', 'admin_home_page_sort');
    $admin->post('/home-page/add', 'admin_home_page_add');
    $admin->post('/home-page/{id}/remove', 'admin_home_page_remove');
    $admin->get('/vehicles/new', 'admin_vehicle_new');
    $admin->post('/vehicles', 'admin_vehicle_create');
    $admin->get('/vehicles/{id}', 'admin_vehicle_edit');
    $admin->post('/vehicles/{id}', 'admin_vehicle_update');
    $admin->post('/vehicles/{id}/discounts', 'admin_vehicle_discount_add');
    $admin->post('/vehicles/{id}/discounts/{discountId}', 'admin_vehicle_discount_update');
    $admin->post('/vehicles/{id}/discounts/{discountId}/delete', 'admin_vehicle_discount_delete');

    // Booking add-ons.
    $admin->get('/add-ons', 'admin_add_ons');
    $admin->get('/add-ons/new', 'admin_add_on_new');
    $admin->post('/add-ons', 'admin_add_on_create');
    $admin->get('/add-ons/{id}', 'admin_add_on_edit');
    $admin->post('/add-ons/{id}', 'admin_add_on_update');
};
