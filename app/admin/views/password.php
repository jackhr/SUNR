<section class="card narrow">
    <h1>Change your password</h1>
    <form method="post" action="/admin/password">
        <?= csrf_field() ?>
        <label>Current password
            <input type="password" name="current_password" required autocomplete="current-password">
        </label>
        <label>New password (at least <?= e(\Core\Auth::MIN_PASSWORD_LENGTH) ?> characters)
            <input type="password" name="new_password" required minlength="<?= e(\Core\Auth::MIN_PASSWORD_LENGTH) ?>" autocomplete="new-password">
        </label>
        <label>New password again
            <input type="password" name="confirm_password" required minlength="<?= e(\Core\Auth::MIN_PASSWORD_LENGTH) ?>" autocomplete="new-password">
        </label>
        <button type="submit">Change password</button>
    </form>
</section>
