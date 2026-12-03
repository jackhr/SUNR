<?php
/**
 * Booking request email, sent to the customer and (with $forOffice) to the office.
 * @var array $order @var array $customer @var array $vehicle @var array $addOns @var array $itinerary
 * @var int $days @var int $vehicleSubtotal @var int $subtotal @var string $link @var bool $forOffice
 */
$font = 'font-family:"Helvetica Neue",Helvetica,Roboto,Arial,sans-serif;';
$cell = $font . 'color:#636363;border:1px solid #e5e5e5;padding:12px;text-align:left;vertical-align:middle;';
$head = $font . 'color:#636363;border:1px solid #e5e5e5;vertical-align:middle;padding:12px;text-align:left';
$h2 = 'color:#d4a32a;display:block;' . $font . 'font-size:18px;font-weight:bold;line-height:130%;text-align:left';
$created = strtotime((string) $order['created_at']) ?: time();
$name = $customer['first_name'] . ' ' . $customer['last_name'];
$rows = [
    'Hotel' => null,
    'Pickup date' => $itinerary['pickUpDate']['altValue'],
    'Pickup location' => $itinerary['pickUpLocation'],
    'Return date' => $itinerary['returnDate']['altValue'],
    'Return location' => $itinerary['returnLocation'],
];
?>
<div style="background-color:#f7f7f7;margin:0;padding:70px 0;width:100%">
    <table border="0" cellpadding="0" cellspacing="0" width="600" style="background-color:#ffffff;border:1px solid #dedede;border-radius:3px;margin: auto;">
        <tbody>
            <tr>
                <td align="center" valign="top">
                    <table border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color:#d4a32a;color:#ffffff;border-bottom:0;font-weight:bold;line-height:100%;vertical-align:middle;<?= $font ?>border-radius:3px 3px 0 0">
                        <tbody>
                            <tr>
                                <td style="padding:36px 48px;display:block">
                                    <h1 style="<?= $font ?>font-size:30px;font-weight:300;line-height:150%;margin:0;text-align:center;color:#ffffff;background-color:inherit">Thank you for your rental request</h1>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
            <tr>
                <td align="center" valign="top">
                    <table border="0" cellpadding="0" cellspacing="0" width="600">
                        <tbody>
                            <tr>
                                <td valign="top" style="background-color:#ffffff">
                                    <table border="0" cellpadding="20" cellspacing="0" width="100%">
                                        <tbody>
                                            <tr>
                                                <td valign="top" style="padding:48px 48px 32px">
                                                    <div style="color:#636363;<?= $font ?>font-size:14px;line-height:150%;text-align:left">
<?php if ($forOffice) { ?>
                                                        <p style="margin:0 0 16px">Hi Shaquan,</p>
                                                        <p style="margin:0 0 16px">Just to let you know, <?= e($name) ?> has just put in an order request.</p>
                                                        <p style="margin:0 0 16px">The client's email address is <?= e($customer['email']) ?></p>
                                                        <p style="margin:0 0 16px">Below are the details of the order:</p>
<?php } else { ?>
                                                        <p style="margin:0 0 16px">Hi <?= e($name) ?>,</p>
                                                        <p style="margin:0 0 16px">Just to let you know - we've received your order #<?= e($order['id']) ?>, and it is now being processed.</p>
                                                        <p style="margin:0 0 16px">Pay with cash or card when you pick-up your vehicle.</p>
<?php } ?>
                                                        <h2 style="<?= $h2 ?>;margin:0 0 18px">Order #<?= e($order['id']) ?> (<time datetime="<?= e(gmdate('Y-m-d\TH:i:s\+00:00', $created)) ?>"><?= e(date('F d, Y', $created)) ?></time>)</h2>
                                                        <table cellspacing="0" cellpadding="6" border="1" style="color:#636363;border:1px solid #e5e5e5;vertical-align:middle;width:100%;<?= $font ?>">
                                                            <thead>
                                                                <tr>
                                                                    <th scope="col" style="<?= $head ?>">Product</th>
                                                                    <th scope="col" style="<?= $head ?>">Quantity</th>
                                                                    <th scope="col" style="<?= $head ?>">Price</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <tr>
                                                                    <td style="<?= $cell ?>word-wrap:break-word"><?= e($vehicle['name']) ?></td>
                                                                    <td style="<?= $cell ?>"><?= e($days) ?> days</td>
                                                                    <td style="<?= $cell ?>"><span>USD<span>$</span><?= e($vehicleSubtotal) ?></span></td>
                                                                </tr>
<?php foreach ($addOns as $addOn) { ?>
                                                                <tr>
                                                                    <td style="<?= $cell ?>word-wrap:break-word"><?= e($addOn['name']) ?></td>
                                                                    <td style="<?= $cell ?>"><?= e((string) $addOn['fixed_price'] !== '1' ? $days : 1) ?></td>
                                                                    <td style="<?= $cell ?>"><span>USD<span>$</span><?= e(add_on_total($addOn, $days, $vehicle)) ?></span></td>
                                                                </tr>
<?php } ?>
                                                            </tbody>
                                                            <tfoot>
<?php foreach ($rows as $label => $value) { ?>
                                                                <tr>
                                                                    <th scope="row" colspan="2" style="<?= $head ?>"><?= e($label) ?></th>
                                                                    <td style="<?= $head ?>"><?php if ($label === 'Hotel') { ?><?= $customer['hotel'] === null ? '<i>Not provided</i>' : e($customer['hotel']) ?><?php } else { ?><?= e($value) ?><?php } ?></td>
                                                                </tr>
<?php } ?>
                                                                <tr>
                                                                    <th scope="row" colspan="2" style="<?= $head ?>;border-top-width:4px">Subtotal</th>
                                                                    <td style="<?= $head ?>;border-top-width:4px"><span>USD<span>$</span><?= e($subtotal) ?></span></td>
                                                                </tr>
                                                                <tr>
                                                                    <th scope="row" colspan="2" style="<?= $head ?>">Payment method</th>
                                                                    <td style="<?= $head ?>">Pay at Pickup</td>
                                                                </tr>
                                                                <tr>
                                                                    <th scope="row" colspan="2" style="<?= $head ?>">Total</th>
                                                                    <td style="<?= $head ?>"><span>USD<span>$</span><?= e($subtotal) ?></span></td>
                                                                </tr>
                                                            </tfoot>
                                                        </table>
                                                        <table cellspacing="0" cellpadding="0" border="0" style="width:100%;vertical-align:top;padding:0">
                                                            <tbody>
                                                                <tr>
                                                                    <td valign="top" width="50%" style="text-align:left;<?= $font ?>border:0;padding:0">
                                                                        <h2 style="<?= $h2 ?>;margin:18px 0">Billing address</h2>
                                                                        <address style="<?= $font ?>padding:12px;color:#636363;border:1px solid #e5e5e5"><?= e($name) ?><br><?= e($customer['street']) ?><br><?= e($customer['town_or_city']) ?>, <?= e($customer['state_or_county']) ?><br><?= e($customer['country_or_region']) ?><br><a href="tel:<?= e($customer['phone']) ?>" style="color:#d4a32a;font-weight:normal;text-decoration:underline" target="_blank"><?= e($customer['phone']) ?></a><br><a href="mailto:<?= e($customer['email']) ?>" target="_blank"><?= e($customer['email']) ?></a></address>
                                                                    </td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                        <h2 style="text-align: center;margin: 40px auto 0;">Click below to view your full reservation!</h2>
                                                        <a href="<?= e($link) ?>" style="width: max-content;padding: 12px;margin: 40px auto;font-weight: 800;font-size: 18px;letter-spacing: 0.5px;border: solid 1px #d4a32a;border-radius: 6px;display: block;color: black !important;text-decoration: none !important;box-shadow: 0 0 10px 1px #d4a32a50;"><?= e($order['key']) ?></a>
                                                        <p style="margin:20px 0;text-align:center;line-height: 1.5;font-size: 14px;">Link not working? Copy and paste the following url into your browser to view your full rental summary on our website Can't wait to see you on the roads!</p>
                                                        <p style="text-align:center;margin-bottom: 40px;"><strong><?= e($link) ?></strong></p>
                                                        <p style="margin:0 0 16px;text-align: center;">Thanks for using <a href="<?= e(url('/')) ?>" target="_blank"><?= e(preg_replace('~^https?://~', '', rtrim(url('/'), '/'))) ?></a>!</p>
                                                    </div>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </tbody>
    </table>
    <table border="0" cellpadding="0" cellspacing="0" height="100%" width="100%">
        <tbody>
            <tr>
                <td align="center" valign="top">
                    <table border="0" cellpadding="10" cellspacing="0" width="600">
                        <tbody>
                            <tr>
                                <td colspan="2" valign="middle" style="border-radius:6px;border:0;color:#8a8a8a;<?= $font ?>font-size:12px;line-height:150%;text-align:center;padding:24px 0">
                                    <p style="margin:0 0 16px"><?= e(Core\Config::get('app.name')) ?></p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </tbody>
    </table>
</div>
