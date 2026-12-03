<?php
/** @var array $order @var array $vehicle @var list<array> $addOns @var array $contact @var string $link */
$summary = summary_for_order($order, $vehicle, $addOns);
?>
<p><a href="/admin/bookings">← All bookings</a></p>
<section class="card">
    <div class="card-head">
        <h1>Booking #<?= e($order['id']) ?></h1>
        <?php if ($order['confirmed']): ?><span class="badge ok">Confirmed</span><?php else: ?><span class="badge">Not confirmed yet</span><?php endif; ?>
    </div>
    <p class="muted">Requested <?= e(date('j F Y, g:i a', strtotime((string) $order['created_at']))) ?>. The customer's own page: <a href="<?= e($link) ?>" target="_blank">view as the customer ↗</a></p>

    <div class="columns">
        <div>
            <h2>Rental</h2>
            <dl>
                <dt>Vehicle</dt><dd><?= e(($vehicle['name'] ?? '—') . ' (' . ($vehicle['type'] ?? '') . ')') ?></dd>
                <dt>Pick up</dt><dd><?= e(date('l j F Y, g:i a', strtotime((string) $order['pick_up']))) ?> · <?= e($order['pick_up_location']) ?></dd>
                <dt>Return</dt><dd><?= e(date('l j F Y, g:i a', strtotime((string) $order['drop_off']))) ?> · <?= e($order['drop_off_location']) ?></dd>
                <dt>Days</dt><dd><?= e($order['days']) ?></dd>
                <dt>Add-ons</dt><dd><?= e($addOns === [] ? 'None' : implode(', ', array_column($addOns, 'name'))) ?></dd>
                <dt>Total quoted</dt><dd>US$<?= e(number_format((float) $order['sub_total'], 2)) ?> <span class="muted">(pay at pick-up)</span></dd>
            </dl>
        </div>
        <div>
            <h2>Customer</h2>
            <dl>
                <dt>Name</dt><dd><?= e($contact['first_name'] . ' ' . $contact['last_name']) ?></dd>
                <dt>Email</dt><dd><a href="mailto:<?= e($contact['email']) ?>"><?= e($contact['email']) ?></a></dd>
                <dt>Phone</dt><dd><a href="tel:<?= e($contact['phone']) ?>"><?= e($contact['phone']) ?></a></dd>
                <dt>Hotel</dt><dd><?= e($contact['hotel'] ?? '—') ?></dd>
                <dt>Driver's licence</dt><dd><?= e($contact['driver_license'] ?? '—') ?></dd>
                <dt>Address</dt><dd><?= e(implode(', ', array_filter([$contact['street'], $contact['town_or_city'], $contact['state_or_county'], $contact['country_or_region']]))) ?></dd>
            </dl>
        </div>
    </div>

    <h2>Price breakdown</h2>
    <table>
        <thead><tr><th>Item</th><th>Rate</th><th>Subtotal</th></tr></thead>
        <tbody>
            <tr><td><?= e($summary['name']) ?> for <?= e($summary['rate']['days']) ?> day(s)<?= $summary['rate']['discounted'] ? ' (discounted rate)' : '' ?></td><td><?= e($summary['rate']['rate']) ?>/day</td><td><?= e($summary['rate']['subtotal']) ?></td></tr>
            <?php foreach ($summary['addOns']['rows'] ?? [] as $row): ?>
                <tr><td><?= e($row['line']) ?></td><td><?= e($row['rate']) ?></td><td><?= e($row['subtotal']) ?></td></tr>
            <?php endforeach; ?>
            <tr><td colspan="2"><strong>Estimated total at today's prices</strong></td><td><strong><?= e($summary['total']) ?></strong></td></tr>
        </tbody>
    </table>

    <form method="post" action="/admin/bookings/<?= e($order['id']) ?>/confirm" class="actions-row">
        <?= csrf_field() ?>
        <?php if ($order['confirmed']): ?>
            <input type="hidden" name="confirmed" value="0">
            <button type="submit" class="secondary">Mark as not confirmed</button>
        <?php else: ?>
            <input type="hidden" name="confirmed" value="1">
            <button type="submit">Mark as confirmed</button>
        <?php endif; ?>
    </form>
</section>
