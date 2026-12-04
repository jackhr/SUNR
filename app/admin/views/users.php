<?php /** @var list<array<string,mixed>> $users @var int $currentId */ ?>
<section class="card">
    <h1>Admin users</h1>
    <table data-sort-table="users">
        <thead><tr>
            <th aria-sort="none"><button type="button" class="th-sort" data-col="0">Name</button></th>
            <th aria-sort="none"><button type="button" class="th-sort" data-col="1">Email</button></th>
            <th aria-sort="none"><button type="button" class="th-sort" data-col="2" data-first="desc">Last login</button></th>
            <th></th>
        </tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= e($u['name']) ?></td>
                <td><?= e($u['email']) ?></td>
                <td data-sort-value="<?= e($u['last_login_at'] ?? '') ?>"><?= e($u['last_login_at'] ?? 'never') ?></td>
                <td>
                    <?php if ((int) $u['id'] === $currentId): ?>
                        <em>you</em>
                    <?php else: ?>
                        <form method="post" action="/admin/users/<?= e($u['id']) ?>/delete" class="inline" data-confirm="Remove <?= e($u['name']) ?> as an admin?">
                            <?= csrf_field() ?>
                            <input type="password" name="current_password" placeholder="Your password" required autocomplete="current-password">
                            <button type="submit" class="danger">Remove</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<section class="card narrow">
    <h2>Add an admin</h2>
    <form method="post" action="/admin/users">
        <?= csrf_field() ?>
        <label>Name <input type="text" name="name" required maxlength="191"></label>
        <label>Email <input type="email" name="email" required maxlength="191" autocomplete="off"></label>
        <label>Temporary password (at least <?= e(\Core\Auth::MIN_PASSWORD_LENGTH) ?> characters)
            <input type="password" name="password" required minlength="<?= e(\Core\Auth::MIN_PASSWORD_LENGTH) ?>" autocomplete="new-password">
        </label>
        <button type="submit">Add admin</button>
    </form>
</section>
