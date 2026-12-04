<?php

declare(strict_types=1);

use Core\Auth;
use Core\Config;
use Core\Response;
use Core\Session;
use Core\View;

/*
 * Helpers every admin screen of this site uses. The admin is this site's own code: change anything here,
 * in views/ or in public/admin/assets/ to fit the site. Core (Core\Admin\AdminRoutes) only adds the login
 * check, CSRF check and no-index headers around every /admin route.
 */

/**
 * Render a screen from app/admin/views/<view>.php inside views/layout.php.
 * @param array<string, mixed> $data
 */
function admin_render(string $view, array $data = [], string $title = 'Admin', int $status = 200): Response
{
    if (!preg_match('~^[a-z0-9_/-]+$~', $view)) {
        throw new InvalidArgumentException('Bad admin view name');
    }
    $content = View::render(__DIR__ . '/views/' . $view . '.php', $data);
    $html = View::render(__DIR__ . '/views/layout.php', [
        'title' => $title,
        'content' => $content,
        'user' => Auth::user(),
        'flash' => Session::takeFlash(),
        'siteName' => (string) Config::get('app.name', 'Site'),
    ]);
    return Response::html($html, $status);
}

/** POST-redirect-GET with a one-time message ($type 'ok' or 'error'). */
function admin_back(string $to, string $message = '', string $type = 'ok'): Response
{
    if ($message !== '') {
        Session::flash($type, $message);
    }
    return Response::redirect($to, 303);
}

/**
 * What changed between two versions of a record, for the audit log: [label => [old, new]] for each labelled
 * field whose value differs. Numbers compare by value (55 = "55.00"); flags show as Yes/No; empty shows as —;
 * long text is shortened.
 * @param array<string, mixed> $before
 * @param array<string, mixed> $after
 * @param array<string, string> $labels field => label
 * @param list<string> $flags fields that are yes/no
 * @return array<string, array{0: string, 1: string}>
 */
function admin_changes(array $before, array $after, array $labels, array $flags = []): array
{
    $show = static function (string $field, mixed $value) use ($flags): string {
        if (in_array($field, $flags, true)) {
            return (int) $value === 1 ? 'Yes' : 'No';
        }
        if ($value === null || $value === '') {
            return '—';
        }
        if (is_numeric($value)) {
            return (string) ((float) $value == (int) $value ? (int) $value : round((float) $value, 2));
        }
        $text = trim((string) $value);
        return mb_strlen($text) > 80 ? mb_substr($text, 0, 77) . '…' : $text;
    };
    $changes = [];
    foreach ($labels as $field => $label) {
        if (!array_key_exists($field, $after)) {
            continue;
        }
        $old = $show($field, $before[$field] ?? null);
        $new = $show($field, $after[$field]);
        $same = is_numeric($before[$field] ?? null) && is_numeric($after[$field])
            ? (float) $before[$field] == (float) $after[$field]
            : $old === $new && (string) ($before[$field] ?? '') === (string) ($after[$field] ?? '');
        if (!$same) {
            $changes[$label] = [$old, $new];
        }
    }
    return $changes;
}

/** URL of a file in public/admin/assets/, with a version stamp so browsers pick up edits. */
function admin_asset(string $file): string
{
    $path = BASE_PATH . '/public/admin/assets/' . $file;
    return '/admin/assets/' . encode_path($file) . (is_file($path) ? '?v=' . filemtime($path) : '');
}
