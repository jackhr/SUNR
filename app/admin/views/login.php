<?php /** @var string $email @var string $error */ ?>
<section class="card narrow login">
    <h1>Log in</h1>
    <?php if ($error !== ''): ?>
        <p class="flash flash-error"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/admin/login" data-reload>
        <?= csrf_field() ?>
        <label>Email
            <input type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username">
        </label>
        <label>Password
            <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button type="submit">Log in</button>
    </form>
</section>
