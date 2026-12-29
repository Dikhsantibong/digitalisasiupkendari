<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Uploaded photos (eviden, Patrol Check, 5S5R…) as a data URI for dompdf, at
 * most MAX_SIDE px. A PDF shows them a few centimetres wide, so the full
 * 1600 px upload only makes the PDF heavy and slow; the small copy is kept in
 * config('reports.pdf_photo_cache') (named after the file's path, size and mtime)
 * so every later PDF reuses it without decoding the photo again.
 */
final class PdfPhoto
{
    public const MAX_SIDE = 800;

    private const KEEP_DAYS = 90;

    /**
     * The photo as a data URI; null when the file is missing.
     *
     * When $flattenOnWhite is true, transparent PNG/WebP/GIF images (e.g.
     * canvas signatures) are composited onto solid white so dompdf skips its
     * slow pixel-by-pixel alpha-channel splitter.
     */
    public static function dataUri(?string $path, string $disk = 'public', int $maxSide = self::MAX_SIDE, bool $flattenOnWhite = false): ?string
    {
        $storage = Storage::disk($disk);
        if ($path === null || $path === '' || ! $storage->exists($path)) {
            return null;
        }

        $mime = $storage->mimeType($path) ?: 'image/jpeg';
        $copy = self::smallCopy($storage->path($path), $mime, $maxSide, $flattenOnWhite);
        if ($copy !== null) {
            return 'data:'.$copy['mime'].';base64,'.base64_encode($copy['bytes']);
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) $storage->get($path));
    }

    /**
     * @return array{mime: string, bytes: string}|null
     */
    private static function smallCopy(string $file, string $mime, int $maxSide, bool $flattenOnWhite): ?array
    {
        if (! is_file($file) || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $png = in_array($mime, ['image/png', 'image/webp', 'image/gif'], true);
        $shouldFlatten = $flattenOnWhite && $png;
        $directory = (string) config('reports.pdf_photo_cache', storage_path('app/pdf-assets/photos'));
        $target = $directory.DIRECTORY_SEPARATOR.sha1($file.'|'.filesize($file).'|'.filemtime($file).'|'.$maxSide.'|'.($shouldFlatten ? 'flat' : 'alpha')).($png ? '.png' : '.jpg');
        $outMime = $png ? 'image/png' : 'image/jpeg';

        if (is_file($target)) {
            if (filemtime($target) < time() - 7 * 86400) {
                @touch($target); // still in use: keep it past the prune
            }

            return ['mime' => $outMime, 'bytes' => (string) file_get_contents($target)];
        }

        try {
            $bytes = (string) file_get_contents($file);
            $size = @getimagesizefromstring($bytes);
            if ($size === false) {
                return null;
            }

            [$width, $height] = $size;
            if (! $shouldFlatten && max($width, $height) <= $maxSide && ! in_array($mime, ['image/webp', 'image/gif'], true)) {
                return null; // already small: embed the original
            }

            $image = @imagecreatefromstring($bytes);
            if ($image === false) {
                return null;
            }

            $scale = min(1, $maxSide / max($width, $height, 1));
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));

            if ($shouldFlatten) {
                $resized = imagecreatetruecolor($newWidth, $newHeight);
                if ($resized === false) {
                    imagedestroy($image);

                    return null;
                }
                imagefill($resized, 0, 0, imagecolorallocate($resized, 255, 255, 255));
                imagealphablending($resized, true);
                imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                imagedestroy($image);
            } else {
                $resized = imagescale($image, $newWidth, $newHeight);
                imagedestroy($image);
                if ($resized === false) {
                    return null;
                }
            }

            ob_start();
            if ($png) {
                if (! $shouldFlatten) {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                }
                imagepng($resized, null, 6);
            } else {
                imagejpeg($resized, null, 80);
            }
            $output = (string) ob_get_clean();
            imagedestroy($resized);

            if ($output === '') {
                return null;
            }

            if (is_dir($directory) || @mkdir($directory, 0775, true)) {
                @file_put_contents($target, $output);
                self::pruneNowAndThen($directory);
            }

            return ['mime' => $outMime, 'bytes' => $output];
        } catch (Throwable) {
            return null;
        }
    }

    /** Copies not used for KEEP_DAYS are removed (1 in 100 writes). */
    private static function pruneNowAndThen(string $directory): void
    {
        if (random_int(1, 100) !== 1) {
            return;
        }

        $cutoff = time() - self::KEEP_DAYS * 86400;
        foreach (glob($directory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }
}
