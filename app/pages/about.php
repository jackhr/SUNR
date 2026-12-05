<?php

$company = (string) Core\Config::get('app.name');

$title = "About $company: Your Trusted Partner for Island Adventures";
$page = "about";
$path = "/about";
$styles = ["about"];
$description = "Learn about $company. We offer quality vehicles and reliable rentals for a convenient stay. Learn our history and commitment to customer satisfaction.";
$structuredData = [
    [
        "@context" => "https://schema.org",
        "@type" => "AboutPage",
        "name" => "$company | About",
        "description" => $description,
        "url" => url('/about'),
        "publisher" => [
            "@type" => "Organization",
            "name" => $company,
            "logo" => url('/assets/img/logo.avif'),
            "url" => url('/')
        ]
    ]
];

include __DIR__ . '/../partials/header.php';

?>

<section class="general-header">
    <h1>About</h1>
</section>

<section id="about-section">
    <div class="inner">
        <div class="about-panel">
            <img src="<?= e(asset('img/misc/smiley-couple-traveling-by-car.jpg')) ?>" alt="Smiling couple traveling by car.">
            <div>
                <h2>WELCOME TO <?= e($company) ?></h2>
                <p><?= e($company) ?> has been servicing the transport industry in Antigua for years and we are dedicated to growing our company as the tourism sector and economy of Antigua & Barbuda expands.</p>
                <p>Whether you’re a new visitor to our islands or a national returning for a family gathering, we welcome all. <?= e($company) ?> is here to provide quality transportation services customized to your specific needs.</p>
                <em>— Shaquan, Owner of <?= e($company) ?></em>
            </div>
        </div>

        <div class="about-panel">
            <img src="<?= e(asset('img/misc/scenic-view-sea-against-clear-sky.jpg')) ?>" alt="Scenic view sea against clear sky.">
            <div>
                <h2>WELCOME TO ANTIGUA</h2>
                <p>Antigua has so much to offer our visitors. We at <?= e($company) ?> want to make your visit one of discovery and exploration. Please don’t hesitate to ask us for guidance – we will do our best to point you in the right direction.</p>
                <ul>
                    <li>365 Beaches to explore</li>
                    <li>World Renowned Nelson’s Dockyard National Park</li>
                    <li>Fig Tree Drive & The Rainforest</li>
                    <li>Nightlife & Entertainment</li>
                    <li>So much more…</li>
                </ul>
            </div>
        </div>
    </div>
</section>


<?php include __DIR__ . '/../partials/footer.php'; ?>