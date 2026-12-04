<?php /** @var list<array<string,mixed>> $vehicles @var list<array<string,mixed>> $lineup @var string $view tiles|list */ ?>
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
    <p class="muted">Bookable vehicles appear on the booking page. Hidden ones appear nowhere on the site.</p>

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
                    <span><?= $v['landing_order'] !== null ? e('Home page, position ' . $v['landing_order']) : 'Not on the home page' ?></span>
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

<section class="card" id="home-page">
    <h2 class="card-title">Home page</h2>
    <p class="muted">These vehicles appear on the home page, in this order. Drag them by the handle to reorder (or focus the handle and use the arrow keys). Only bookable vehicles can be added.</p>
<?php if ($lineup === []): ?>
    <p class="muted">No vehicles are on the home page yet.</p>
<?php else: ?>
    <form method="post" action="/admin/home-page/order" id="lineup-order" data-lineup-form>
        <?= csrf_field() ?>
    </form>
    <ol class="home-lineup" data-lineup>
    <?php foreach ($lineup as $i => $v): ?>
        <li class="lineup-item" data-id="<?= e($v['id']) ?>">
            <button type="button" class="drag-handle" aria-label="Move <?= e($v['name']) ?> (drag, or use the arrow keys)" title="Drag to reorder"><span aria-hidden="true">⠿</span></button>
            <span class="lineup-pos"><?= e($i + 1) ?></span>
            <img class="thumb" src="<?= e(vehicle_image_url($v)) ?>" alt="" draggable="false">
            <span class="lineup-name"><a href="/admin/vehicles/<?= e($v['id']) ?>"><?= e($v['name']) ?></a> <span class="muted"><?= e($v['type']) ?> · US$<?= e($v['base_price_USD']) ?>/day</span></span>
            <form method="post" action="/admin/home-page/<?= e($v['id']) ?>/remove" class="inline">
                <?= csrf_field() ?>
                <button type="submit" class="small danger" title="Take off the home page">Remove</button>
            </form>
        </li>
    <?php endforeach; ?>
    </ol>
<?php endif; ?>
<?php if ($addable !== []): ?>
    <form method="post" action="/admin/home-page/add" class="inline lineup-add">
        <?= csrf_field() ?>
        <label for="lineup-add-vehicle" class="visually-hidden">Vehicle to add</label>
        <select name="vehicle_id" id="lineup-add-vehicle" required>
            <option value="">Add a vehicle to the home page…</option>
            <?php foreach ($addable as $v): ?>
                <option value="<?= e($v['id']) ?>"><?= e($v['name'] . ' (' . $v['type'] . ', US$' . $v['base_price_USD'] . '/day)') ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="small">Add</button>
    </form>
<?php endif; ?>
</section>
