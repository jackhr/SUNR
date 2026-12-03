<?php
/**
 * Confirmation page: /confirmation?key=<order key> shows one order request; without a key, a form to look one up.
 * @var string|null $key @var array|null $found from order_by_key() (app/routes.php)
 */
$company = (string) Core\Config::get('app.name');
$page = "confirmation";
$path = "/confirmation";
$styles = ["confirmation", "reservation"];
$title = "$company | Confirmation";
$description = "Thank you for choosing $company. Your order has been requested. Review your order details, including vehicle, add-ons, and estimated total.";
$structuredData = [
    [
        "@context" => "https://schema.org",
        "@type" => "WebPage",
        "name" => $company,
        "description" => $description,
        "url" => url('/'),
        "publisher" => [
            "@type" => "Organization",
            "name" => $company,
            "logo" => url('/assets/img/logo.avif')
        ]
    ],
    [
        "@context" => "https://schema.org",
        "@type" => "LocalBusiness",
        "name" => $company,
        "description" => "Rent affordable and well-maintained cars in Antigua and Barbuda.",
        "image" => url('/assets/img/logo.avif'),
        "url" => url('/'),
        "address" => [
            "@type" => "PostalAddress",
            "streetAddress" => "Herbert's road",
            "addressLocality" => "Piggots",
            "addressRegion" => "Antigua",
            "postalCode" => "",
            "addressCountry" => "AG"
        ],
        "telephone" => "+1-268-786-7449",
        "contactPoint" => [
            "@type" => "ContactPoint",
            "telephone" => "+1-268-786-7449",
            "contactType" => "Customer Service",
            "availableLanguage" => "English"
        ],
        "openingHours" => "Mo-Su 08:00-18:00"
    ]
];


if ($found !== null) {
    ['order' => $order, 'vehicle' => $vehicle, 'addOns' => $addOns, 'contact' => $contact] = $found;
    $summary = summary_for_order($order, $vehicle, $addOns);

    $structuredData[] = [
        "@context" => "https://schema.org",
        "@type" => "Order",
        "orderNumber" => $order['id'],
        "orderStatus" => $order['confirmed'] ? "https://schema.org/OrderPickupAvailable" : "https://schema.org/OrderProcessing",
        "orderDate" => $order['created_at'],
        "acceptedOffer" => [
            "@type" => "Offer",
            "name" => "Car rental for {$order['days']} days",
            "description" => "{$vehicle['type']} with room for {$vehicle['people']} people for {$order['days']} days",
            "priceCurrency" => "USD",
            "price" => $order['sub_total'],
            "itemOffered" => [
                "@type" => "Product",
                "name" => $vehicle['name'],
                "description" => "{$vehicle['type']} with room for {$vehicle['people']}",
                "image" => url(vehicle_image_url($vehicle)),
                "brand" => [
                    "@type" => "Brand",
                    "name" => explode(" ", $vehicle['name'])[0]
                ],
                "offers" => [
                    "@type" => "Offer",
                    "priceCurrency" => "USD",
                    "price" => $vehicle['base_price_USD'],
                    "eligibleQuantity" => [
                        "@type" => "QuantitativeValue",
                        "value" => $order['days'],
                        "unitCode" => "DAY"
                    ],
                    "itemOffered" => [
                        "@type" => "Product",
                        "name" => $vehicle['name']
                    ],
                    "additionalProperty" => [
                        [
                            "@type" => "PropertyValue",
                            "name" => "Transmission",
                            "value" => $vehicle['manual'] == "1" ? "Manual" : "Automatic"
                        ],
                        [
                            "@type" => "PropertyValue",
                            "name" => "Air Conditioning",
                            "value" => $vehicle['ac'] == "1" ? "Yes" : "No"
                        ],
                        [
                            "@type" => "PropertyValue",
                            "name" => "4WD",
                            "value" => $vehicle['4wd'] == "1" ? "Yes" : "No"
                        ],
                        [
                            "@type" => "PropertyValue",
                            "name" => "Seats",
                            "value" => $vehicle['people']
                        ],
                        [
                            "@type" => "PropertyValue",
                            "name" => "Doors",
                            "value" => $vehicle['doors']
                        ]
                    ]
                ]
            ],
            "addOn" => [
                "@type" => "Offer",
                "name" => "Add-ons",
                "itemOffered" => []
            ]
        ],
        "customer" => [
            "@type" => "Person",
            "name" => $contact['first_name'] . " " . $contact['last_name'],
            "email" => $contact['email'],
            "telephone" => $contact['phone'],
            "address" => [
                "@type" => "PostalAddress",
                "streetAddress" => $contact['street'],
                "addressLocality" => $contact['town_or_city'],
                "addressRegion" => $contact['state_or_county'],
                "addressCountry" => $contact['country_or_region']
            ]
        ]
    ];

    // Adding Add-ons as part of the order
    foreach ($addOns as $add_on) {
        $structuredData[count($structuredData) - 1]['acceptedOffer']['addOn']['itemOffered'][] = [
            "@type" => "Service",
            "name" => $add_on['name'],
            "description" => $add_on['description'],
            "offers" => [
                "@type" => "Offer",
                "price" => $add_on['cost'],
                "priceCurrency" => "USD",
                "availability" => "https://schema.org/InStock"
            ],
            "additionalProperty" => [
                [
                    "@type" => "PropertyValue",
                    "name" => "Fixed Price",
                    "value" => $add_on['fixed_price'] == "1" ? "Yes" : "No"
                ]
            ]
        ];
    }
}

include __DIR__ . '/../partials/header.php';
?>

<section class="general-header">
    <h1>Order Requested</h1>
</section>

<?php if ($found !== null) { ?>
    <section id="confirmation-section">
        <div class="inner">
            <h2>Thank you! Your order has been requested.</h2>

            <div class="reservation-flow-container">
                <?php include __DIR__ . '/../partials/reservation-summary.php'; ?>
                <div class="right">
                    <div class="order-header">
                        <span>Order Number:</span>
                        <span><?= e($order['id']) ?></span>
                    </div>

                    <h6>Summary</h6>

                    <div id="order-summary">
                        <div class="order-summary-item itinerary">
                            <div class="left">
                                <h6>Pick Up</h6>
                                <p><?= e(date('F d, Y h:i A', strtotime($order['pick_up']))) ?></p>
                            </div>
                            <div class="right">
                                <h6>Drop Off</h6>
                                <p><?= e(date('F d, Y h:i A', strtotime($order['drop_off']))) ?></p>
                            </div>
                        </div>
                        <div class="order-summary-item vehicle">
                            <div class="left">
                                <h6>Vehicle Type</h6>
                                <p><?= e($vehicle['name'] . ' ' . $vehicle['type']) ?></p>
                            </div>
                            <div class="right">
                                <h6>Add-ons</h6>
                                <p><?php foreach ($addOns as $i => $addOn) { ?><span><?= $i > 0 ? ', ' : '' ?><?= e($addOn['name']) ?></span><?php } ?></p>
                            </div>
                        </div>
                        <div class="order-summary-item contact-info">
                            <div class="left">
                                <h6>Your Information</h6>
                                <p>
                                    <?= e($contact['first_name'] . ' ' . $contact['last_name']) ?><br>
                                    <?= e($contact['street']) ?><br>
                                    <?= e($contact['town_or_city'] . ', ' . $contact['state_or_county']) ?><br>
                                    <?= e($contact['country_or_region']) ?><br>
                                    <?= e($contact['phone']) ?><br>
                                    <?= e($contact['email']) ?><br>
                                </p>
                            </div>
                            <div class="right">
                                <h6>Payment Information</h6>
                                <p>Estimated Total - <?= e($summary['total']) ?></p>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </section>
<?php } ?>

<section id="key-submit-section">
    <div class="inner">
        <?php if ($key === null) { ?>
            <h2>Find Your Reservation</h2>
        <?php } else { ?>
            <?php if ($found === null) { ?>
                <h2>No rservation found with key <span>"<?= e($key) ?>"</span></h2>
            <?php } ?>
            <h2>Find A Different Reservation</h2>
        <?php } ?>
        <form id="confirmation-key-form" method="get">
            <div class="input-container">
                <label for="key">Confirmation Key</label>
                <input type="text" name="key" placeholder="example-key-123">
            </div>
            <button type="submit">Submit</button>
        </form>
    </div>
</section>

<?php include __DIR__ . '/../partials/footer.php'; ?>