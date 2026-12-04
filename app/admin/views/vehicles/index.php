<?php
/** @var list<array<string,mixed>> $vehicles (home page lineup first, in order; then bookable; then hidden) @var string $view tiles|list */

// Data for sorting in the browser, the home page star and (for lineup vehicles) the drag handle.
$attrs = static function (array $v): string {
    $home = $v['landing_order'] !== null ? (string) $v['landing_order'] : '';
    return ' data-id="' . e($v['id']) . '" data-name="' . e(mb_strtolower((string) $v['name'])) . '" data-price="' . e($v['base_price_USD'])
        . '" data-bookings="' . e($v['bookings']) . '" data-showing="' . e($v['showing']) . '" data-home="' . e($home) . '"';
};
$star = static function (array $v): string {
    if ((int) $v['showing'] !== 1) {
        return '<span class="star is-unavailable" title="Hidden vehicles cannot be on the home page">–</span>';
    }
    $on = $v['landing_order'] !== null;
    $action = $on ? '/admin/home-page/' . $v['id'] . '/remove' : '/admin/home-page/add';
    $label = $on ? 'On the home page, position ' . $v['landing_order'] . '. Click to take it off.' : 'Not on the home page. Click to add it at the end.';
    return '<form method="post" action="' . e($action) . '" class="star-form">' . csrf_field()
        . ($on ? '' : '<input type="hidden" name="vehicle_id" value="' . e($v['id']) . '">')
        . '<button type="submit" class="star' . ($on ? ' is-on' : '') . '" aria-pressed="' . ($on ? 'true' : 'false') . '" title="' . e($label) . '" aria-label="' . e($v['name'] . ': ' . $label) . '">'
        . ($on ? '★ <span class="star-pos">' . e($v['landing_order']) . '</span>' : '☆') . '</button></form>';
};
$handle = static fn (array $v): string => $v['landing_order'] === null ? ''
    : '<button type="button" class="drag-handle" aria-label="Move ' . e($v['name']) . ' in the home page order (drag, or use the arrow keys)" title="Drag to reorder the home page"><span aria-hidden="true">⠿</span></button>';
$lineupCount = count(array_filter($vehicles, static fn (array $v): bool => $v['landing_order'] !== null));
$status = static fn (array $v): string => (int) $v['showing'] === 1 ? '<span class="badge ok">Bookable</span>' : '<span class="badge off">Hidden</span>';
?>
<section class="card" data-vehicles-page>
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
    <p class="muted">Bookable vehicles appear on the booking page; hidden ones appear nowhere on the site. ★ = on the home page: click a star to add or remove a vehicle (new ones go to the end).</p>

    <div class="sort-bar" data-sort-bar hidden>
        <span class="muted">Sort by</span>
        <button type="button" class="sort-button" data-sort="home">Home page</button>
        <button type="button" class="sort-button" data-sort="name">Name</button>
        <button type="button" class="sort-button" data-sort="price">Price</button>
        <button type="button" class="sort-button" data-sort="bookings">Bookings</button>
        <span class="muted sort-hint" data-sort-hint>Sort by Home page to drag the home page order.</span>
        <span class="muted sort-hint" data-drag-hint>Drag ⠿ to reorder the home page (or focus it and use the arrow keys).</span>
<?php if ($lineupCount > 1): ?>
        <span class="price-order" data-price-order>
            <span class="muted">Order by price:</span>
<?php foreach (['asc' => 'Low → high', 'desc' => 'High → low'] as $dir => $label): ?>
            <form method="post" action="/admin/home-page/sort" data-confirm="Reorder the home page by price, <?= $dir === 'asc' ? 'lowest' : 'highest' ?> first? This replaces the current order."><?= csrf_field() ?>
                <input type="hidden" name="dir" value="<?= $dir ?>">
                <button type="submit" class="sort-button"><?= $label ?></button>
            </form>
<?php endforeach; ?>
        </span>
<?php endif; ?>
    </div>

    <form method="post" action="/admin/home-page/order" data-lineup-form hidden><?= csrf_field() ?></form>

<?php if ($vehicles === []): ?>
    <p class="muted">No vehicles yet.</p>
<?php elseif ($view === 'tiles'): ?>
    <ul class="vehicle-tiles" data-vehicles data-layout="grid">
    <?php foreach ($vehicles as $v): ?>
        <li class="vehicle-tile<?= $v['showing'] ? '' : ' is-off' ?><?= $v['landing_order'] !== null ? ' is-lineup' : '' ?>"<?= $attrs($v) ?>>
            <a href="/admin/vehicles/<?= e($v['id']) ?>" class="tile-link">
                <img src="<?= e(vehicle_image_url($v)) ?>" alt="" draggable="false">
                <span class="tile-name"><?= e($v['name']) ?></span>
                <span class="muted"><?= e($v['type']) ?> · <?= e($v['people']) ?> seats</span>
                <span class="tile-facts">
                    <span><b>US$<?= e($v['base_price_USD']) ?></b> per day</span>
                    <span>Insurance US$<?= e($v['insurance']) ?>/day</span>
                    <span><?= e($v['bookings']) ?> booking<?= (int) $v['bookings'] === 1 ? '' : 's' ?></span>
                </span>
            </a>
            <span class="tile-status"><?= $status($v) ?></span>
            <span class="tile-home"><?= $handle($v) ?><?= $star($v) ?></span>
        </li>
    <?php endforeach; ?>
    </ul>
<?php else: ?>
    <table class="vehicle-table">
        <thead><tr>
            <th class="col-handle"><span class="visually-hidden">Reorder</span></th>
            <th aria-sort="none" data-sort-th="home"><button type="button" class="th-sort" data-sort="home">Home page</button></th>
            <th></th>
            <th aria-sort="none" data-sort-th="name"><button type="button" class="th-sort" data-sort="name">Vehicle</button></th>
            <th aria-sort="none" data-sort-th="price"><button type="button" class="th-sort" data-sort="price">Per day</button></th>
            <th>Insurance</th>
            <th aria-sort="none" data-sort-th="bookings"><button type="button" class="th-sort" data-sort="bookings">Bookings</button></th>
            <th>Status</th>
        </tr></thead>
        <tbody data-vehicles data-layout="rows">
        <?php foreach ($vehicles as $v): ?>
            <tr class="<?= $v['showing'] ? '' : 'is-off' ?><?= $v['landing_order'] !== null ? ' is-lineup' : '' ?>"<?= $attrs($v) ?>>
                <td class="col-handle"><?= $handle($v) ?></td>
                <td class="col-home"><?= $star($v) ?></td>
                <td><img class="thumb" src="<?= e(vehicle_image_url($v)) ?>" alt="" draggable="false"></td>
                <td><a href="/admin/vehicles/<?= e($v['id']) ?>"><?= e($v['name']) ?></a><br><span class="muted"><?= e($v['type']) ?> · <?= e($v['people']) ?> seats</span></td>
                <td>US$<?= e($v['base_price_USD']) ?></td>
                <td>US$<?= e($v['insurance']) ?></td>
                <td><?= e($v['bookings']) ?></td>
                <td><?= $status($v) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</section>
