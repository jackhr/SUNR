<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {   // command line only, never over the web
    http_response_code(404);
    exit;
}

/**
 * SHA-256 of every file in core/ except MANIFEST itself, keyed by path relative to core/, sorted.
 * @return array<string, string>
 */
function core_manifest_hashes(string $core): array
{
    $hashes = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($core, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        /** @var SplFileInfo $file */
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($core) + 1));
        if (!$file->isFile() || $path === 'MANIFEST' || $file->getFilename() === '.DS_Store') {
            continue;
        }
        $hashes[$path] = hash_file('sha256', $file->getPathname());
    }
    ksort($hashes, SORT_STRING);
    return $hashes;
}

/**
 * Reads core/MANIFEST into [path => hash], or null if it is missing or malformed.
 * @return array<string, string>|null
 */
function core_manifest_read(string $core): ?array
{
    $text = @file_get_contents($core . '/MANIFEST');
    if (!is_string($text)) {
        return null;
    }
    $hashes = [];
    foreach (preg_split('/\R/', trim($text)) ?: [] as $line) {
        if (!preg_match('/^([0-9a-f]{64})  (\S.*)$/', $line, $m)) {
            return null;
        }
        $hashes[$m[2]] = $m[1];
    }
    return $hashes;
}
