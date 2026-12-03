<?php

declare(strict_types=1);

namespace Core;

/**
 * Image uploads. Every upload is checked with getimagesize, decoded and re-encoded with GD (which drops
 * anything hidden in the file, including metadata), saved under a random name, and written at each width:
 *
 *   <dir>/original/<name>.jpg   full size (server-only master)
 *   <dir>/<width>/<name>.jpg    one per width, never upscaled
 */
final class Uploads
{
    private const TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
    private const MAX_PIXELS = 60_000_000;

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
     * Validates and stores one uploaded image. Returns the new file name (e.g. "3f9a…c1.jpg").
     * @param array{name: string, tmp_name: string, error: int, size: int} $file
     * @param list<int> $widths
     */
    public static function saveImage(array $file, string $dir, array $widths, int $maxBytes, int $quality = 82): string
    {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new UploadError(self::errorMessage($file['error']));
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new UploadError('That file did not arrive as an upload.');
        }
        if ($file['size'] <= 0 || $file['size'] > $maxBytes) {
            throw new UploadError('Each photo must be smaller than ' . round($maxBytes / 1048576) . ' MB.');
        }

        $info = @getimagesize($file['tmp_name']);
        if ($info === false || !in_array($info[2], self::TYPES, true)) {
            throw new UploadError('Only JPEG, PNG and WebP images can be uploaded.');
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
            };
            if ($image === false) {
                throw new UploadError('That image could not be read.');
            }
            if ($info[2] === IMAGETYPE_JPEG) {
                $image = self::applyExifOrientation($image, $file['tmp_name']);
            }
            $image = self::flatten($image);

            $name = bin2hex(random_bytes(12)) . '.jpg';
            self::write($image, $dir . '/original', $name, 90);
            $sourceWidth = imagesx($image);
            foreach ($widths as $width) {
                if ($width < $sourceWidth) {
                    $scaled = imagescale($image, $width, -1, IMG_BICUBIC);
                    if ($scaled === false) {
                        throw new UploadError('That image could not be resized.');
                    }
                    self::write($scaled, $dir . '/' . $width, $name, $quality);
                    imagedestroy($scaled);
                } else {
                    self::write($image, $dir . '/' . $width, $name, $quality);
                }
            }
            imagedestroy($image);
            return $name;
        } finally {
            ini_set('memory_limit', (string) $previousLimit);
        }
    }

    /** Deletes a stored image from original/ and every width folder. @param list<int> $widths */
    public static function deleteImage(string $dir, string $name, array $widths): void
    {
        if (basename($name) !== $name || $name === '' || $name[0] === '.') {
            throw new \InvalidArgumentException('Bad file name');
        }
        foreach (array_merge(['original'], $widths) as $folder) {
            $path = $dir . '/' . $folder . '/' . $name;
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private static function write(\GdImage $image, string $dir, string $name, int $quality): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create ' . $dir);
        }
        imageinterlace($image, true);
        if (!imagejpeg($image, $dir . '/' . $name, $quality)) {
            throw new \RuntimeException('Cannot write ' . $dir . '/' . $name);
        }
    }

    /** JPEG has no transparency: paint transparent areas white. */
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
