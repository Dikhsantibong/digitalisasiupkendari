<?php

namespace App\Support;

use App\Models\Unit;
use Illuminate\Support\Str;

/**
 * The number of an SPKL (form lembur), e.g. "07/XI/UWW/2026": the running
 * number of the unit in that month, the month in Roman figures, the unit's
 * code and the year.
 */
class SpklNumber
{
    private const MONTHS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /** Codes that cannot be derived from the name (Wangi-Wangi would read as Wua-Wua). */
    private const CODES = [
        'PLTD-WANGIWANGI' => 'UWG',
        'PLTD-POASIA-CONT' => 'UPC',
    ];

    public static function make(Unit $unit, int $sequence, int $month, int $year): string
    {
        return sprintf('%02d/%s/%s/%d', $sequence, self::MONTHS[$month - 1], self::unitCode($unit), $year);
    }

    /**
     * "U" with the initials of the place (PLTD Wua-Wua → UWW), or its first
     * two letters when the name is one word (PLTD Poasia → UPO).
     */
    public static function unitCode(Unit $unit): string
    {
        $code = self::CODES[Str::upper((string) $unit->code)] ?? null;
        if ($code !== null) {
            return $code;
        }

        $place = trim((string) preg_replace('/^(?:UL\s*)?(?:PLT[A-Z]*|UP)\b/iu', '', $unit->name));
        $words = array_values(array_filter(preg_split('/[^\pL\pN]+/u', $place !== '' ? $place : $unit->name) ?: []));

        return 'U'.Str::upper(count($words) > 1
            ? implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), array_slice($words, 0, 3)))
            : mb_substr($words[0] ?? 'NIT', 0, 2));
    }
}
