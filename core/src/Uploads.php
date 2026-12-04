<?php

declare(strict_types=1);

namespace Core;

/**
 * Image uploads. Every upload is checked with getimagesize, decoded and re-encoded with GD (which drops
 * anything hidden in the file, including metadata), saved under a random name, and written at each width:
 *
 *   <dir>/original/<base>.jpg      full size, always JPEG (server-only master; quick to write at any size)
 *   <dir>/<width>/<base>.<ext>     one per width, never upscaled, in the chosen format
 *
 * Formats for the widths: 'jpeg' (default), 'webp' or 'avif'. If the server's GD cannot write the chosen format
 * it falls back (avif → webp → jpeg), so an upload never fails because of the format. saveImage() returns the
 * width file name ("<base>.<ext>"); the master is always "<base>.jpg".
 */
final class Uploads
{
    private const MAX_PIXELS = 60_000_000;
    /** Format => [file extension, default quality]. The qualities look about the same to the eye. */
    private const FORMATS = ['avif' => ['avif', 50], 'webp' => ['webp', 80], 'jpeg' => ['jpg', 82]];
    private const FALLBACK = ['avif' => 'webp', 'webp' => 'jpeg'];

    /**
     * Turns $_FILES[$field] (single or multiple) into a list of single-file arrays.
     * @param array<string, mixed> $files
     * @return list<array{name: string, tmp_name: string, error: int, size: int}>
     */
    public static function files(array $files, string $field): array
    {
        $entry = $files[$field] ?? null;
        if (!is_array($entry) || !isset($entry['tmp_name'])) {
            return [];
        }
        if (!is_array($entry['tmp_name'])) {
            return $entry['error'] === UPLOAD_ERR_NO_FILE ? [] : [self::one($entry, null)];
        }
        $list = [];
        foreach (array_keys($entry['tmp_name']) as $i) {
            if (($entry['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $list[] = self::one($entry, $i);
            }
        }
        return $list;
    }

    /**
     * Validates and stores one uploaded image. Returns the new file name (e.g. "3f9a…c1.avif").
     * $quality null = the format's default. $format: 'jpeg', 'webp' or 'avif' (see the class comment).
     * @param array{name: string, tmp_name: string, error: int, size: int} $file
     * @param list<int> $widths
     */
    public static function saveImage(array $file, string $dir, array $widths, int $maxBytes, ?int $quality = null, string $format = 'jpeg'): string
    {
        if (!isset(self::FORMATS[$format])) {
            throw new \InvalidArgumentException('Unknown image format ' . $format);
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new UploadError(self::errorMessage($file['error']));
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new UploadError('That file did not arrive as an upload.');
        }
        if ($file['size'] <= 0 || $file['size'] > $maxBytes) {
            throw new UploadError('Each photo must be smaller than ' . round($maxBytes / 1048576) . ' MB.');
        }

        $readable = self::readableTypes();
        $info = @getimagesize($file['tmp_name']);
        if ($info === false || !isset($readable[$info[2]])) {
            throw new UploadError('Only ' . implode(', ', array_slice($readable, 0, -1)) . ' and ' . end($readable) . ' images can be uploaded.');
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new UploadError('That image is too large (over 60 megapixels).');
        }

        $previousLimit = ini_get('memory_limit');
        ini_set('memory_limit', '1024M');
        try {
            $image = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($file['tmp_name']),
                IMAGETYPE_PNG => @imagecreatefrompng($file['tmp_name']),
                IMAGETYPE_WEBP => @imagecreatefromwebp($file['tmp_name']),
                default => @imagecreatefromavif($file['tmp_name']),   // only reached when readableTypes() allowed it
            };
            if ($image === false) {
                throw new UploadError('That image could not be read.');
            }
            if ($info[2] === IMAGETYPE_JPEG) {
                $image = self::applyExifOrientation($image, $file['tmp_name']);
            }
            $image = self::flatten($image);

            $base = bin2hex(random_bytes(12));
            self::write($image, $dir . '/original', $base . '.jpg', 'jpeg', 90);
            $sourceWidth = imagesx($image);
            $format = self::writableFormat($format);
            $written = [];
            try {
                foreach ($widths as $i => $width) {
                    $scaled = $width < $sourceWidth ? self::resize($image, $width) : $image;
                    if ($scaled === false) {
                        throw new UploadError('That image could not be resized.');
                    }
                    while (true) {
                        [$ext, $defaultQuality] = self::FORMATS[$format];
                        try {
                            self::write($scaled, $dir . '/' . $width, $base . '.' . $ext, $format, $quality ?? $defaultQuality);
                            $written[] = $dir . '/' . $width . '/' . $base . '.' . $ext;
                            break;
                        } catch (\RuntimeException $e) {
                            // GD can claim a format and then fail to encode it. The format is settled on the
                            // first width, so only fall back there; a later failure is a real write error.
                            if ($i !== array_key_first($widths) || !isset(self::FALLBACK[$format])) {
                                throw $e;
                            }
                            $format = self::writableFormat(self::FALLBACK[$format]);
                        }
                    }
                    if ($scaled !== $image) {
                        imagedestroy($scaled);
                    }
                }
            } catch (\Throwable $e) {
                foreach ($written as $done) {
                    @unlink($done);
                }
                @unlink($dir . '/original/' . $base . '.jpg');
                throw $e;
            }
            imagedestroy($image);
            return $base . '.' . self::FORMATS[$format][0];
        } finally {
            ini_set('memory_limit', (string) $previousLimit);
        }
    }

    /**
     * Deletes a stored image (the name saveImage returned) from every width folder, and its master from original/
     * (original/<base>.jpg; older uploads used the same name everywhere). @param list<int> $widths
     */
    public static function deleteImage(string $dir, string $name, array $widths): void
    {
        if (basename($name) !== $name || $name === '' || $name[0] === '.') {
            throw new \InvalidArgumentException('Bad file name');
        }
        $paths = array_map(static fn (int|string $w): string => $dir . '/' . $w . '/' . $name, $widths);
        $paths[] = $dir . '/original/' . $name;
        $paths[] = $dir . '/original/' . pathinfo($name, PATHINFO_FILENAME) . '.jpg';
        foreach (array_unique($paths) as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** The upload types this server's GD can read: IMAGETYPE_* => name. @return array<int, string> */
    private static function readableTypes(): array
    {
        $types = [IMAGETYPE_JPEG => 'JPEG', IMAGETYPE_PNG => 'PNG', IMAGETYPE_WEBP => 'WebP'];
        if (defined('IMAGETYPE_AVIF') && function_exists('imagecreatefromavif')) {
            $types[IMAGETYPE_AVIF] = 'AVIF';
        }
        return $types;
    }

    /** The requested format, or the first fallback this server's GD can write. */
    private static function writableFormat(string $format): string
    {
        while (isset(self::FALLBACK[$format]) && !function_exists('image' . $format)) {
            $format = self::FALLBACK[$format];
        }
        return $format;
    }

    private static function write(\GdImage $image, string $dir, string $name, string $format, int $quality): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create ' . $dir);
        }
        $path = $dir . '/' . $name;
        if ($format === 'jpeg') {
            imageinterlace($image, true);   // progressive JPEG
        }
        $ok = match ($format) {
            'avif' => @imageavif($image, $path, $quality),
            'webp' => @imagewebp($image, $path, $quality),
            default => imagejpeg($image, $path, $quality),
        };
        if (!$ok || !is_file($path) || filesize($path) === 0) {
            @unlink($path);
            throw new \RuntimeException('Cannot write ' . $path);
        }
    }

    /**
     * Scales to $width keeping the proportions. imagecopyresampled rather than imagescale(IMG_BICUBIC), which
     * fails on some GD builds (the standalone libgd 2.3.x used by many Linux and Homebrew PHPs).
     */
    private static function resize(\GdImage $image, int $width): \GdImage|false
    {
        $height = max(1, (int) round(imagesy($image) * $width / imagesx($image)));
        $scaled = imagecreatetruecolor($width, $height);
        if ($scaled === false || !imagecopyresampled($scaled, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image))) {
            return false;
        }
        return $scaled;
    }

    /** JPEG has no transparency (and every format is written the same way): paint transparent areas white. */
    private static function flatten(\GdImage $image): \GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, $w, $h);
        imagedestroy($image);
        return $canvas;
    }

    /** Phone photos store their rotation in EXIF; GD ignores it, so rotate the pixels. */
    private static function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
        if ($rotated !== $image && $rotated !== false) {
            imagedestroy($image);
            return $rotated;
        }
        return $image;
    }

    /** @param array<string, mixed> $entry @return array{name: string, tmp_name: string, error: int, size: int} */
    private static function one(array $entry, ?int $i): array
    {
        $pick = static fn (string $key): mixed => $i === null ? ($entry[$key] ?? null) : ($entry[$key][$i] ?? null);
        return [
            'name' => (string) $pick('name'),
            'tmp_name' => (string) $pick('tmp_name'),
            'error' => (int) $pick('error'),
            'size' => (int) $pick('size'),
        ];
    }

    private static function errorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'That file is larger than the server allows.',
            UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please try again.',
            default => 'The upload failed (code ' . $code . ').',
        };
    }
}
