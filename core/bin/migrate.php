<?php

declare(strict_types=1);

/*
 * Apply pending database migrations (core/migrations, then database/migrations).
 *
 *   php core/bin/migrate.php                 apply everything pending
 *   php core/bin/migrate.php --dry-run       list what would run
 *   php core/bin/migrate.php --mark-applied=site/0001_baseline.sql
 *        record a migration as applied without running it (for an existing database whose
 *        tables already match that file — e.g. the baseline on a live site)
 */

if (PHP_SAPI !== 'cli') {   // command line only, never over the web
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

$options = getopt('', ['dry-run', 'mark-applied:']);
$migrator = new Core\Migrator(static function (string $line): void {
    echo $line, PHP_EOL;
});

try {
    if (isset($options['mark-applied'])) {
        $migrator->markApplied((string) $options['mark-applied']);
    } else {
        $migrator->run(isset($options['dry-run']));
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
