<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Reports\SignatureQrService;
use App\Support\PdfPhoto;
use App\Support\PrintLogo;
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
    private const COVER_ARTWORK = 'images/laporan/sampul.svg';

    /**
     * User (2026-12-28): the covers of the Laporan Operasi, Pemeliharaan & K3
     * have no photo any more. A document saved with the former cover gets the
     * current one when shown / printed: the artwork in place of the photo, and
     * the company lines (as saved) out of the letterhead into the block below.
     * The saved HTML is not rewritten.
     */
    protected static function withCurrentCover(string $html): string
    {
        if (! str_contains($html, 'pc-cover') || ! str_contains($html, 'background/bg-login.jpeg')) {
            return $html;
        }

        $html = SafeRegex::replace('#src=(["\'])(?!data:)[^"\']*background/bg-login\.jpeg\1#i', 'src="/'.self::COVER_ARTWORK.'"', $html);

        $cell = strpos($html, 'pc-head-text');
        $from = $cell === false ? false : strpos($html, '>', $cell);
        $to = $from === false ? false : strpos($html, '</td>', $from);
        $end = $to === false ? false : strpos($html, '</table>', $to);
        if ($end === false) {
            return $html;
        }

        return substr($html, 0, $from + 1)
            .substr($html, $to, $end + 8 - $to)
            .'<div class="pc-org">'.substr($html, $from + 1, $to - $from - 1).'</div>'
            .substr($html, $end + 8);
    }

    /**
     * Points the PLN logo of many sheets at one file (on white, {@see PrintLogo})
     * instead of carrying the picture in each of them. Not for a cover: its
     * background is coloured.
     */
    protected function linkPrintLogo(string $html): string
    {
        $file = PrintLogo::whiteFile('logo/sidebar-logo.png');

        return $file === null ? $html : SafeRegex::replace(
            '#src=(["\'])(?!data:)[^"\']*logo/(?:sidebar-logo|logo)\.png\1#i',
            'src="'.str_replace(['\\', '$'], ['/', '\\$'], $file).'"',
            $html,
        );
    }

    protected function embedAssets(string $html): string
    {
        $plnPath = public_path('logo/sidebar-logo.png');
        if (is_file($plnPath)) {
            $plnUri = 'data:image/png;base64,'.base64_encode(PrintLogo::png($plnPath));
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

        // The ribbon of the Berita Acara & TUG 9 letterhead (operasi.partials.kop-pita).
        $ribbonPath = public_path('images/laporan/pita-kop.png');
        if (is_file($ribbonPath)) {
            $html = SafeRegex::replace(
                '#src=(["\'])(?!data:)[^"\']*images/laporan/pita-kop\.png\1#i',
                'src="data:image/png;base64,'.base64_encode((string) file_get_contents($ribbonPath)).'"',
                $html,
            );
        }

        // The sensor placement diagram of Formulir Pengukuran Tekanan Vibrasi.
        $vibrationDiagramPath = public_path('images/har/vibration-diagram.png');
        if (is_file($vibrationDiagramPath)) {
            $html = SafeRegex::replace(
                '#src=(["\'])(?!data:)[^"\']*images/har/vibration-diagram\.png\1#i',
                'src="data:image/png;base64,'.base64_encode((string) file_get_contents($vibrationDiagramPath)).'"',
                $html,
            );
        }

        // The cover artwork of the Laporan Operasi, Pemeliharaan & K3.
        $html = self::withCurrentCover($html);
        $coverPath = public_path(self::COVER_ARTWORK);
        if (is_file($coverPath)) {
            $coverUri = 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents($coverPath));
            $html = SafeRegex::replace(
                '#src=(["\'])(?!data:)[^"\']*images/laporan/sampul\.svg\1#i',
                'src="'.$coverUri.'"',
                $html,
            );
        }

        // Inline dynamic signature QR PNG routes directly so DomPDF never performs HTTP fetches.
        if (str_contains($html, '/verifikasi-ttd/qr/')) {
            $qrService = app(SignatureQrService::class);
            $html = SafeRegex::replaceCallback(
                '#src=(["\'])(?:https?://[^/"\']+)?/verifikasi-ttd/qr/([A-Za-z0-9]+)/([a-f0-9]+)\.png\1#i',
                static function (array $matches) use ($qrService): string {
                    $verifyUrl = route('signature.verify', ['ref' => $matches[2], 'token' => $matches[3]]);

                    return 'src="'.$qrService->pngDataUri($verifyUrl).'"';
                },
                $html,
            );
        }

        // Convert any stored images (signatures, attachments) to base64 data URI for dompdf.
        // The public disk is served as /storage/… or, by PublicMediaController, as /media/public/….
        $html = SafeRegex::replaceCallback(
            '#src=(["\'])(?:https?://[^/"\']+)?/(?:storage|media/public)/([^"\']+)\1#i',
            function (array $matches): string {
                $relative = urldecode($matches[2]);
                $fullPath = storage_path('app/public/'.$relative);
                if (is_file($fullPath)) {
                    $dataUri = ! str_ends_with(strtolower($relative), '.svg')
                        ? PdfPhoto::dataUri($relative)
                        : null;
                    if ($dataUri === null) {
                        $mime = mime_content_type($fullPath) ?: 'image/jpeg';
                        $dataUri = 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($fullPath));
                    }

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
}
