<?php

declare(strict_types=1);

namespace Core;

/** Per-session CSRF token. Every admin POST is checked before its handler runs. */
final class Csrf
{
    public const FIELD = '_csrf';

    public static function token(): string
    {
        Session::start();
        $token = Session::get('_csrf_token');
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            Session::set('_csrf_token', $token);
        }
        return $token;
    }

    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD . '" value="' . e(self::token()) . '">';
    }

    public static function verify(Request $request): bool
    {
        $sent = $request->post[self::FIELD] ?? '';
        return is_string($sent) && $sent !== '' && hash_equals(self::token(), $sent);
    }
}
