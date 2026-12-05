<?php

declare(strict_types=1);

namespace Core;

/**
 * Applies core/migrations/*.sql, then database/migrations/*.sql, in filename order, once each.
 * Applied files are recorded in schema_migrations as "core/0001_x.sql" or "site/0001_x.sql".
 * A failing file stops the run. MySQL cannot roll back DDL, so keep one change per file, and keep
 * every migration additive: old code may run against the new schema for a moment during a deploy.
 */
final class Migrator
{
    /** @var array<string, string> prefix => folder */
    private array $sets;

    /** @param callable(string): void $out */
    public function __construct(private $out)
    {
        $this->sets = [
            'core/' => BASE_PATH . '/core/migrations',
            'site/' => BASE_PATH . '/database/migrations',
        ];
    }

    /** @return list<array{version: string, file: string}> */
    public function pending(): array
    {
        $this->ensureTable();
        $applied = array_column(Db::all('SELECT version FROM schema_migrations'), 'version', 'version');
        $pending = [];
        foreach ($this->sets as $prefix => $dir) {
            $files = glob($dir . '/*.sql') ?: [];
            sort($files, SORT_STRING);
            foreach ($files as $file) {
                $version = $prefix . basename($file);
                if (!isset($applied[$version])) {
                    $pending[] = ['version' => $version, 'file' => $file];
                }
            }
        }
        return $pending;
    }

    public function run(bool $dryRun = false): int
    {
        $pending = $this->pending();
        if ($pending === []) {
            ($this->out)('Nothing to migrate.');
            return 0;
        }
        foreach ($pending as $migration) {
            if ($dryRun) {
                ($this->out)('Would apply ' . $migration['version']);
                continue;
            }
            ($this->out)('Applying ' . $migration['version'] . ' …');
            Db::script((string) file_get_contents($migration['file']));
            $this->record($migration['version']);
        }
        ($this->out)(($dryRun ? 'Dry run: ' : '') . count($pending) . ' migration(s).');
        return count($pending);
    }

    /**
     * Records a migration as applied without running it. For an existing live database whose tables
     * already match the baseline file (e.g. site/0001_baseline.sql).
     */
    public function markApplied(string $version): void
    {
        $known = array_column($this->pending(), 'version');
        if (!in_array($version, $known, true)) {
            throw new \RuntimeException($version . ' is not a pending migration.');
        }
        $this->record($version);
        ($this->out)('Marked ' . $version . ' as applied (not run).');
    }

    private function record(string $version): void
    {
        Db::exec('INSERT INTO schema_migrations (version, applied_at) VALUES (?, ?)', [$version, date('Y-m-d H:i:s')]);
    }

    private function ensureTable(): void
    {
        Db::script(
            'CREATE TABLE IF NOT EXISTS schema_migrations ('
            . ' version VARCHAR(191) NOT NULL PRIMARY KEY,'
            . ' applied_at DATETIME NOT NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }
}
