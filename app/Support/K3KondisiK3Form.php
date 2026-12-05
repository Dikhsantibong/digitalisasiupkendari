<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Template defaults and options for Form Laporan Unsafe Action & Unsafe Condition (Kondisi K3).
 * Matches the official PLN NP UP Kendari Form Laporan Unsafe Action dan Unsafe Condition sheet.
 */
final class K3KondisiK3Form
{
    /** Near Miss, Safety Suggestion, Accident & Positive Action added (user, 2026-12-05). */
    public const KATEGORI = [
        'Unsafe Action',
        'Unsafe Condition',
        'Near Miss',
        'Safety Suggestion',
        'Accident',
        'Positive Action',
    ];

    public const STATUS = [
        'Closed',
        'Open',
        'On Progress',
    ];

    /**
     * The finding date as Y-m-d for the date picker. Rows typed before the
     * picker (free text such as "01/08/2026") are read as d/m/Y; anything
     * that is not a date ("-", "Agustus") gives null.
     */
    public static function tanggal(?string $periode): ?string
    {
        $value = trim((string) $periode);
        if ($value === '' || $value === '-') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'j/n/Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);
            } catch (\Throwable) {
                continue;
            }
            if ($date !== null && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /**
     * What a saved row keeps in `periode`: the picked date (Y-m-d), else the
     * free text sent (older clients) or kept from before the picker, else "-".
     */
    public static function periodeToStore(?string $periode, ?string $periodeLama): string
    {
        $date = self::tanggal($periode);
        if ($date !== null) {
            return $date;
        }

        foreach ([$periode, $periodeLama] as $text) {
            $text = trim((string) $text);
            if ($text !== '' && $text !== '-') {
                return $text;
            }
        }

        return '-';
    }

    /**
     * Builds default blank rows if no rows have been saved yet.
     *
     * @return list<array<string, mixed>>
     */
    public static function defaultRows(): array
    {
        $rows = [];
        for ($i = 1; $i <= 4; $i++) {
            $rows[] = [
                'id' => null,
                'no_urut' => (string) $i,
                'periode' => null,
                'kategori' => $i % 2 === 1 ? 'Unsafe Action' : 'Unsafe Condition',
                'temuan' => '',
                'kondisi' => '',
                'tindak_lanjut' => '',
                'rekomendasi' => '',
                'lokasi' => '',
                'keterangan' => 'Open',
                'eviden_sebelum' => null,
                'eviden_sesudah' => null,
                'sort_order' => $i - 1,
            ];
        }

        return $rows;
    }
}
