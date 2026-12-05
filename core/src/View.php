<?php

declare(strict_types=1);

namespace Core;

/**
 * Renders plain PHP templates. Templates are HTML first, with <?= e($value) ?> islands.
 * Escaping helpers (e, safe_url, asset, upload, url) live in core/src/helpers.php.
 */
final class View
{
    /** Render a template file with $data as local variables and return the HTML. @param array<string, mixed> $data */
    public static function render(string $file, array $data = []): string
    {
        if (!is_file($file)) {
            throw new \RuntimeException('Template not found: ' . $file);
        }
        return (static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                require $__file;
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }
            return (string) ob_get_clean();
        })($file, $data);
    }

    /** Render app/pages/<name>.php as an HTML response. @param array<string, mixed> $data */
    public static function page(string $name, array $data = [], int $status = 200): Response
    {
        if (!preg_match('/^[a-z0-9_-]+$/', $name)) {
            throw new \InvalidArgumentException('Bad page name');
        }
        return Response::html(self::render(BASE_PATH . '/app/pages/' . $name . '.php', $data), $status);
    }
}
