<?php

namespace App\Http\Controllers\Concerns;

use App\Support\SafeRegex;

/**
 * Inlines the letterhead logo as a base64 data URI before a report is handed to
 * dompdf, which cannot fetch files over HTTP. Shared by every report/document
 * PDF (HAR, K3, Operasi laporan & Berita Acara) so the logo renders identically.
 *
 * The match is deliberately loose: the rich-text editor rewrites the image's
 * `src` to an absolute URL (e.g. http://host/logo/sidebar-logo.png) once the
 * document has been opened and saved, so a plain string replace on the relative
 * path would miss it. This replaces any src ending in `logo/sidebar-logo.png`.
 */
trait EmbedsReportLogo
{
    protected function embedAssets(string $html): string
    {
        $plnPath = public_path('logo/sidebar-logo.png');
        if (is_file($plnPath)) {
            $plnUri = 'data:image/png;base64,'.base64_encode(self::printLogo($plnPath));
            $html = SafeRegex::replace(
                '#src=(["\'])(?!data:)[^"\']*logo/(?:sidebar-logo|logo)\.png\1#i',
                'src="'.$plnUri.'"',
                $html,
            );
        }

        $mkpPath = public_path('logo/mkp.jpg');
        if (is_file($mkpPath)) {
            $mkpUri = 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($mkpPath));
            $html = SafeRegex::replace(
                '#src=(["\'])(?!data:)[^"\']*logo/mkp\.jpg\1#i',
                'src="'.$mkpUri.'"',
                $html,
            );
        }

        $k3Path = public_path('logo/k3.png');
        if (is_file($k3Path)) {
            $k3Uri = 'data:image/png;base64,'.base64_encode((string) file_get_contents($k3Path));
            $html = SafeRegex::replace(
                '#src=(["\'])(?!data:)[^"\']*logo/k3\.png\1#i',
                'src="'.$k3Uri.'"',
                $html,
            );
        }

        // The cover photo of the Laporan Pengusahaan (HAR, K3 & Operasi).
        $coverPath = public_path('background/bg-login.jpeg');
        if (is_file($coverPath)) {
            $coverUri = 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($coverPath));
            $html = SafeRegex::replace(
                '#src=(["\'])(?!data:)[^"\']*background/bg-login\.jpeg\1#i',
                'src="'.$coverUri.'"',
                $html,
            );
        }

        // Convert any stored images (signatures, attachments) to base64 data URI for dompdf
        $html = SafeRegex::replaceCallback(
            '#src=(["\'])(?:https?://[^/"\']+)?/storage/([^"\']+)\1#i',
            function (array $matches): string {
                $relative = urldecode($matches[2]);
                $fullPath = storage_path('app/public/'.$relative);
                if (is_file($fullPath)) {
                    $mime = mime_content_type($fullPath) ?: 'image/jpeg';
                    $dataUri = 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($fullPath));

                    return 'src="'.$dataUri.'"';
                }

                return $matches[0];
            },
            $html,
        );

        // Convert inline <svg> elements (such as report cover backgrounds and pillar icons)
        // into <img src="data:image/svg+xml;base64,..."> so dompdf renders them identically to the editor preview.
        $html = SafeRegex::replaceCallback(
            '#<svg\b([^>]*)>(.*?)</svg>#is',
            function (array $matches): string {
                $attrs = SafeRegex::replace('/\bviewbox=/i', 'viewBox=', $matches[1]);
                $inner = $matches[2];

                $classAttr = '';
                if (preg_match('/\bclass=(["\'])(.*?)\1/i', $attrs, $cm)) {
                    $classAttr = ' class="'.htmlspecialchars($cm[2], ENT_QUOTES).'"';
                }

                $styleAttr = '';
                if (preg_match('/\bstyle=(["\'])(.*?)\1/i', $attrs, $sm)) {
                    $styleAttr = ' style="'.htmlspecialchars($sm[2], ENT_QUOTES).'"';
                }

                if (! str_contains($attrs, 'xmlns=')) {
                    $attrs .= ' xmlns="http://www.w3.org/2000/svg"';
                }

                if (
                    ! preg_match('/\bwidth=/i', $attrs)
                    && preg_match('/\bviewBox=(["\'])\s*0\s+0\s+(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)\s*\1/i', $attrs, $vm)
                ) {
                    $attrs .= ' width="'.$vm[2].'" height="'.$vm[3].'"';
                }

                $svgXml = '<svg'.$attrs.'>'.$inner.'</svg>';
                $dataUri = 'data:image/svg+xml;base64,'.base64_encode($svgXml);

                return '<img'.$classAttr.$styleAttr.' src="'.$dataUri.'" alt="">';
            },
            $html,
        );

        return $html;
    }

    /**
     * The PLN logo for PDFs: 600 px wide instead of 985 px, transparency kept.
     * dompdf decodes transparent PNGs pixel by pixel in PHP, once per document —
     * the full-size logo cost ~0.35 s for every rendered section (user 2026-12-09).
     * Made once and kept in storage/app/pdf-assets until the logo file changes.
     */
    private static function printLogo(string $path): string
    {
        $target = storage_path('app/pdf-assets/'.pathinfo($path, PATHINFO_FILENAME).'-600-'.filemtime($path).'.png');
        if (is_file($target)) {
            return (string) file_get_contents($target);
        }

        $original = (string) file_get_contents($path);
        $source = function_exists('imagecreatefromstring') ? @imagecreatefromstring($original) : false;
        if ($source === false || imagesx($source) <= 600) {
            return $original;
        }

        $width = 600;
        $height = (int) max(1, round(imagesy($source) * $width / imagesx($source)));
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        ob_start();
        imagepng($image, null, 9);
        $bytes = (string) ob_get_clean();

        if ($bytes === '') {
            return $original;
        }

        @mkdir(dirname($target), 0775, true);
        @file_put_contents($target, $bytes);

        return $bytes;
    }
}
