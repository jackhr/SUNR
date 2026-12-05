<?php

declare(strict_types=1);

namespace Core;

/**
 * Failed-login counting in admin_login_attempts. More than 5 failures for one email, or 20 from one
 * IP, within 15 minutes blocks further attempts until the oldest failures age out of the window.
 */
final class Throttle
{
    public const WINDOW_SECONDS = 900;
    public const MAX_PER_EMAIL = 5;
    public const MAX_PER_IP = 20;

    public static function tooManyAttempts(string $email, string $ip): bool
    {
        $since = date('Y-m-d H:i:s', time() - self::WINDOW_SECONDS);
        $byEmail = (int) Db::value(
            'SELECT COUNT(*) FROM admin_login_attempts WHERE email = ? AND success = 0 AND attempted_at > ?',
            [self::normalise($email), $since]
        );
        if ($byEmail >= self::MAX_PER_EMAIL) {
            return true;
        }
        $byIp = (int) Db::value(
            'SELECT COUNT(*) FROM admin_login_attempts WHERE ip = ? AND success = 0 AND attempted_at > ?',
            [$ip, $since]
        );
        return $byIp >= self::MAX_PER_IP;
    }

    public static function record(string $email, string $ip, bool $success): void
    {
        Db::exec(
            'INSERT INTO admin_login_attempts (email, ip, success, attempted_at) VALUES (?, ?, ?, ?)',
            [self::normalise($email), $ip, $success ? 1 : 0, date('Y-m-d H:i:s')]
        );
        // Keep the table small: drop rows older than a day.
        Db::exec('DELETE FROM admin_login_attempts WHERE attempted_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    }

    private static function normalise(string $email): string
    {
        return mb_substr(mb_strtolower(trim($email)), 0, 191);
    }
}
