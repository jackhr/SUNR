<?php

declare(strict_types=1);

namespace Core;

/**
 * Reads a .env file: KEY=value lines, # comments, optional "export ", single or double quotes.
 * Real environment variables win over the file, so a server or CI can override a value.
 */
final class Env
{
    /** @var array<string, string> */
    private static array $values = [];

    public static function load(string $file): void
    {
        self::$values = is_file($file) ? self::parse((string) file_get_contents($file)) : [];
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $real = getenv($key);
        if ($real !== false) {
            return $real;
        }
        return self::$values[$key] ?? $default;
    }

    /** @return array<string, string> */
    public static function parse(string $text): array
    {
        $values = [];
        foreach (preg_split('/\r\n|\n|\r/', $text) as $number => $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = ltrim(substr($line, 7));
            }
            if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $m)) {
                throw new \RuntimeException('.env line ' . ($number + 1) . ' is not KEY=value');
            }
            $values[$m[1]] = self::value($m[2]);
        }
        return $values;
    }

    private static function value(string $raw): string
    {
        if ($raw === '') {
            return '';
        }
        $quote = $raw[0];
        if ($quote === '"' || $quote === "'") {
            $end = strrpos($raw, $quote);
            if ($end === 0) {
                throw new \RuntimeException('.env value is missing its closing quote');
            }
            $inner = substr($raw, 1, $end - 1);
            if ($quote === "'") {
                return $inner;
            }
            return strtr($inner, ['\\n' => "\n", '\\r' => "\r", '\\t' => "\t", '\\"' => '"', '\\\\' => '\\']);
        }
        // Unquoted: an inline comment starts at " #".
        $hash = strpos($raw, ' #');
        return rtrim($hash === false ? $raw : substr($raw, 0, $hash));
    }
}
