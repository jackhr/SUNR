<?php /** @var list<array<string,mixed>> $rows @var array{key: string, dir: string, sql: string, columns: array} $sort @var string $show @var int $open @var int $page @var int $pages @var int $total @var int $from @var int $to */ ?>
<section class="card">
    <div class="card-head">
        <h1>Bookings</h1>
        <nav class="tabs">
            <a href="/admin/bookings" class="<?= $show === 'all' ? 'current' : '' ?>">All</a>
            <a href="/admin/bookings?show=open" class="<?= $show === 'open' ? 'current' : '' ?>">Not confirmed (<?= e($open) ?>)</a>
        </nav>
    </div>
    <p class="muted">Every request sent through the booking form, newest first (click a column heading to sort). Open one to see the customer's details and mark it confirmed once you have arranged it.</p>
    <?php $base = '/admin/bookings' . ($show === 'open' ? '?show=open' : ''); ?>
    <table>
        <thead><tr>
            <?php foreach (['id' => '#', 'requested' => 'Requested', 'customer' => 'Customer', 'vehicle' => 'Vehicle', 'pick_up' => 'Pick up', 'return' => 'Return', 'days' => 'Days', 'total' => 'Total', 'status' => 'Status'] as $key => $label): ?>
                <?= admin_sort_th($label, $key, $sort, $base) ?>
            <?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><a href="/admin/bookings/<?= e($row['id']) ?>"><?= e($row['id']) ?></a></td>
                <td><?= e(date('j M Y', strtotime((string) $row['created_at']))) ?></td>
                <td><a href="/admin/bookings/<?= e($row['id']) ?>"><?= e(trim($row['first_name'] . ' ' . $row['last_name'])) ?></a></td>
                <td><?= e($row['vehicle_name'] ?? '—') ?></td>
                <td><?= e(date('j M Y, g:i a', strtotime((string) $row['pick_up']))) ?><br><span class="muted"><?= e($row['pick_up_location']) ?></span></td>
                <td><?= e(date('j M Y, g:i a', strtotime((string) $row['drop_off']))) ?></td>
                <td><?= e($row['days']) ?></td>
                <td>US$<?= e(number_format((float) $row['sub_total'])) ?></td>
                <td><?php if ($row['confirmed']): ?><span class="badge ok">Confirmed</span><?php else: ?><span class="badge">New</span><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($total === 0): ?>
        <p class="muted">No bookings<?= $show === 'open' ? ' waiting to be confirmed' : ' yet' ?>.</p>
    <?php else: ?>
        <?php $pageUrl = admin_sorted_page_url($base, $sort); include __DIR__ . '/../_pager.php'; ?>
    <?php endif; ?>
</section>
