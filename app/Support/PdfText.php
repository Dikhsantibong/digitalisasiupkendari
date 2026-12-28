<?php

namespace App\Support;

use Normalizer;

/**
 * Normalizes styled Unicode text copied from phones/WhatsApp (e.g. Mathematical
 * Alphanumeric Symbols U+1D400–U+1D7FF or Fullwidth ASCII) into plain ASCII
 * so DomPDF fonts (Helvetica / DejaVu Sans) never render tofu boxes (▯).
 */
final class PdfText
{
    /** @var array<int, string> */
    private const LETTERLIKE_MAP = [
        0x2102 => 'C',
        0x210A => 'g',
        0x210B => 'H',
        0x210C => 'H',
        0x210D => 'H',
        0x210E => 'h',
        0x210F => 'h',
        0x2110 => 'I',
        0x2111 => 'I',
        0x2112 => 'L',
        0x2113 => 'l',
        0x2115 => 'N',
        0x2119 => 'P',
        0x211A => 'Q',
        0x211B => 'R',
        0x211C => 'R',
        0x211D => 'R',
        0x2124 => 'Z',
        0x2128 => 'Z',
        0x212C => 'B',
        0x212D => 'C',
        0x212F => 'e',
        0x2130 => 'E',
        0x2131 => 'F',
        0x2133 => 'M',
        0x2134 => 'o',
    ];

    public static function normalize(?string $value): string
    {
        if ($value === null || $value === '' || ! preg_match('/[\x80-\xFF]/', $value)) {
            return (string) $value;
        }

        // Fold Mathematical Alphanumeric Symbols, BMP letterlike math exceptions, and Fullwidth ASCII
        // in pure PHP so production works even if ext-intl is disabled.
        $text = (string) preg_replace_callback(
            '/[\x{1D400}-\x{1D7FF}\x{2100}-\x{214F}\x{FF00}-\x{FFEF}\x{3000}]+/u',
            static fn (array $match): string => self::foldStyledRun($match[0]),
            $value,
        );

        // Apply NFKC only to non-Latin-1 / non-standard-punctuation runs when ext-intl is available,
        // keeping ², ³, °, ✓, —, etc. intact.
        if (class_exists(Normalizer::class)) {
            $text = (string) preg_replace_callback(
                '/[^\x{0000}-\x{00FF}\x{2010}-\x{2027}\x{20AC}\x{2122}\x{2713}]+/u',
                static function (array $match): string {
                    $normalized = Normalizer::normalize($match[0], Normalizer::FORM_KC);

                    return is_string($normalized) ? $normalized : $match[0];
                },
                $text,
            );
        }

        // Normalize exotic spaces (keeping HTML non-breaking space U+00A0 intact) to regular ASCII spaces.
        $text = (string) preg_replace('/[\x{2000}-\x{200A}\x{202F}\x{205F}]+/u', ' ', $text);

        // Strip invisible / zero-width / directional / variation-selector characters.
        return (string) preg_replace('/[\x{00AD}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FE00}-\x{FE0F}\x{FEFF}]+/u', '', $text);
    }

    private static function foldStyledRun(string $run): string
    {
        $chars = preg_split('//u', $run, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return $run;
        }

        $out = '';
        foreach ($chars as $char) {
            $cp = mb_ord($char, 'UTF-8');
            if (isset(self::LETTERLIKE_MAP[$cp])) {
                $out .= self::LETTERLIKE_MAP[$cp];
            } elseif ($cp >= 0x1D400 && $cp <= 0x1D6A3) {
                $offset = ($cp - 0x1D400) % 52;
                $out .= $offset < 26 ? chr(65 + $offset) : chr(97 + $offset - 26);
            } elseif ($cp >= 0x1D7CE && $cp <= 0x1D7FF) {
                $out .= chr(48 + (($cp - 0x1D7CE) % 10));
            } elseif ($cp >= 0xFF01 && $cp <= 0xFF5E) {
                $out .= chr($cp - 0xFEE0);
            } elseif ($cp === 0x3000) {
                $out .= ' ';
            } else {
                $out .= $char;
            }
        }

        return $out;
    }
}
