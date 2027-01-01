<?php

namespace App\Services\Reports;

use App\Support\SafeRegex;
use Barryvdh\DomPDF\Facade\Pdf;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Renders one report body as several orientation segments (dompdf cannot mix
 * portrait & landscape pages in a single document) and merges them into one PDF
 * using FPDI, stamping a corporate footer + page numbers on every page.
 */
class OrientationPdfMerger
{
    public function __construct(private readonly SectionPdfRenderer $sections) {}

    /** Inline images from this many base64 characters (~110 KB) are moved to temp files. */
    private const INLINE_IMAGE_LIMIT = 150_000;

    /** Longest side, in pixels, of a photo printed in a report. */
    private const MAX_IMAGE_SIDE = 1600;

    /** Patrol Check sheets printed in one document: fonts and logos are then written once for all of them. */
    private const SHEETS_PER_DOCUMENT = 10;

    /**
     * @param  list<array{show: string, orientation: string}>  $segments  in output order
     * @param  list<string>  $allSegments  every segment class
     */
    public function render(string $stylesCss, string $bodyHtml, array $segments, array $allSegments, string $footerLabel): string
    {
        self::ensureResources(minMemoryMb: 1024, minTimeoutSeconds: 300);

        $pdfs = [];

        $cleanStyles = preg_replace('#</?style[^>]*>#i', '', $stylesCss);

        foreach ($segments as $seg) {
            $segHtml = $this->extractSegmentHtml($bodyHtml, $seg['show']);
            $orientation = $seg['orientation'] === 'landscape' ? 'landscape' : 'portrait';
            $pageSize = $orientation === 'landscape' ? 'A4 landscape' : 'A4 portrait';

            $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
                .$cleanStyles
                .' @page{size:'.$pageSize.';margin:14mm 12mm 18mm 12mm;}'
                .'</style></head><body>'.$segHtml.'</body></html>';

            $pdfs[] = Pdf::loadHTML($html)->setPaper('a4', $orientation)->output();
        }

        return $this->merge($pdfs, $footerLabel);
    }

    /**
     * Renders a body made of `$sectionClass` blocks in document order, each on
     * A4 portrait — or landscape when the block also carries `$landscapeClass`.
     * Every section starts on a new page and is its own dompdf document (kept by
     * content, rendered in parallel — SectionPdfRenderer); all are merged into one PDF.
     *
     * Table-of-contents links (`<a href="#section-id">`) get the page number the
     * linked element starts on. The first `$unnumberedPages` pages (e.g. the
     * cover) carry no footer and are not counted. A body without sections is
     * rendered whole in portrait.
     *
     * A section holding one of the `$rowsPerSheet` texts prints its long table
     * as sheets of at most about that many rows (LongTableSheets).
     *
     * @param  array<string, int>  $rowsPerSheet  class or id in the section => rows per sheet
     */
    public function renderSections(
        string $stylesCss,
        string $bodyHtml,
        string $sectionClass,
        string $landscapeClass,
        string $footerLabel,
        int $unnumberedPages = 0,
        array $rowsPerSheet = [],
    ): string {
        self::ensureResources(minMemoryMb: 1024, minTimeoutSeconds: 300);

        // Multi-MB base64 photos make the HTML too big for libxml on some servers
        // (the whole body is then dropped → one blank page): they go to temp files.
        $imageDirectory = self::temporaryImageDirectory();
        [$bodyHtml, $imageFiles] = $this->externalizeLargeImages($bodyHtml, $imageDirectory);

        try {
            return $this->renderSectionGroups($stylesCss, $bodyHtml, $sectionClass, $landscapeClass, $footerLabel, $unnumberedPages, $rowsPerSheet);
        } finally {
            self::removeImageFiles($imageFiles, $imageDirectory);
        }
    }

    /**
     * Raises PHP memory and execution time only when currently lower than the
     * minimums — never downgrading BackgroundReportPdf's 1024M / unlimited CLI limits
     * (a lower limit set halfway ends the render process without a word).
     */
    public static function ensureResources(int $minMemoryMb = 1024, int $minTimeoutSeconds = 300): void
    {
        $currentMemory = trim((string) ini_get('memory_limit'));
        $currentMb = self::parseMemoryLimitMb($currentMemory);
        if ($currentMb !== -1 && $currentMb < $minMemoryMb) {
            @ini_set('memory_limit', $minMemoryMb.'M');
        }

        $currentTimeout = (int) ini_get('max_execution_time');
        if ($currentTimeout > 0 && $currentTimeout < $minTimeoutSeconds) {
            @set_time_limit($minTimeoutSeconds);
        }
    }

    private static function parseMemoryLimitMb(string $limit): int
    {
        if ($limit === '' || $limit === '-1') {
            return -1;
        }

        $value = (float) $limit;
        $unit = strtolower(substr($limit, -1));

        return (int) round(match ($unit) {
            'g' => $value * 1024,
            'm' => $value,
            'k' => $value / 1024,
            default => $value / (1024 * 1024),
        });
    }

    /** A fresh folder under storage/app/pdf-tmp (inside dompdf's chroot) for one render's images. */
    public static function temporaryImageDirectory(): string
    {
        return storage_path('app'.DIRECTORY_SEPARATOR.'pdf-tmp'.DIRECTORY_SEPARATOR.bin2hex(random_bytes(8)));
    }

    /**
     * @param  list<string>  $files
     */
    public static function removeImageFiles(array $files, string $directory): void
    {
        foreach ($files as $file) {
            @unlink($file);
        }

        if (is_dir($directory)) {
            @rmdir($directory);
        }
    }

    /**
     * @param  array<string, int>  $rowsPerSheet
     */
    private function renderSectionGroups(
        string $stylesCss,
        string $bodyHtml,
        string $sectionClass,
        string $landscapeClass,
        string $footerLabel,
        int $unnumberedPages,
        array $rowsPerSheet,
    ): string {
        $styles = SafeRegex::replace('#</?style[^>]*>#i', '', $stylesCss);

        $sections = $this->splitSections($bodyHtml, $sectionClass, $landscapeClass);
        if ($sections === []) {
            $sections = [['orientation' => 'portrait', 'html' => $bodyHtml]];
        }
        $sections = self::joinChecklistSheets($this->splitLongTables($sections, $rowsPerSheet));

        preg_match_all('/href=(["\'])[^"\']*#([A-Za-z][\w-]*)\1/', $bodyHtml, $matches);
        $linkedIds = array_values(array_unique($matches[2]));

        // One dompdf document per section: kept by content and rendered side by side (SectionPdfRenderer).
        $parts = array_map(fn (array $section): array => [
            'html' => $section['html'],
            'orientation' => $section['orientation'],
            'track' => array_values(array_filter($linkedIds, fn (string $id): bool => str_contains($section['html'], 'id="'.$id.'"') || str_contains($section['html'], "id='".$id."'"))),
        ], $sections);

        $rendered = $this->sections->renderMany($styles, $parts);

        $anchorPages = [];
        $offset = 0;
        foreach ($rendered as $result) {
            foreach ($result['anchors'] as $id => $page) {
                $anchorPages[$id] ??= $offset + $page - $unnumberedPages;
            }

            $offset += $result['pages'];
        }

        // Daftar Isi & other links: print the page numbers found above.
        $refilled = [];
        foreach ($parts as $index => $part) {
            $filled = $this->fillLinkedPages($part['html'], $anchorPages);

            if ($filled !== $part['html']) {
                $refilled[$index] = ['html' => $filled, 'orientation' => $part['orientation'], 'track' => []];
            }
        }

        if ($refilled !== []) {
            foreach (array_combine(array_keys($refilled), $this->sections->renderMany($styles, array_values($refilled))) as $index => $result) {
                $rendered[$index] = $result;
            }
        }

        $totalPages = array_sum(array_column($rendered, 'pages'));

        return $this->merge(array_column($rendered, 'pdf'), $footerLabel, $unnumberedPages, $totalPages);
    }

    /**
     * Moves every large inline image (`data:image/…;base64,…`, e.g. photos saved
     * in an edited report) into a temp file under storage/app/pdf-tmp — inside
     * dompdf's chroot — downscaled to at most MAX_IMAGE_SIDE px, and points the
     * HTML at that file. Small images (logos, icons) stay inline.
     *
     * @return array{0: string, 1: list<string>} the HTML and the temp files to delete
     */
    public function externalizeLargeImages(string $html, ?string $directory = null): array
    {
        if (! str_contains($html, ';base64,')) {
            return [$html, []];
        }

        $directory ??= storage_path('app/pdf-tmp');
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            return [$html, []];
        }

        // Plain string scanning, no regex: a multi-MB base64 run must never hit a PCRE limit.
        $base64Chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=';
        $files = [];
        $output = '';
        $offset = 0;

        while (($start = stripos($html, 'data:image/', $offset)) !== false) {
            $marker = strpos($html, ';base64,', $start);
            $type = $marker !== false ? strtolower(substr($html, $start + 11, $marker - $start - 11)) : '';
            if (! in_array($type, ['png', 'jpeg', 'jpg', 'gif', 'webp'], true)) {
                $output .= substr($html, $offset, $start + 11 - $offset);
                $offset = $start + 11;

                continue;
            }

            $dataStart = $marker + 8;
            $length = strspn($html, $base64Chars, $dataStart);
            $output .= substr($html, $offset, $start - $offset);
            $offset = $dataStart + $length;
            $original = substr($html, $start, $offset - $start);

            $path = $length >= self::INLINE_IMAGE_LIMIT
                ? $this->writeImageFile(substr($html, $dataStart, $length), $type, $directory)
                : null;

            if ($path === null) {
                $output .= $original;

                continue;
            }

            $files[$path] = $path;
            $output .= str_replace(DIRECTORY_SEPARATOR, '/', $path);
        }

        return [$output.substr($html, $offset), array_values($files)];
    }

    /**
     * Decodes one inline image to a (downscaled) file named after its content,
     * so the same document always yields the same HTML.
     */
    private function writeImageFile(string $base64, string $type, string $directory): ?string
    {
        $bytes = base64_decode($base64, true);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        [$bytes, $extension] = $this->shrinkImage($bytes, $type === 'jpg' ? 'jpeg' : $type);
        $path = $directory.DIRECTORY_SEPARATOR.substr(sha1($base64), 0, 24).'.'.$extension;

        if (! is_file($path) && @file_put_contents($path, $bytes) === false) {
            return null;
        }

        return $path;
    }

    /**
     * Downscales a photo larger than MAX_IMAGE_SIDE (keeps PNG as PNG, the rest
     * becomes JPEG). Returns the original bytes when GD cannot read the image.
     *
     * @return array{0: string, 1: string} bytes and file extension
     */
    private function shrinkImage(string $bytes, string $type): array
    {
        $extension = match ($type) {
            'png' => 'png',
            'gif' => 'gif',
            'webp' => 'webp',
            default => 'jpg',
        };

        if (! function_exists('imagecreatefromstring')) {
            return [$bytes, $extension];
        }

        $size = @getimagesizefromstring($bytes);
        $image = $size !== false ? @imagecreatefromstring($bytes) : false;
        if ($image === false) {
            return [$bytes, $extension];
        }

        try {
            [$width, $height] = [imagesx($image), imagesy($image)];
            $scale = min(1, self::MAX_IMAGE_SIDE / max($width, $height, 1));
            if ($scale >= 1 && $type !== 'webp') {
                return [$bytes, $extension];
            }

            $resized = $scale < 1 ? imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))) : $image;
            if ($resized === false) {
                return [$bytes, $extension];
            }

            ob_start();
            $png = $type === 'png' || $type === 'webp';
            if ($png) {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                imagepng($resized, null, 6);
            } else {
                imagejpeg($resized, null, 82);
            }
            $output = (string) ob_get_clean();

            if ($resized !== $image) {
                imagedestroy($resized);
            }

            return $output !== '' ? [$output, $png ? 'png' : 'jpg'] : [$bytes, $extension];
        } finally {
            imagedestroy($image);
        }
    }

    /**
     * Splits the body into runs of consecutive same-orientation sections. Only
     * outermost sections count, so a nested block never renders twice.
     *
     * @return list<array{orientation: string, html: string}>
     */
    /**
     * The top-level `$sectionClass` blocks in document order, each with its orientation.
     *
     * @return list<array{orientation: string, html: string}>
     */
    private function splitSections(string $bodyHtml, string $sectionClass, string $landscapeClass): array
    {
        $doc = new \DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$bodyHtml.'</body></html>', LIBXML_PARSEHUGE);
        libxml_clear_errors();

        $hasClass = fn (string $class): string => 'contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")';
        $nodes = (new \DOMXPath($doc))->query('//*['.$hasClass($sectionClass).'][not(ancestor::*['.$hasClass($sectionClass).'])]');

        $sections = [];
        foreach ($nodes as $node) {
            if (! $node instanceof \DOMElement) {
                continue;
            }

            $classes = preg_split('/\s+/', trim($node->getAttribute('class'))) ?: [];
            $sections[] = [
                'orientation' => in_array($landscapeClass, $classes, true) ? 'landscape' : 'portrait',
                'html' => (string) $doc->saveHTML($node),
            ];
        }

        return $sections;
    }

    /**
     * @param  list<array{orientation: string, html: string}>  $sections
     * @param  array<string, int>  $rowsPerSheet
     * @return list<array{orientation: string, html: string}>
     */
    private function splitLongTables(array $sections, array $rowsPerSheet): array
    {
        $sheets = [];
        foreach ($sections as $section) {
            $limit = 0;
            foreach ($rowsPerSheet as $mark => $rows) {
                if (str_contains($section['html'], $mark)) {
                    $limit = $rows;
                    break;
                }
            }

            foreach ($limit > 0 ? LongTableSheets::split($section['html'], $limit) : [$section['html']] as $html) {
                $sheets[] = ['orientation' => $section['orientation'], 'html' => $html];
            }
        }

        return $sheets;
    }

    /**
     * Neighbouring Patrol Check sheets go into one document of a few pages: each
     * sheet on its own carried its own fonts and logos, hundreds of times over.
     * A sheet with an id (the Daftar Isi links to it) stays by itself.
     *
     * The documents follow the sheet numbers of a machine ("Hal. 1" to "Hal. 10",
     * "Hal. 11" …), so a new entry changes the last document of its machine only;
     * the others are kept (SectionPdfRenderer).
     *
     * @param  list<array{orientation: string, html: string}>  $sections
     * @return list<array{orientation: string, html: string}>
     */
    private static function joinChecklistSheets(array $sections): array
    {
        $joined = [];
        $open = false;

        foreach ($sections as $section) {
            $html = $section['html'];
            $tag = substr($html, 0, (int) strpos($html, '>'));
            $isSheet = PatrolChecklistRows::in($html) && str_starts_with($tag, '<div class="') && ! str_contains($tag, ' style=') && ! str_contains($html, ' id="');
            $number = $isSheet && ($label = strpos($html, 'Hal. ')) !== false ? (int) substr($html, $label + 5, 6) : 0;
            $last = array_key_last($joined);

            if ($open && $number > 0 && $number % self::SHEETS_PER_DOCUMENT !== 1 && $joined[$last]['orientation'] === $section['orientation']) {
                $joined[$last]['html'] .= '<div style="page-break-before: always;" '.substr($html, strlen('<div '));

                continue;
            }

            $joined[] = $section;
            $open = $number > 0;
        }

        return $joined;
    }

    /**
     * Writes each known page number as the text of the links pointing at it.
     *
     * @param  array<string, int>  $anchorPages
     */
    private function fillLinkedPages(string $html, array $anchorPages): string
    {
        if ($anchorPages === []) {
            return $html;
        }

        return SafeRegex::replaceCallback(
            '/(<a\b[^>]*href=(["\'])[^"\']*#([A-Za-z][\w-]*)\2[^>]*>)(.*?)(<\/a>)/is',
            fn (array $m): string => isset($anchorPages[$m[3]]) ? $m[1].max(1, $anchorPages[$m[3]]).$m[5] : $m[0],
            $html,
        );
    }

    /**
     * Extracts only the specified segment HTML from the complete document body.
     */
    private function extractSegmentHtml(string $bodyHtml, string $segmentClass): string
    {
        if ($segmentClass === '') {
            return $bodyHtml;
        }

        $doc = new \DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?>'.$bodyHtml, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $xpath = new \DOMXPath($doc);
        $node = $xpath->query('//div[contains(@class, "'.$segmentClass.'")]')->item(0);

        if ($node !== null) {
            return $doc->saveHTML($node) ?: $bodyHtml;
        }

        return $bodyHtml;
    }

    /**
     * @param  list<string>  $pdfContents
     */
    private function merge(array $pdfContents, string $footerLabel, int $unnumberedPages = 0, ?int $totalPages = null): string
    {
        return $this->mergeWithFpdi($pdfContents, $this->footerWriter($footerLabel, $unnumberedPages, $totalPages));
    }

    /**
     * The FPDI writer that stamps the footer; leading unnumbered pages need the
     * total up front, otherwise every page is numbered.
     */
    private function footerWriter(string $footerLabel, int $unnumberedPages, ?int $totalPages): MergedReportPdf
    {
        if ($unnumberedPages > 0 && $totalPages !== null) {
            return new MergedReportPdf($footerLabel, $unnumberedPages, max(0, $totalPages - $unnumberedPages));
        }

        return new MergedReportPdf($footerLabel);
    }

    /**
     * Merges the PDFs and stamps the footer in one pass (FPDI reads every page for the
     * footer anyway, so merging with another tool first only added a step).
     *
     * @param  list<string>  $pdfContents
     */
    private function mergeWithFpdi(array $pdfContents, MergedReportPdf $pdf): string
    {
        $pdf->SetAutoPageBreak(false);
        $pdf->AliasNbPages();

        foreach ($pdfContents as $content) {
            if ($content === '') {
                continue;
            }
            $count = $pdf->setSourceFile(StreamReader::createByString($content));
            for ($i = 1; $i <= $count; $i++) {
                $tpl = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
            }
            SectionPdfRenderer::keepAlive();
        }

        return (string) $pdf->Output('S');
    }
}
