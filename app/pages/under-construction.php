<?php
/** Shown instead of the site while it is being rebuilt (not linked from anywhere). */
$company = (string) Core\Config::get('app.name');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($company) ?></title>
    <link type="text/css" rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
    <link type="text/css" rel="stylesheet" href="<?= e(asset('css/under-construction.css')) ?>">
</head>

<body>
    <div id="main-container">
        <img src="<?= e(asset('img/misc/hardhat.avif')) ?>" alt="Hardhat">
        <h1>Under Construction</h1>
        <p>The site is getting an upgrade! We should be finished soon, but in case you have any inquiries, please feel free to us a call at <a href="tel:+1 (268) 786-7449">+1 (268) 786-7449</a> or send us an email at <a href="mailto:shaquanoneil99@gmail.com">shaquanoneil99@gmail.com</a></p>
    </div>
</body>

</html>