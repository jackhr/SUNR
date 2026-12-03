<?php
/** @var array<string,mixed> $addOn */
$isNew = $addOn['id'] === null;
$isInsurance = !$isNew && is_collision_insurance($addOn);
?>
<p><a href="/admin/add-ons">← All add-ons</a></p>
<section class="card narrow wide-ish">
    <h1><?= $isNew ? 'New add-on' : e($addOn['name']) ?></h1>
    <form method="post" action="<?= e($isNew ? '/admin/add-ons' : '/admin/add-ons/' . $addOn['id']) ?>">
        <?= csrf_field() ?>
        <?php if ($isInsurance): ?>
            <p class="muted">The name of this add-on cannot be changed: the site uses it to charge each vehicle's daily insurance rate.</p>
        <?php else: ?>
            <label>Name (as shown on the booking page) <input type="text" name="name" value="<?= e($addOn['name']) ?>" maxlength="100" required></label>
        <?php endif; ?>
        <label>Short name (shown in the booking steps) <input type="text" name="abbr" value="<?= e($addOn['abbr']) ?>" maxlength="100" required></label>
        <?php if (!$isInsurance): ?>
            <label>Price (US$, one-off; 0 = free) <input type="number" name="cost" value="<?= e($addOn['cost']) ?>" min="0" step="0.01" required></label>
        <?php endif; ?>
        <label>Description (shown under "More Information") <textarea name="description" required><?= e($addOn['description']) ?></textarea></label>
        <button type="submit"><?= $isNew ? 'Add add-on' : 'Save' ?></button>
    </form>
</section>
