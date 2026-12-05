<?php

declare(strict_types=1);

/*
 * One-off: put the old site's vehicle photos into public/uploads/vehicles/, where this version keeps them:
 *
 *   assets/images/vehicles/<name>.avif  →  public/uploads/vehicles/700/<name>.avif       (shown on the site)
 *   assets/images/vehicles/<name>.jpg   →  public/uploads/vehicles/original/<name>.jpg   (kept as the original)
 *
 * Then checks that every vehicle in the database has its photo. Run it after `php core/bin/migrate.php`.
 * Safe to run again: files already there are left alone (use --force to replace them).
 *
 *   php app/bin/import-vehicle-photos.php [--dry-run] [--force]                     from GitHub (default)
 *   php app/bin/import-vehicle-photos.php /path/to/old/site [--dry-run] [--force]   from a folder on this server
 *
 * From GitHub: the old site kept its images in Git LFS, so a plain clone only has small placeholder files. GitHub
 * serves the real files over HTTPS (media.githubusercontent.com), taken from the last commit before the move;
 * no git-lfs is needed. From a folder: give the one the live site is served from (it contains
 * assets/images/vehicles/). Nothing at the source is changed.
 */

if (PHP_SAPI !== 'cli') {   // command line only, never over the web
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

use Core\Db;

$args = array_slice($argv, 1);
$dryRun = in_array('--dry-run', $args, true);
$force = in_array('--force', $args, true);
$paths = array_values(array_filter($args, static fn (string $a): bool => !str_starts_with($a, '--')));

if (count($paths) > 1) {
    fwrite(STDERR, "Usage: php app/bin/import-vehicle-photos.php [/path/to/old/site] [--dry-run] [--force]\n");
    exit(1);
}

if ($paths === []) {
    $from = vehicle_photos_from_github();
} else {
    $from = rtrim($paths[0], '/') . '/assets/images/vehicles';
    if (!is_dir($from)) {
        fwrite(STDERR, "No folder at $from\nGive the folder the live site is served from (the one containing assets/images/vehicles/).\n");
        exit(1);
    }
}

$to = BASE_PATH . '/public/uploads/vehicles';
$targets = ['avif' => "$to/700", 'jpg' => "$to/original"];

/** True when the file is a real image, not a Git LFS pointer (a small text file starting "version https://git-lfs"). */
$isRealImage = static function (string $file): bool {
    $head = (string) file_get_contents($file, false, null, 0, 64);
    return filesize($file) > 1024 && !str_starts_with($head, 'version https://git-lfs');
};

$copied = 0;
$skipped = 0;
$problems = 0;

foreach (scandir($from) ?: [] as $file) {
    $source = "$from/$file";
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if ($file[0] === '.' || !is_file($source) || !isset($targets[$ext])) {
        continue;   // skips the archive-2024-06-12 folder and anything that is not .avif/.jpg
    }
    if (!$isRealImage($source)) {
        echo "PROBLEM  $file is not a real image (a Git LFS placeholder or empty file): not copied\n";
        $problems++;
        continue;
    }
    $target = $targets[$ext] . '/' . $file;
    if (is_file($target) && !$force) {
        echo "exists   " . substr($target, strlen(BASE_PATH) + 1) . "\n";
        $skipped++;
        continue;
    }
    echo ($dryRun ? "would copy " : "copy     ") . "$file → " . substr($target, strlen(BASE_PATH) + 1) . "\n";
    if (!$dryRun) {
        if (!is_dir($targets[$ext]) && !mkdir($targets[$ext], 0755, true)) {
            fwrite(STDERR, "Could not create {$targets[$ext]}\n");
            exit(1);
        }
        if (!copy($source, $target)) {
            fwrite(STDERR, "Could not copy $source\n");
            exit(1);
        }
        chmod($target, 0644);
    }
    $copied++;
}

echo "\n" . ($dryRun ? 'Would copy' : 'Copied') . " $copied, already there $skipped, problems $problems.\n\n";

// Every vehicle should now have its photo (vehicles.image comes from migration 0002).
try {
    $vehicles = Db::all('SELECT id, name, showing, image FROM vehicles ORDER BY id');
} catch (Throwable $e) {
    echo "Could not check the vehicles table (" . $e->getMessage() . "). Has `php core/bin/migrate.php` been run?\n";
    exit(1);
}
$missing = 0;
foreach ($vehicles as $v) {
    $image = (string) ($v['image'] ?? '');
    $ok = $image !== '' && (is_file("$to/700/$image") || ($dryRun && is_file("$from/$image")));
    printf("%-3s %-28s %-28s %s\n", $v['id'], $v['name'] . ($v['showing'] ? '' : ' (hidden)'), $image ?: '(no image set)', $ok ? 'OK' : 'MISSING');
    $missing += $ok ? 0 : 1;
}
echo $missing === 0
    ? "\nAll vehicles have a photo.\n"
    : "\n$missing vehicle(s) have no photo: upload one in the admin (Vehicles → the vehicle → Photo).\n";
exit($problems > 0 || $missing > 0 ? 1 : 0);

/**
 * Downloads the old site's vehicle photos (assets/images/vehicles/*.avif and *.jpg, as they were before the move) into a
 * temporary folder and returns its path. Uses GitHub's API to list the folder and its media host for the real
 * LFS files.
 */
function vehicle_photos_from_github(): string
{
    $repo = 'jackhr/SUNR';
    $ref = '22bacb17d94aee4c0b962a865dc0851bb013afb8';   // last commit with the old assets/ folder (main no longer has it after the move)
    $folder = 'assets/images/vehicles';
    $get = static function (string $url): string {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_USERAGENT => 'import-vehicle-photos',
            CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if (!is_string($body) || $status !== 200) {
            fwrite(STDERR, "Download failed ($status $error): $url\n");
            exit(1);
        }
        return $body;
    };

    echo "Downloading from GitHub ($repo, commit " . substr($ref, 0, 7) . ", $folder)...\n";
    $list = json_decode($get("https://api.github.com/repos/$repo/contents/$folder?ref=$ref"), true);
    if (!is_array($list)) {
        fwrite(STDERR, "Could not read the folder list from GitHub.\n");
        exit(1);
    }
    $dir = sys_get_temp_dir() . '/sunr-vehicle-photos-' . bin2hex(random_bytes(4));
    if (!mkdir($dir, 0700)) {
        fwrite(STDERR, "Could not create $dir\n");
        exit(1);
    }
    register_shutdown_function(static function () use ($dir): void {
        foreach (glob("$dir/*") ?: [] as $f) {
            unlink($f);
        }
        rmdir($dir);
    });
    foreach ($list as $entry) {
        $name = (string) ($entry['name'] ?? '');
        if (($entry['type'] ?? '') !== 'file' || !preg_match('/^[A-Za-z0-9._-]+\.(avif|jpg)$/i', $name)) {
            continue;   // skips the archive-2024-06-12 folder and anything that is not .avif/.jpg
        }
        file_put_contents("$dir/$name", $get("https://media.githubusercontent.com/media/$repo/$ref/$folder/" . rawurlencode($name)));
    }
    echo "\n";
    return $dir;
}
