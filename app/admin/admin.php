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

/**
 * Sorting a long (paged) list on the server, from ?sort=<column>&dir=asc|desc. Only the listed columns are
 * accepted, so the SQL below is never built from what the browser sent.
 *
 * @param array<string, array{0: list<string>, 1: 'asc'|'desc'}> $columns key => [SQL expressions, first direction]
 * @param string $tieBreak SQL appended last so pages stay stable (e.g. "o.id DESC")
 * @return array{key: string, dir: string, sql: string, columns: array<string, array{0: list<string>, 1: string}>}
 */
function admin_sort(\Core\Request $request, array $columns, string $default, string $tieBreak): array
{
    $key = $request->query('sort');
    if (!isset($columns[$key])) {
        $key = $default;
    }
    $dir = in_array($request->query('dir'), ['asc', 'desc'], true) ? $request->query('dir') : $columns[$key][1];
    $sql = implode(', ', array_map(static fn (string $expr): string => $expr . ' ' . strtoupper($dir), $columns[$key][0]));
    return ['key' => $key, 'dir' => $dir, 'sql' => $sql . ', ' . $tieBreak, 'columns' => $columns];
}

/**
 * A sortable column heading for a list sorted by admin_sort(): a link that sorts by this column (or flips the
 * direction when it is already the sort). $base is the list's URL with any filter, e.g. "/admin/bookings?show=open".
 * @param array{key: string, dir: string, columns: array<string, array{0: list<string>, 1: string}>} $sort
 */
function admin_sort_th(string $label, string $key, array $sort, string $base): string
{
    $on = $sort['key'] === $key;
    $dir = $on ? ($sort['dir'] === 'asc' ? 'desc' : 'asc') : $sort['columns'][$key][1];
    $url = $base . (str_contains($base, '?') ? '&' : '?') . 'sort=' . rawurlencode($key) . '&dir=' . $dir;
    $ariaSort = $on ? ($sort['dir'] === 'asc' ? 'ascending' : 'descending') : 'none';
    return '<th aria-sort="' . $ariaSort . '"><a class="th-sort' . ($on ? ' current' : '') . '" href="' . e($url) . '" data-swap'
        . ($on ? ' data-dir="' . e($sort['dir']) . '"' : '') . '>' . e($label) . '</a></th>';
}

/** The list URL with its sort, for the page links: "<base>[?|&]sort=…&dir=…&page=". */
function admin_sorted_page_url(string $base, array $sort): string
{
    return $base . (str_contains($base, '?') ? '&' : '?') . 'sort=' . rawurlencode($sort['key']) . '&dir=' . $sort['dir'] . '&page=';
}

/** URL of a file in public/admin/assets/, with a version stamp so browsers pick up edits. */
function admin_asset(string $file): string
{
    $path = BASE_PATH . '/public/admin/assets/' . $file;
    return '/admin/assets/' . encode_path($file) . (is_file($path) ? '?v=' . filemtime($path) : '');
}
