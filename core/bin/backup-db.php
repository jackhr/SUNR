<?php

declare(strict_types=1);

/*
 * Dumps this site's database to storage/backups/<date>-<label>.sql.gz and keeps the newest 10.
 * Used by core/bin/deploy.sh before every deploy; can be run by hand.
 *
 *   php core/bin/backup-db.php [label]
 *
 * Needs only the site's own database user (SELECT on its database): no LOCK TABLES, TRIGGER or PROCESS.
 */

if (PHP_SAPI !== 'cli') {   // command line only, never over the web
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

use Core\Config;

$label = preg_replace('/[^A-Za-z0-9_-]/', '', $argv[1] ?? 'manual') ?: 'manual';
$dir = BASE_PATH . '/storage/backups';
if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "Cannot create $dir\n");
    exit(1);
}

// Credentials go in a private temp file, never on the command line (where other users could see them).
$cnf = tempnam(sys_get_temp_dir(), 'dbbk');
chmod($cnf, 0600);
$q = static fn (string $v): string => '"' . addcslashes($v, "\\\"") . '"';
file_put_contents($cnf, "[client]\n"
    . 'host=' . $q((string) Config::get('db.host', 'localhost')) . "\n"
    . 'port=' . (int) Config::get('db.port', 3306) . "\n"
    . 'user=' . $q((string) Config::get('db.user', '')) . "\n"
    . 'password=' . $q((string) Config::get('db.password', '')) . "\n");

$file = $dir . '/' . date('Ymd-His') . '-' . $label . '.sql.gz';
$cmd = 'set -o pipefail; mysqldump --defaults-extra-file=' . escapeshellarg($cnf)
    . ' --single-transaction --skip-lock-tables --skip-triggers --no-tablespaces --default-character-set=utf8mb4 '
    . escapeshellarg((string) Config::get('db.name', '')) . ' | gzip -9 > ' . escapeshellarg($file);
exec('bash -c ' . escapeshellarg($cmd) . ' 2>&1', $output, $status);
unlink($cnf);

if ($status !== 0 || !is_file($file) || filesize($file) < 100) {
    @unlink($file);
    fwrite(STDERR, "Backup failed:\n" . implode("\n", $output) . "\n");
    exit(1);
}
chmod($file, 0600);

$all = glob($dir . '/*.sql.gz') ?: [];
rsort($all);
foreach (array_slice($all, 10) as $old) {
    unlink($old);
}
echo 'Backed up to storage/backups/' . basename($file) . ' (' . round(filesize($file) / 1024) . " KB)\n";
