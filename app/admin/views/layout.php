<?php
/** @var string $title @var string $content @var array|null $user @var list<array{type:string,message:string}> $flash @var string $siteName */
// The Sun Reef Rentals admin layout and menu. Add a link here for each screen in app/admin/routes.php.
$path = rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$current = static fn (string $href): string => ($path === $href || str_starts_with($path, $href . '/')) ? 'current' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · <?= e($siteName) ?> admin</title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/favicon/favicon-32x32.png')) ?>">
    <link rel="stylesheet" href="<?= e(admin_asset('admin.css')) ?>">
    <script src="<?= e(admin_asset('admin.js')) ?>" defer></script>
</head>
<body>
<header class="admin-header">
    <a class="admin-brand" href="/admin">
        <img src="<?= e(asset('img/logo.avif')) ?>" alt="<?= e($siteName) ?>">
        <span>Admin</span>
    </a>
    <?php if ($user !== null): ?>
        <nav class="admin-nav">
            <a href="/admin/bookings" class="<?= $current('/admin/bookings') ?>">Bookings</a>
            <a href="/admin/vehicles" class="<?= $current('/admin/vehicles') ?>">Vehicles</a>
            <a href="/admin/add-ons" class="<?= $current('/admin/add-ons') ?>">Add-ons</a>
            <span class="nav-gap"></span>
            <a href="/admin/users" class="<?= $current('/admin/users') ?>">Admin users</a>
            <a href="/admin/audit" class="<?= $current('/admin/audit') ?>">Audit log</a>
            <a href="/admin/password" class="<?= $current('/admin/password') ?>">Password</a>
            <a href="/" target="_blank">View site ↗</a>
            <form method="post" action="/admin/logout" class="inline">
                <?= csrf_field() ?>
                <button type="submit" class="link">Log out (<?= e($user['name']) ?>)</button>
            </form>
        </nav>
    <?php endif; ?>
</header>
<main class="admin-main">
    <?php foreach ($flash as $message): ?>
        <p class="flash flash-<?= e($message['type']) ?>"><?= e($message['message']) ?></p>
    <?php endforeach; ?>
    <?= $content /* already-escaped HTML from the screen's own template */ ?>
</main>
</body>
</html>
