<?php

declare(strict_types=1);

namespace Core;

/**
 * The deploy doorbell at POST /_deploy. GitHub Actions rings it after the checks job passed; it starts
 * core/bin/deploy.sh in the background for THIS checkout and returns at once. It decides nothing:
 * deploy.sh still verifies every rule against GitHub (checks passed; on main, a merged pull request from
 * staging that matches staging), so a forged or replayed ring can at worst trigger a check that finds
 * nothing to deploy. Requests must still be signed with DEPLOY_SECRET from .env:
 *
 *   body:    {"action": "ring" | "status", "sha": "<40 hex>", "ts": <unix time>}
 *   header:  X-Deploy-Signature: sha256=<hex HMAC-SHA256 of the body with DEPLOY_SECRET>
 *
 * "status" returns the checkout's current commit and the last deploy result, so the workflow can wait
 * for the deploy and fail visibly on GitHub when it does not go through. Without DEPLOY_SECRET, or for
 * anything that is not a signed POST, the path is a plain 404.
 */
final class Deploy
{
    public const PATH = '/_deploy';
    private const MAX_SKEW = 300;
    private const MIN_RING_INTERVAL = 5;

    public static function handle(Request $request): Response
    {
        $secret = (string) Env::get('DEPLOY_SECRET', '');
        if ($request->method !== 'POST' || strlen($secret) < 32) {
            return Response::notFound();
        }

        $body = (string) file_get_contents('php://input', false, null, 0, 2048);
        $given = (string) ($request->server['HTTP_X_DEPLOY_SIGNATURE'] ?? '');
        if (!hash_equals('sha256=' . hash_hmac('sha256', $body, $secret), $given)) {
            return Response::notFound();
        }

        $data = json_decode($body, true);
        $action = is_array($data) ? ($data['action'] ?? '') : '';
        $sha = is_array($data) ? (string) ($data['sha'] ?? '') : '';
        $ts = is_array($data) ? (int) ($data['ts'] ?? 0) : 0;
        if (!in_array($action, ['ring', 'status'], true) || !preg_match('/^[0-9a-f]{40}$/', $sha) || abs(time() - $ts) > self::MAX_SKEW) {
            return self::json(['error' => 'bad request'], 400);
        }

        return $action === 'ring' ? self::ring() : self::status();
    }

    private static function ring(): Response
    {
        if (!function_exists('exec') || in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
            return self::json(['error' => 'PHP exec() is disabled on this server; deploys still run from cron'], 500);
        }
        $stamp = BASE_PATH . '/storage/deploy-rang';
        if (is_file($stamp) && time() - (int) filemtime($stamp) < self::MIN_RING_INTERVAL) {
            return self::json(['ok' => true, 'note' => 'rang recently'], 202);
        }
        @touch($stamp);

        $script = BASE_PATH . '/core/bin/deploy.sh';
        exec('nohup /bin/bash ' . escapeshellarg($script) . ' > /dev/null 2>&1 &');
        return self::json(['ok' => true], 202);
    }

    private static function status(): Response
    {
        $head = trim((string) shell_exec('git -C ' . escapeshellarg(BASE_PATH) . ' rev-parse HEAD 2>/dev/null'));

        $lines = is_file(BASE_PATH . '/storage/deploy-status')
            ? explode("\n", (string) file_get_contents(BASE_PATH . '/storage/deploy-status'), 3)
            : [];

        $running = false;
        $lock = @fopen(BASE_PATH . '/storage/deploy.lock', 'c');
        if ($lock !== false) {
            $running = !flock($lock, LOCK_EX | LOCK_NB);
            if (!$running) {
                flock($lock, LOCK_UN);
            }
            fclose($lock);
        }

        return self::json([
            'head' => $head,
            'running' => $running,
            'state' => $lines[0] ?? '',
            'sha' => $lines[1] ?? '',
            'message' => trim($lines[2] ?? ''),
        ]);
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status)
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
