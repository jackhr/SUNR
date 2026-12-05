<?php /** @var list<array<string,mixed>> $addOns */ ?>
<section class="card">
    <div class="card-head">
        <h1>Add-ons</h1>
        <a class="button" href="/admin/add-ons/new">Add an add-on</a>
    </div>
    <p class="muted">The extras customers can tick on the booking page. Collision insurance is charged per day at each vehicle's own insurance rate (set on the vehicle); the others are a one-off price.</p>
    <table data-sort-table="add-ons">
        <thead><tr>
            <th aria-sort="none"><button type="button" class="th-sort" data-col="0">Name</button></th>
            <th aria-sort="none"><button type="button" class="th-sort" data-col="1">Short name</button></th>
            <th aria-sort="none"><button type="button" class="th-sort" data-col="2" data-type="number">Price</button></th>
        </tr></thead>
        <tbody>
        <?php foreach ($addOns as $a): ?>
            <tr>
                <td><a href="/admin/add-ons/<?= e($a['id']) ?>"><?= e($a['name']) ?></a></td>
                <td><?= e($a['abbr']) ?></td>
                <td data-sort-value="<?= is_collision_insurance($a) ? '-1' : e($a['cost']) ?>"><?= is_collision_insurance($a) ? 'Per vehicle, per day' : e('US$' . $a['cost']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
