<?php

declare(strict_types=1);

namespace Core;

/** Admin login/logout and the current admin user. Passwords use password_hash(PASSWORD_DEFAULT). */
final class Auth
{
    public const MIN_PASSWORD_LENGTH = 12;

    /** @var array<string, mixed>|null|false false = not looked up yet */
    private static array|null|false $user = false;

    /**
     * @return 'ok'|'invalid'|'throttled'
     */
    public static function attempt(string $email, string $password, string $ip): string
    {
        Session::start();
        $email = mb_strtolower(trim($email));

        if (Throttle::tooManyAttempts($email, $ip)) {
            return 'throttled';
        }

        $user = Db::one('SELECT * FROM admin_users WHERE email = ?', [$email]);
        // Verify against a dummy hash when the email is unknown, so timing doesn't reveal which emails exist.
        $hash = $user['password_hash'] ?? password_hash('not-a-real-password', PASSWORD_DEFAULT);
        $valid = password_verify($password, (string) $hash) && $user !== null;

        Throttle::record($email, $ip, $valid);
        if (!$valid) {
            Audit::log('login_failed', 'admin_user', $user ? (int) $user['id'] : null, ['email' => $email]);
            return 'invalid';
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            Db::exec('UPDATE admin_users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
        }
        Db::exec('UPDATE admin_users SET last_login_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), (int) $user['id']]);

        Session::regenerate();
        Session::set('admin_id', (int) $user['id']);
        self::$user = false;
        Audit::log('login', 'admin_user', (int) $user['id']);
        return 'ok';
    }

    public static function logout(): void
    {
        Session::start();
        if (self::id() !== null) {
            Audit::log('logout', 'admin_user', self::id());
        }
        Session::destroy();
        self::$user = null;
    }

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (self::$user === false) {
            Session::start();
            $id = Session::get('admin_id');
            self::$user = is_int($id) ? Db::one('SELECT id, email, name, created_at, last_login_at FROM admin_users WHERE id = ?', [$id]) : null;
        }
        return self::$user;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user === null ? null : (int) $user['id'];
    }

    public static function checkPassword(int $userId, string $password): bool
    {
        $hash = Db::value('SELECT password_hash FROM admin_users WHERE id = ?', [$userId]);
        return is_string($hash) && password_verify($password, $hash);
    }

    public static function setPassword(int $userId, string $password): void
    {
        Db::exec('UPDATE admin_users SET password_hash = ?, updated_at = ? WHERE id = ?', [
            password_hash($password, PASSWORD_DEFAULT),
            date('Y-m-d H:i:s'),
            $userId,
        ]);
    }

    /** Returns an error message, or null when the password is acceptable. */
    public static function passwordProblem(string $password): ?string
    {
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            return 'Passwords must be at least ' . self::MIN_PASSWORD_LENGTH . ' characters.';
        }
        if (strlen($password) > 4096) {
            return 'That password is too long.';
        }
        return null;
    }

    public static function createUser(string $email, string $name, string $password): int
    {
        $now = date('Y-m-d H:i:s');
        Db::exec(
            'INSERT INTO admin_users (email, name, password_hash, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
            [mb_strtolower(trim($email)), trim($name), password_hash($password, PASSWORD_DEFAULT), $now, $now]
        );
        return Db::insertId();
    }
}
