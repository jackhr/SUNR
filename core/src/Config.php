<?php

declare(strict_types=1);

namespace Core;

/** Holds the array returned by config/config.php. Read values with dot keys: Config::get('db.host'). */
final class Config
{
    /** @var array<string, mixed> */
    private static array $items = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            throw new \RuntimeException('Missing config file: ' . $file);
        }
        $items = require $file;
        if (!is_array($items)) {
            throw new \RuntimeException('config/config.php must return an array');
        }
        self::$items = $items;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    public static function isLocal(): bool
    {
        return self::get('app.env') === 'local';
    }

    public static function isProduction(): bool
    {
        return self::get('app.env') === 'production';
    }
}
