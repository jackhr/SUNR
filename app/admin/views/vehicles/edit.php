<?php
/** @var array<string,mixed> $vehicle @var list<array<string,mixed>> $discounts */
$isNew = $vehicle['id'] === null;
$action = $isNew ? '/admin/vehicles' : '/admin/vehicles/' . $vehicle['id'];
$check = static fn (string $f): string => (int) $vehicle[$f] === 1 ? ' checked' : '';
?>
<p><a href="/admin/vehicles">← All vehicles</a></p>
<section class="card">
    <h1><?= $isNew ? 'New vehicle' : e($vehicle['name']) ?></h1>
    <form method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="vehicle-form">
            <div>
                <div class="grid">
                    <label>Name <input type="text" name="name" value="<?= e($vehicle['name']) ?>" maxlength="30" required></label>
                    <label>Type (sedan, suv, hatchback…) <input type="text" name="type" value="<?= e($vehicle['type']) ?>" maxlength="20" required></label>
                    <label>Price per day (US$) <input type="number" name="base_price_USD" value="<?= e($vehicle['base_price_USD']) ?>" min="0" step="0.01" required></label>
                    <label>Price per day (EC$) <input type="number" name="base_price_XCD" value="<?= e($vehicle['base_price_XCD']) ?>" min="0" step="0.01" required></label>
                    <label>Collision insurance per day (US$) <input type="number" name="insurance" value="<?= e($vehicle['insurance']) ?>" min="0" max="127" required></label>
                    <label>Seats <input type="number" name="people" value="<?= e($vehicle['people']) ?>" min="1" max="127" required></label>
                    <label>Bags <input type="number" name="bags" value="<?= e($vehicle['bags']) ?>" min="0" max="99"></label>
                    <label>Doors <input type="number" name="doors" value="<?= e($vehicle['doors']) ?>" min="1" max="127" required></label>
                </div>
                <div class="checks">
                    <label class="check"><input type="checkbox" name="showing" value="1"<?= $check('showing') ?>> Bookable (shown on the booking page)</label>
                    <label class="check"><input type="checkbox" name="on_home" value="1"<?= $vehicle['landing_order'] !== null ? ' checked' : '' ?>> Show on the home page<?php if ($vehicle['landing_order'] !== null): ?> <span class="muted">(position <?= e($vehicle['landing_order']) ?>; change the order on the Vehicles page)</span><?php else: ?> <span class="muted">(added at the end; only bookable vehicles appear there)</span><?php endif; ?></label>
                    <label class="check"><input type="checkbox" name="ac" value="1"<?= $check('ac') ?>> Air conditioning</label>
                    <label class="check"><input type="checkbox" name="4wd" value="1"<?= $check('4wd') ?>> 4WD</label>
                    <label class="check"><input type="checkbox" name="manual" value="1"<?= $check('manual') ?>> Manual transmission</label>
                </div>
            </div>
            <div class="photo-field">
                <span class="label">Photo</span>
                <img class="photo-preview" src="<?= e(vehicle_image_url($vehicle)) ?>" alt="" data-preview-for="photo">
                <label class="file-button">Choose a new photo
                    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp,image/avif">
                </label>
                <span class="muted">JPEG, PNG, WebP or AVIF; it is saved as AVIF. A car on a white background, about 700 pixels wide, looks best.</span>
            </div>
        </div>
        <button type="submit"><?= $isNew ? 'Add vehicle' : 'Save' ?></button>
    </form>
</section>

<?php if (!$isNew): ?>
<section class="card">
    <h2>Multi-day discounts</h2>
    <p class="muted">Renting for at least this many days uses this daily price instead (the largest one that applies).</p>
    <table class="discounts">
        <thead><tr><th>From (days)</th><th>Per day (US$)</th><th>Per day (EC$)</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($discounts as $d): $form = 'discount-' . $d['id']; ?>
            <tr>
                <td><input form="<?= e($form) ?>" type="number" name="days" value="<?= e($d['days']) ?>" min="1" max="127" required></td>
                <td><input form="<?= e($form) ?>" type="number" name="price_USD" value="<?= e($d['price_USD']) ?>" min="0" step="0.01" required></td>
                <td><input form="<?= e($form) ?>" type="number" name="price_XCD" value="<?= e($d['price_XCD']) ?>" min="0" step="0.01" required></td>
                <td>
                    <form id="<?= e($form) ?>" method="post" action="/admin/vehicles/<?= e($vehicle['id']) ?>/discounts/<?= e($d['id']) ?>" class="inline">
                        <?= csrf_field() ?>
                        <button type="submit" class="small">Save</button>
                    </form>
                    <form method="post" action="/admin/vehicles/<?= e($vehicle['id']) ?>/discounts/<?= e($d['id']) ?>/delete" class="inline" data-confirm="Remove this discount?">
                        <?= csrf_field() ?>
                        <button type="submit" class="small danger">Remove</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
            <tr>
                <td><input form="discount-new" type="number" name="days" min="1" max="127" placeholder="e.g. 2" required></td>
                <td><input form="discount-new" type="number" name="price_USD" min="0" step="0.01" required></td>
                <td><input form="discount-new" type="number" name="price_XCD" min="0" step="0.01" required></td>
                <td>
                    <form id="discount-new" method="post" action="/admin/vehicles/<?= e($vehicle['id']) ?>/discounts" class="inline">
                        <?= csrf_field() ?>
                        <button type="submit" class="small">Add discount</button>
                    </form>
                </td>
            </tr>
        </tbody>
    </table>
</section>
<?php endif; ?>
