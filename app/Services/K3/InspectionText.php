<?php

namespace App\Services\K3;

/**
 * Readable text for the Inspeksi Checklist values that are kept as JSON: the team
 * (`["Dedi","Mahnan"]`) and the count per kotak P3K (`{"P3K-1":"2"}`). Stored
 * values are never rewritten; `counts()` reads both the JSON and the readable text,
 * so a value saved again from the page still feeds the Pengusahaan K3.
 */
class InspectionText
{
    /** JSON list → "A, B"; JSON map → "P3K-1: 2, P3K-2: 1"; anything else unchanged. */
    public static function readable(?string $value): ?string
    {
        $decoded = self::decode($value);

        if ($decoded === null) {
            return $value;
        }

        if (array_is_list($decoded)) {
            return implode(', ', array_filter(array_map(fn (mixed $item): string => trim((string) $item), $decoded), fn (string $item): bool => $item !== ''));
        }

        return implode(', ', array_map(
            fn (string|int $key, mixed $item): string => $key.': '.(trim((string) $item) === '' ? '-' : trim((string) $item)),
            array_keys($decoded),
            $decoded,
        ));
    }

    /** Like readable(), but one short value when every kotak holds the same: "2 per kotak". */
    public static function summary(?string $value): string
    {
        $counts = self::counts($value);
        $values = array_unique(array_map(strval(...), $counts));

        return count($counts) > 1 && count($values) === 1 && reset($values) !== ''
            ? reset($values).' per kotak'
            : (string) self::readable($value);
    }

    /**
     * The count per kotak, from the JSON or from the readable text.
     *
     * @return array<string|int, string|null>
     */
    public static function counts(?string $value): array
    {
        $decoded = self::decode($value);

        if ($decoded !== null) {
            return array_is_list($decoded) ? [] : array_map(fn (mixed $item): ?string => $item === null ? null : trim((string) $item), $decoded);
        }

        $counts = [];
        foreach (explode(',', (string) $value) as $part) {
            $pair = array_map(trim(...), explode(':', $part));

            if (count($pair) !== 2 || $pair[0] === '') {
                return [];
            }

            $counts[$pair[0]] = in_array($pair[1], ['', '-'], true) ? null : $pair[1];
        }

        return $counts;
    }

    /** @return array<string|int, scalar|null>|null null when the value is not a flat JSON list or map */
    private static function decode(?string $value): ?array
    {
        $decoded = json_decode((string) $value, true);

        return is_array($decoded) && array_filter($decoded, is_array(...)) === [] ? $decoded : null;
    }
}
