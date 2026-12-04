<?php /** @var list<array<string,mixed>> $vehicles @var string $view tiles|list */ ?>
<section class="card">
    <div class="card-head">
        <h1>Vehicles</h1>
        <div class="card-head-actions">
            <nav class="tabs view-switch" aria-label="View">
                <a href="/admin/vehicles?view=tiles" class="<?= $view === 'tiles' ? 'current' : '' ?>">Tiles</a>
                <a href="/admin/vehicles?view=list" class="<?= $view === 'list' ? 'current' : '' ?>">List</a>
            </nav>
            <a class="button" href="/admin/vehicles/new">Add a vehicle</a>
        </div>
    </div>
    <p class="muted">Bookable vehicles appear on the booking page; those with a home page position also appear on the home page, in that order.</p>

<?php if ($vehicles === []): ?>
    <p class="muted">No vehicles yet.</p>
<?php elseif ($view === 'tiles'): ?>
    <ul class="vehicle-tiles">
    <?php foreach ($vehicles as $v): ?>
        <li class="vehicle-tile<?= $v['showing'] ? '' : ' is-off' ?>">
            <a href="/admin/vehicles/<?= e($v['id']) ?>">
                <img src="<?= e(vehicle_image_url($v)) ?>" alt="">
                <span class="tile-status"><?= $v['showing'] ? '<span class="badge ok">Bookable</span>' : '<span class="badge off">Hidden</span>' ?></span>
                <span class="tile-name"><?= e($v['name']) ?></span>
                <span class="muted"><?= e($v['type']) ?> · <?= e($v['people']) ?> seats</span>
                <span class="tile-facts">
                    <span><b>US$<?= e($v['base_price_USD']) ?></b> per day</span>
                    <span>Insurance US$<?= e($v['insurance']) ?>/day</span>
                    <span><?= $v['landing_order'] !== null ? e('Home page #' . $v['landing_order']) : 'Not on home page' ?></span>
                    <span><?= e($v['bookings']) ?> booking<?= (int) $v['bookings'] === 1 ? '' : 's' ?></span>
                </span>
            </a>
        </li>
    <?php endforeach; ?>
    </ul>
<?php else: ?>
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
<?php endif; ?>
</section>
