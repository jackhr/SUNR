<?php

declare(strict_types=1);

// Loads core (autoloader, .env, config/config.php, error handling) and this site's data functions.
require dirname(__DIR__) . '/core/bootstrap.php';
require __DIR__ . '/data/vehicles.php';
require __DIR__ . '/data/reservations.php';
require __DIR__ . '/data/requests.php';
