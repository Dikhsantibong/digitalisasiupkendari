<?php

namespace App\Support;

use FontLib\BinaryStream;
use FontLib\Font;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The fonts of the report PDFs, cut down to the characters reports are written
 * with once and then embedded as they are.
 *
 * dompdf cuts a font down for every document: it reads all ~5,800 letter shapes
 * of each DejaVu style (regular, bold, italic …) to keep a few dozen. A report is
 * printed as one document per section, so a Laporan Operasi of 186 sections did
 * that more than 700 times, over half the time of an ordinary page (measured
 * 2026-12-30). The copy kept here also makes the merged PDF smaller: every
 * section carries the very same font, which MergedReportPdf writes once.
 */
final class PdfFonts
{
    /** Bump when CHARACTERS or the way the copy is made changes. */
    private const VERSION = 1;

    /**
     * Code points in the kept copy. A document using any other character gets
     * dompdf's own subset for that font, so nothing is ever left out of a page.
     *
     * @var list<array{0: int, 1: int}>
     */
    private const CHARACTERS = [
        [0x0020, 0x007E], [0x00A0, 0x00FF],             // Latin
        [0x0394, 0x0394], [0x03A3, 0x03A3], [0x03A9, 0x03A9], [0x03B1, 0x03C9], // Greek in units and formulas
        [0x2010, 0x2015], [0x2018, 0x2022], [0x2026, 0x2026], [0x2030, 0x2030], [0x2032, 0x2033], [0x2039, 0x203A],
        [0x2070, 0x208E], [0x20AC, 0x20AC], [0x2116, 0x2116], [0x2122, 0x2122], [0x2126, 0x2126],
        [0x2190, 0x2195], [0x21D2, 0x21D2],
        [0x2206, 0x2206], [0x2211, 0x2212], [0x2219, 0x221A], [0x221E, 0x221E], [0x2248, 0x2248], [0x2260, 0x2260], [0x2264, 0x2265],
        [0x2500, 0x2500], [0x25A0, 0x25A1], [0x25AA, 0x25AB], [0x25AF, 0x25AF], [0x25B2, 0x25B2], [0x25B6, 0x25B6], [0x25BA, 0x25BA],
        [0x25BC, 0x25BC], [0x25C0, 0x25C0], [0x25C4, 0x25C4], [0x25CB, 0x25CB], [0x25CF, 0x25CF], [0x25E6, 0x25E6],
        [0x2605, 0x2606], [0x2610, 0x2612], [0x26A0, 0x26A0], [0x2713, 0x2718], [0x27A2, 0x27A2],
        [0xFFFD, 0xFFFF],
    ];

    /** @var array<string, array{file: string, widths: array<int, int|float>, cid_to_gid: string}|null> font file => its kept copy */
    private static array $loaded = [];

    /** @var array<int, true>|null */
    private static ?array $characters = null;

    /**
     * The kept copy of a TrueType font; null when a used character is not in it
     * or the copy cannot be made (dompdf then cuts the font down itself).
     *
     * @param  list<int>  $usedCharacters  code points the document prints in this font
     * @return array{file: string, widths: array<int, int|float>, cid_to_gid: string}|null `file` is without its .ttf
     */
    public static function shared(string $fontFile, array $usedCharacters): ?array
    {
        foreach ($usedCharacters as $character) {
            if (! isset(self::characters()[$character])) {
                return null;
            }
        }

        if (! array_key_exists($fontFile, self::$loaded)) {
            try {
                self::$loaded[$fontFile] = self::load($fontFile);
            } catch (Throwable $exception) {
                Log::warning('The shared report font could not be made; dompdf subsets it per document.', ['font' => basename($fontFile), 'error' => $exception->getMessage()]);
                self::$loaded[$fontFile] = null;
            }
        }

        return self::$loaded[$fontFile];
    }

    /**
     * @return array{file: string, widths: array<int, int|float>, cid_to_gid: string}|null
     */
    private static function load(string $fontFile): ?array
    {
        $directory = (string) (config('reports.pdf_font_cache') ?? storage_path('app/pdf-assets/fonts'));
        $file = $directory.DIRECTORY_SEPARATOR.pathinfo($fontFile, PATHINFO_FILENAME).'-'.substr(sha1(self::VERSION.'|'.filesize($fontFile).'|'.json_encode(self::CHARACTERS)), 0, 12);

        $kept = self::read($file);
        if ($kept !== null) {
            return $kept;
        }

        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            return null;
        }

        // Several workers may make it at the same time: each writes its own file, the rename is atomic.
        $temporary = $file.'.'.bin2hex(random_bytes(4));
        try {
            $map = self::subset($fontFile, $temporary);
            if ($map === null) {
                return null;
            }

            file_put_contents($temporary.'.json', (string) json_encode($map));
            @rename($temporary, $file.'.ttf');
            @rename($temporary.'.json', $file.'.json');
        } finally {
            @unlink($temporary);
            @unlink($temporary.'.json');
        }

        return self::read($file);
    }

    /**
     * @return array{file: string, widths: array<int, int|float>, cid_to_gid: string}|null
     */
    private static function read(string $file): ?array
    {
        $map = is_file($file.'.ttf') && is_file($file.'.json') ? json_decode((string) file_get_contents($file.'.json'), true) : null;

        return is_array($map) && isset($map['widths'], $map['cid_to_gid']) ? ['file' => $file, ...$map] : null;
    }

    /**
     * Writes the font with only CHARACTERS, the way dompdf does it (Cpdf::processFont).
     *
     * @return array{widths: array<int, int|float>, cid_to_gid: string}|null
     */
    private static function subset(string $fontFile, string $target): ?array
    {
        $font = Font::load($fontFile);
        $font->parse();
        $font->setSubset(array_keys(self::characters()));
        $font->reduce();
        touch($target);
        $font->open($target, BinaryStream::modeReadWrite);
        $font->encode(['OS/2']);
        $font->close();

        $font = Font::load($target);
        try {
            foreach ($font->getData('cmap', 'subtables') as $table) {
                if ($table['platformID'] == 0 || ($table['platformID'] == 3 && $table['platformSpecificID'] == 1)) {
                    return self::glyphMap($font->getData('hmtx'), $table['glyphIndexArray'], fn (int|float $units): int|float => $font->normalizeFUnit($units));
                }
            }
        } finally {
            $font->close();
        }

        return null;
    }

    /**
     * @param  array<int, array<int, int>>  $metrics
     * @param  array<int, int>  $glyphs  character => glyph
     * @return array{widths: array<int, int|float>, cid_to_gid: string}
     */
    private static function glyphMap(array $metrics, array $glyphs, callable $normalize): array
    {
        unset($glyphs[0xFFFF]);
        $widths = [];
        $cidToGid = str_pad('', max(array_keys($glyphs)) * 2 + 1, "\x00");

        foreach ($glyphs as $character => $glyph) {
            if ($character >= 0 && $character < 0xFFFF && $glyph) {
                $cidToGid[$character * 2] = chr($glyph >> 8);
                $cidToGid[$character * 2 + 1] = chr($glyph & 0xFF);
            }

            $widths[$character] = $normalize($metrics[$glyph][0] ?? $metrics[0][0]);
        }

        return ['widths' => $widths, 'cid_to_gid' => base64_encode((string) gzcompress($cidToGid))];
    }

    /**
     * @return array<int, true>
     */
    private static function characters(): array
    {
        if (self::$characters === null) {
            self::$characters = [];
            foreach (self::CHARACTERS as [$first, $last]) {
                self::$characters += array_fill_keys(range($first, $last), true);
            }
        }

        return self::$characters;
    }
}
