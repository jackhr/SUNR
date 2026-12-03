<?php /** @var list<array<string,mixed>> $vehicles */ ?>
<section class="card">
    <div class="card-head">
        <h1>Vehicles</h1>
        <a class="button" href="/admin/vehicles/new">Add a vehicle</a>
    </div>
    <p class="muted">Bookable vehicles appear on the booking page; those with a home page position also appear on the home page, in that order.</p>
    <table>
        <thead><tr><th></th><th>Vehicle</th><th>Per day</th><th>Insurance</th><th>Home page</th><th>Bookings</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($vehicles as $v): ?>
            <tr class="<?= $v['showing'] ? '' : 'is-off' ?>">
                <td><img class="thumb" src="<?= e(vehicle_image_url($v)) ?>" alt=""></td>
                <td><a href="/admin/vehicles/<?= e($v['id']) ?>"><?= e($v['name']) ?></a><br><span class="muted"><?= e($v['type']) ?> · <?= e($v['people']) ?> seats</span></td>
                <td>US$<?= e($v['base_price_USD']) ?></td>
                <td>US$<?= e($v['insurance']) ?></td>
                <td><?= $v['landing_order'] !== null ? e('#' . $v['landing_order']) : '—' ?></td>
                <td><?= e($v['bookings']) ?></td>
                <td><?= $v['showing'] ? '<span class="badge ok">Bookable</span>' : '<span class="badge off">Hidden</span>' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
