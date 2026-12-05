<?php

declare(strict_types=1);

/*
 * Small global helpers for templates. Keep this list short.
 */

/** Escape any value for HTML text or attributes. Use for every dynamic value: <?= e($item['name']) ?> */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Only lets http(s) and site-relative URLs through; anything else (javascript:, data:, //host) becomes "#".
 * Still escape the result: href="<?= e(safe_url($url)) ?>"
 */
function safe_url(mixed $url): string
{
    $url = trim((string) $url);
    return preg_match('~^(https?://|/(?!/))~i', $url) ? $url : '#';
}

/** URL of a design file in public/assets/, with a version stamp so browsers pick up edits. */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = BASE_PATH . '/public/assets/' . $path;
    $version = is_file($file) ? '?v=' . filemtime($file) : '';
    return '/assets/' . encode_path($path) . $version;
}

/** URL of client content in public/uploads/ (server-only files). */
function upload(string $path): string
{
    return '/uploads/' . encode_path(ltrim($path, '/'));
}

/** Absolute URL on the canonical site (APP_URL), for canonical and Open Graph tags. */
function url(string $path = '/'): string
{
    return rtrim((string) Core\Config::get('app.url', ''), '/') . '/' . ltrim($path, '/');
}

/** The hidden CSRF input for admin forms. */
function csrf_field(): string
{
    return Core\Csrf::field();
}

/** rawurlencode each segment of a path, keeping the slashes. */
function encode_path(string $path): string
{
    return implode('/', array_map('rawurlencode', explode('/', $path)));
}
