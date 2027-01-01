<?php

namespace App\Support;

/**
 * The logos of the report letterheads as dompdf gets them: a 600 px copy of the
 * PLN logo, kept in storage/app/pdf-assets.
 */
class PrintLogo
{
    private const WIDTH = 600;

    /** Letterhead logos with an alpha channel. */
    private const TRANSPARENT = ['logo/sidebar-logo.png', 'logo/k3.png', 'images/laporan/pita-kop.png'];

    /** @var array<string, string>|null data URI => the same logo on white */
    private static ?array $onWhite = null;

    /** @var array<string, string|null> relativePath|mime => base64 data URI */
    private static array $dataUris = [];

    /** Memoized data URI for a public image (uses {@see png()} for sidebar-logo.png). */
    public static function dataUri(string $relativePath, string $mime = 'image/png'): ?string
    {
        $key = $relativePath.'|'.$mime;
        if (array_key_exists($key, self::$dataUris)) {
            return self::$dataUris[$key];
        }

        $fullPath = public_path($relativePath);
        if (! is_file($fullPath)) {
            return self::$dataUris[$key] = null;
        }

        $bytes = $relativePath === 'logo/sidebar-logo.png'
            ? self::png($fullPath)
            : (string) file_get_contents($fullPath);

        return self::$dataUris[$key] = 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /** The file of a letterhead logo on white, for a report with many letterheads; null when it cannot be made. */
    public static function whiteFile(string $relativePath): ?string
    {
        $path = public_path($relativePath);
        $png = is_file($path) ? ($relativePath === 'logo/sidebar-logo.png' ? self::png($path) : (string) file_get_contents($path)) : '';

        return $png !== '' && self::flatten($png) !== null && is_file(self::flatFile($png)) ? self::flatFile($png) : null;
    }

    /** The logo at most 600 px wide, transparency kept. */
    public static function png(string $path): string
    {
        $target = storage_path('app/pdf-assets/'.pathinfo($path, PATHINFO_FILENAME).'-'.self::WIDTH.'-'.filemtime($path).'.png');
        if (is_file($target)) {
            return (string) file_get_contents($target);
        }

        $original = (string) file_get_contents($path);
        $source = function_exists('imagecreatefromstring') ? @imagecreatefromstring($original) : false;
        if ($source === false || imagesx($source) <= self::WIDTH) {
            return $original;
        }

        $height = (int) max(1, round(imagesy($source) * self::WIDTH / imagesx($source)));
        $image = imagecreatetruecolor(self::WIDTH, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagecopyresampled($image, $source, 0, 0, 0, 0, self::WIDTH, $height, imagesx($source), imagesy($source));

        return self::encode($image, $target) ?? $original;
    }

    /**
     * The section with its letterhead logos on white instead of transparent:
     * dompdf splits the alpha channel of a PNG pixel by pixel, again in every
     * section (± 0.1 s each). A cover has a coloured background and is left alone.
     */
    public static function withoutTransparency(string $sectionHtml): string
    {
        if (! str_contains($sectionHtml, 'data:image/png;base64,') || preg_match('/\sclass\s*=\s*["\'][^"\']*cover/i', $sectionHtml) !== 0) {
            return $sectionHtml;
        }

        self::$onWhite ??= self::logosOnWhite();

        // Not strtr(): with keys this long it takes 40 ms per section.
        return str_replace(array_keys(self::$onWhite), array_values(self::$onWhite), $sectionHtml);
    }

    /**
     * @return array<string, string>
     */
    private static function logosOnWhite(): array
    {
        $logos = [];

        foreach (self::TRANSPARENT as $file) {
            $path = public_path($file);
            $png = is_file($path) ? ($file === 'logo/sidebar-logo.png' ? self::png($path) : (string) file_get_contents($path)) : '';
            $flat = $png !== '' ? self::flatten($png) : null;

            if ($flat !== null) {
                $logos['data:image/png;base64,'.base64_encode($png)] = 'data:image/png;base64,'.base64_encode($flat);
            }
        }

        return $logos;
    }

    private static function flatFile(string $png): string
    {
        return storage_path('app/pdf-assets/logo-putih-'.sha1($png).'.png');
    }

    private static function flatten(string $png): ?string
    {
        $target = self::flatFile($png);
        if (is_file($target)) {
            return (string) file_get_contents($target);
        }

        $source = function_exists('imagecreatefromstring') ? @imagecreatefromstring($png) : false;
        if ($source === false) {
            return null;
        }

        $image = imagecreatetruecolor(imagesx($source), imagesy($source));
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagecopy($image, $source, 0, 0, 0, 0, imagesx($source), imagesy($source));

        return self::encode($image, $target);
    }

    private static function encode(\GdImage $image, string $target): ?string
    {
        ob_start();
        imagepng($image, null, 9);
        $bytes = (string) ob_get_clean();

        if ($bytes === '') {
            return null;
        }

        @mkdir(dirname($target), 0775, true);
        @file_put_contents($target, $bytes, LOCK_EX);

        return $bytes;
    }
}
