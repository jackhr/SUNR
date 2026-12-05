<?php

declare(strict_types=1);

/*
 * Checks that this repo matches the Tropical Studios site standard (core/STANDARD.md). Exits 1 with a
 * list of problems, or 0 with "Layout OK". Needs no database and no .env.
 *
 *   php core/bin/check-layout.php
 */

if (PHP_SAPI !== 'cli') {   // command line only, never over the web
    http_response_code(404);
    exit;
}

require __DIR__ . '/manifest-lib.php';

$root = dirname(__DIR__, 2);
chdir($root);
$problems = [];

$site = is_file('site.json') ? json_decode((string) file_get_contents('site.json'), true) : null;
if (!is_array($site)) {
    $problems[] = 'site.json is missing or is not valid JSON.';
    $site = [];
}
$usesDatabase = (bool) ($site['database'] ?? true);
$hasAdmin = (bool) ($site['admin'] ?? true);

// 1. Required files and folders.
$required = [
    'public/index.php', 'public/.htaccess', 'public/robots.txt', 'public/assets/', 'public/uploads/.gitkeep',
    'app/bootstrap.php', 'app/routes.php', 'app/redirects.php', 'app/pages/', 'app/partials/',
    'core/VERSION', 'core/MANIFEST', 'core/STANDARD.md', 'core/bootstrap.php', 'config/config.php',
    'storage/.gitkeep', 'site.json', '.env.example', '.gitignore', 'README.md', '.github/workflows/ci.yml', '.htaccess',
];
if ($usesDatabase) {
    array_push($required, 'app/data/', 'database/migrations/', 'database/seeds/');
}
if ($hasAdmin) {
    array_push($required, 'public/admin/index.php', 'app/admin/routes.php', 'app/admin/views/layout.php');
}
foreach ($required as $path) {
    $ok = str_ends_with($path, '/') ? is_dir($path) : is_file($path);
    if (!$ok) {
        $problems[] = "Missing required " . (str_ends_with($path, '/') ? 'folder' : 'file') . ": $path";
    }
}
// The root .htaccess refuses everything, so a document root pointed at the repo root by mistake exposes nothing.
if (is_file('.htaccess') && !preg_match('/^RewriteRule \^ - \[F\]$/m', (string) file_get_contents('.htaccess'))) {
    $problems[] = '.htaccess (repo root) must refuse every request: RewriteRule ^ - [F] (copy it from the boilerplate).';
}
foreach (['name', 'repo', 'domain', 'staging_domain', 'cpanel_user', 'php', 'database', 'admin', 'exceptions'] as $key) {
    if (!array_key_exists($key, $site)) {
        $problems[] = "site.json is missing \"$key\".";
    }
}

// Declared exceptions: [{"name": "...", "path"?: "lib/...", "why": "..."}].
$exceptionNames = [];
$exceptionPaths = [];
if (isset($site['exceptions'])) {
    if (!is_array($site['exceptions']) || !array_is_list($site['exceptions'])) {
        $problems[] = 'site.json "exceptions" must be a list.';
    } else {
        foreach ($site['exceptions'] as $i => $ex) {
            if (!is_array($ex) || !is_string($ex['name'] ?? null) || trim((string) ($ex['why'] ?? '')) === '') {
                $problems[] = "site.json exceptions[$i] needs a \"name\" and a \"why\".";
                continue;
            }
            $exceptionNames[] = $ex['name'];
            if (isset($ex['path'])) {
                $exceptionPaths[] = rtrim((string) $ex['path'], '/');
            }
        }
    }
}

// 2. No package managers, frameworks or undeclared third-party code.
foreach (['vendor', 'node_modules'] as $dir) {
    if (is_dir($dir)) {
        $problems[] = "$dir/ must not exist (no external packages).";
    }
}
if (is_dir('lib')) {
    foreach (glob('lib/*', GLOB_ONLYDIR) ?: [] as $dir) {
        if (!in_array($dir, $exceptionPaths, true)) {
            $problems[] = "$dir is third-party code that is not declared in site.json \"exceptions\" (with \"path\").";
        }
    }
}
if (is_dir('frontend')) {
    $pkg = is_file('frontend/package.json') ? json_decode((string) file_get_contents('frontend/package.json'), true) : null;
    if (!is_array($pkg)) {
        $problems[] = 'frontend/package.json is missing or is not valid JSON.';
    } else {
        foreach (array_keys((array) ($pkg['dependencies'] ?? [])) as $dep) {
            if (!in_array($dep, ['react', 'react-dom'], true) && !in_array($dep, $exceptionNames, true)) {
                $problems[] = "frontend/package.json: runtime dependency \"$dep\" is not declared in site.json \"exceptions\" (build tools belong in devDependencies).";
            }
        }
    }
}

// 2b. core/ matches its release (never edited inside a site).
$expected = core_manifest_read($root . '/core');
if ($expected === null) {
    $problems[] = 'core/MANIFEST is missing or unreadable.';
} else {
    $actual = core_manifest_hashes($root . '/core');
    foreach ($expected as $path => $hash) {
        if (!isset($actual[$path])) {
            $problems[] = "core/$path is missing (core must match core/MANIFEST).";
        } elseif ($actual[$path] !== $hash) {
            $problems[] = "core/$path has been changed inside this site; change core in the core repo instead.";
        }
    }
    foreach (array_diff_key($actual, $expected) as $path => $_) {
        $problems[] = "core/$path is not part of core (core must match core/MANIFEST).";
    }
}

// 3. Files in git (tracked, plus new files that are not ignored).
$files = [];
$listing = shell_exec('git ls-files -z --cached --others --exclude-standard 2>/dev/null');
if (!is_string($listing) || $listing === '') {
    $problems[] = 'Could not list files with git (is this a git checkout?).';
} else {
    $files = array_values(array_unique(array_filter(explode("\0", $listing), 'strlen')));
}

$infoCall = 'php' . 'info(';           // split so this script does not flag itself
$lfsHeader = 'version https://git-lfs.github.com/spec/v1';
foreach ($files as $file) {
    if (!is_file($file)) {
        continue;                        // staged deletion
    }
    $base = basename($file);
    if (in_array($base, ['composer.json', 'composer.lock'], true)) {
        $problems[] = "$file must not exist (no Composer).";
    }
    if (in_array($base, ['package.json', 'package-lock.json'], true) && !in_array($file, ['frontend/package.json', 'frontend/package-lock.json'], true)) {
        $problems[] = "$file: the only package.json allowed is frontend/package.json.";
    }
    if (str_starts_with($file, 'public/build/')) {
        $problems[] = "$file is build output and must not be in git (add /public/build/ to .gitignore).";
    }
    if (preg_match('~^(app|public)/.*\.(php|html?)$~', $file) && preg_match('~(src|href)=["\']https?://[^"\']*\.(js|css|woff2?|ttf|otf)\b~i', (string) file_get_contents($file), $cdn)) {
        $problems[] = "$file loads $cdn[0] from another site; self-host it.";
    }
    if (preg_match('~(^|/)(vendor|node_modules)/~', $file)) {
        $problems[] = "$file is inside a vendor/node_modules folder.";
    }
    $size = filesize($file);
    if ($size > 10 * 1024 * 1024) {
        $problems[] = sprintf('%s is %.1f MB; files in git must be under 10 MB (put it in public/uploads/ on the server).', $file, $size / 1048576);
    }
    $head = (string) file_get_contents($file, false, null, 0, 200);
    if (str_starts_with($head, $lfsHeader)) {
        $problems[] = "$file is a Git LFS pointer; LFS is not used.";
    }
    if (str_starts_with($file, 'public/') && preg_match('/\.(php\d?|phtml|phar)$/i', $file)
        && !in_array($file, ['public/index.php', 'public/admin/index.php'], true)) {
        $problems[] = "$file: the only PHP files allowed in public/ are index.php and admin/index.php.";
    }
    if (preg_match('#^(core|app)/bin/[^/]+\.php$#', $file) && !str_contains((string) file_get_contents($file), "PHP_SAPI !== 'cli'")) {
        $problems[] = "$file: command-line scripts must start with: if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }";
    }
    if (preg_match('/\.(php|phtml|inc|html?)$/i', $file) && str_contains((string) file_get_contents($file), $infoCall)) {
        $problems[] = "$file calls " . $infoCall . ') — remove it.';
    }
    if ($base === '.gitattributes' && str_contains((string) file_get_contents($file), 'filter=lfs')) {
        $problems[] = "$file contains Git LFS rules (filter=lfs).";
    }
    if ($file === '.env' || str_starts_with($file, 'public/uploads/') && $base !== '.gitkeep' || str_starts_with($file, 'storage/') && $base !== '.gitkeep') {
        $problems[] = "$file is server-only and must not be in git.";
    }
}

// 4. README uses the standard headings.
if (is_file('README.md')) {
    $readme = (string) file_get_contents('README.md');
    foreach (['What this site is', 'Where it lives', 'How to edit content', 'Running it locally', 'Deploying', 'Server-only data and backups', 'Database'] as $heading) {
        if (!preg_match('/^#{1,3}\s*(\d+\.\s*)?' . preg_quote($heading, '/') . '\s*$/mi', $readme)) {
            $problems[] = "README.md is missing the heading \"$heading\".";
        }
    }
}

if ($problems !== []) {
    fwrite(STDERR, "Layout check failed:\n  - " . implode("\n  - ", $problems) . "\n");
    exit(1);
}
echo "Layout OK (" . count($files) . " files checked).\n";
