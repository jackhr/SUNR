<?php
$company = (string) Core\Config::get('app.name');
$page = "not-found";
$path = "/";
$title = "Page not found | $company";
include __DIR__ . '/../partials/header.php';
?>

<section class="general-header">
    <h1>Page not found</h1>
</section>

<section id="key-submit-section">
    <div class="inner">
        <h2>Sorry, that page does not exist.</h2>
        <p><a href="/">Go to the home page</a> or <a href="/reservation">book a car</a>.</p>
    </div>
</section>

<?php include __DIR__ . '/../partials/footer.php'; ?>
