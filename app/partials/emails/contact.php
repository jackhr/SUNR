<?php
/** Contact-form message to the office. @var string $site @var string $name @var string $email @var string $message */
?>
<p>Someone has contacted you from the <?= e($site) ?> website.</p>
<p>Name: <?= e($name) ?></p>
<p>Email: <?= e($email) ?></p>
<p>Message:<br><?= nl2br(e($message)) ?></p>
