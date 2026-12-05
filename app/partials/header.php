<?php
/*
 * Page header: <head>, logo and the menu. Each page sets before including this file:
 *   $page         short name: index, about, reservation, confirmation, contact, faq (also the <body> id)
 *   $title        the <title>
 *   $description  meta description (optional)
 *   $path         this page's URL, for the canonical tag
 *   $styles       extra stylesheets in public/assets/css/ (optional), e.g. ['faq']
 *   $structuredData  schema.org blocks (optional)
 */
$company = (string) Core\Config::get('app.name');
$description = $description ?? "$company offers affordable, well-maintained vehicles. Enjoy online booking and exceptional customer service. Rent a car in Antigua today!";
$styles = $styles ?? [];
$structuredData = $structuredData ?? [];
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">

    <!-- SEO BEGIN -->
    <meta name="keywords" content="antigua car rental, affordable car rentals, car hire, vehicle rental, antigua rent a car, rent a car, car rental near me, airport car rental, luxury car hire, cheap car rental, car booking, st. john's, online car rental, city car rental, car rental services, weekend car rental, business car hire, caribbean rentals, antigua, antigua and barbuda, antigua rentals">
    <meta name="description" content="<?= e($description) ?>">
    <meta property="og:title" content="<?= e($company) ?>">
    <meta property="og:description" content="<?= e($description) ?>">
    <meta property="og:type" content="Website">
    <meta property="og:image" content="<?= e(url('/assets/img/logo.avif')) ?>">
    <meta property="og:url" content="<?= e(url($path)) ?>">
    <link rel="canonical" href="<?= e(url($path)) ?>" />
    <!-- SEO END -->

    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(asset('img/favicon/apple-touch-icon.png')) ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(asset('img/favicon/favicon-32x32.png')) ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= e(asset('img/favicon/favicon-16x16.png')) ?>">
    <link rel="manifest" href="<?= e(asset('img/favicon/site.webmanifest')) ?>">
    <title><?= e($title) ?></title>
    <link type="text/css" rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<?php foreach ($styles as $style) { ?>
    <link type="text/css" rel="stylesheet" href="<?= e(asset('css/' . $style . '.css')) ?>">
<?php } ?>
<?php foreach ($structuredData as $data) { ?>
    <script type="application/ld+json"><?= json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php } ?>
    <script src="<?= e(asset('js/site.js')) ?>" defer></script>
</head>

<body id="<?= e($page) ?>-page">

    <div class="overlay"></div>

    <header>
        <div class="inner">

            <a href="/">
                <img src="<?= e(asset('img/logo.avif')) ?>" alt="Website logo">
            </a>

            <nav>
                <a href="/">Home</a>
                <a href="/reservation">Book Now</a>
                <a href="/about">About</a>
                <a href="/faq">FAQ</a>
                <a href="/contact">Contact</a>
            </nav>

            <div id="hamburger-button">
                <div id="hamburger-icon">
                    <div class="hamburger-line"></div>
                    <div class="hamburger-line"></div>
                    <div class="hamburger-line"></div>
                </div>
            </div>

            <div id="hamburger-nav">
                <svg id="close-hamburger" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-x">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
                <nav>
                    <a href="/">Home</a>
                    <a href="/reservation">Book Now</a>
                    <a href="/about">About</a>
                    <a href="/faq">FAQ</a>
                    <a href="/contact">Contact</a>
                </nav>
            </div>

        </div>
    </header>
