<?php

declare(strict_types=1);

use Core\Request;
use Core\Response;

/*
 * Small helpers for the handlers in app/routes.php.
 */

/** The request body as a JSON object, or null (wrong content type or not JSON). */
function json_body(Request $request): ?array
{
    if (!str_starts_with(strtolower((string) ($request->server['CONTENT_TYPE'] ?? '')), 'application/json')) {
        return null;
    }
    $data = json_decode((string) file_get_contents('php://input'), true);
    return is_array($data) ? $data : null;
}

/** 301 to $to, keeping the query string. */
function old_url_redirect(Request $request, string $to): Response
{
    $query = (string) parse_url($request->uri(), PHP_URL_QUERY);
    return Response::redirect($to . ($query !== '' ? '?' . $query : ''), 301);
}
