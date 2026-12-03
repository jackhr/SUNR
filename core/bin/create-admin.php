<?php

declare(strict_types=1);

/*
 * Create an admin account. Asks for the password without echoing it.
 *
 *   php core/bin/create-admin.php email@example.com "Full Name"
 */

if (PHP_SAPI !== 'cli') {   // command line only, never over the web
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

[$script, $email, $name] = $argv + [null, null, null];
if ($email === null || $name === null) {
    fwrite(STDERR, "Usage: php core/bin/create-admin.php email \"Full Name\"\n");
    exit(1);
}
$email = mb_strtolower(trim($email));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "That is not a valid email address.\n");
    exit(1);
}
if (Core\Db::value('SELECT id FROM admin_users WHERE email = ?', [$email]) !== null) {
    fwrite(STDERR, "An admin with that email already exists.\n");
    exit(1);
}

$ask = static function (string $prompt): string {
    echo $prompt;
    $tty = stream_isatty(STDIN);
    if ($tty) {
        shell_exec('stty -echo');
    }
    $value = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) {
        shell_exec('stty echo');
        echo PHP_EOL;
    }
    return $value;
};

$password = $ask('Password: ');
if (($problem = Core\Auth::passwordProblem($password)) !== null) {
    fwrite(STDERR, $problem . PHP_EOL);
    exit(1);
}
if ($ask('Password again: ') !== $password) {
    fwrite(STDERR, "The passwords do not match.\n");
    exit(1);
}

$id = Core\Auth::createUser($email, $name, $password);
Core\Audit::log('admin_user_added', 'admin_user', $id, ['email' => $email, 'name' => $name, 'via' => 'cli']);
echo "Created admin #$id ($email).\n";
