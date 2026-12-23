<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The yearly jadwal sheets of UP Kendari (user, 2026-12-24): one row pair
 * (Rencana / Realisasi) per pembangkit of the Master Unit and one column per
 * week. A new sheet of this shape is one entry in SHEETS, a thin page in
 * resources/js/pages/up-kendari/jadwal/{key} and its menu tiles.
 *
 * - `short`: the title where space is small (dashboard);
 * - `heading`: the letterhead lines, {year} is replaced;
 * - `colors`: the fills of the Excel template (RRGGBB);
 * - `travel_column`: LAMA PERJALANAN per pembangkit, typed on the sheet;
 * - `status_column`: RENCANA / REALISASI in a column of their own;
 * - `document_box`: Nomor Dokumen … Halaman at the right of the letterhead
 *   instead of the MKP logo;
 * - `activities`: full-height kegiatan columns and red weeks;
 * - `items`: the default "Item CBM Rutin" list under the table (null = none).
 */
class UpKendariJadwal
{
    public const MONTHS = ['JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI', 'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOPEMBER', 'DESEMBER'];

    public const DOCUMENT_FIELDS = ['nomor', 'tanggal_terbit', 'revisi', 'halaman'];

    /** @var array<string, array{title: string, short: string, heading: list<string>, colors: array<string, string|null>, travel_column: bool, status_column: bool, document_box: bool, activities: bool, items: list<string>|null}> */
    public const SHEETS = [
        'cbm-quarterly' => [
            'title' => 'Jadwal Condition Based Maintenance Quarterly',
            'short' => 'Jadwal CBM Quarterly',
            'heading' => [
                'PT PLN NUSANTARA POWER',
                'INTEGRATED MANAGEMENT SYSTEM',
                'JADWAL CONDITION BASED MAINTENANCE QUARTERLY TAHUN {year}',
                'UNIT PEMBANGKITAN KENDARI',
            ],
            'colors' => ['header' => '00B0F0', 'separator' => 'FFC000', 'rencana' => '92D050', 'realisasi' => '00B0F0', 'rencana_label' => null, 'realisasi_label' => '00B0F0'],
            'travel_column' => false,
            'status_column' => false,
            'document_box' => true,
            'activities' => true,
            'items' => [
                'Haliza 10 (Diesel Diagnostic)',
                'Oneprod Falcon (Vibration Rotating Analyzer)',
                'Thermo Imaginer',
                'Sonavu (Ultrasound camera/partial discharge)',
            ],
        ],
        'tim-cbm-pdm' => [
            'title' => 'Jadwal Tim CBM PDM dan MATLEV',
            'short' => 'Jadwal Tim CBM PDM',
            'heading' => [
                'PT PLN NUSANTARA POWER',
                'INTEGRATED MANAGEMENT SYSTEM',
                'JADWAL TIM CBM PDM DAN MATLEV UNIT PEMBANGKITAN KENDARI TAHUN {year}',
            ],
            'colors' => ['header' => 'B4C6E7', 'separator' => 'FFF2CC', 'rencana' => '305496', 'realisasi' => '92D050', 'rencana_label' => '9BC2E6', 'realisasi_label' => null],
            'travel_column' => false,
            'status_column' => true,
            'document_box' => false,
            'activities' => false,
            'items' => null,
        ],
        'air-pendingin' => [
            'title' => 'Jadwal CBM Pengujian Kualitas Air Pendingin Engine',
            'short' => 'Jadwal Air Pendingin',
            'heading' => [
                'PT PLN NUSANTARA POWER',
                'INTEGRATED MANAGEMENT SYSTEM',
                'JADWAL CBM PENGUJIAN KUALITAS AIR PENDINGIN ENGINE UNIT PEMBANGKITAN KENDARI TAHUN {year}',
            ],
            'colors' => ['header' => 'B4C6E7', 'separator' => 'FFF2CC', 'rencana' => 'BDD7EE', 'realisasi' => '92D050', 'rencana_label' => '9BC2E6', 'realisasi_label' => null],
            'travel_column' => true,
            'status_column' => true,
            'document_box' => false,
            'activities' => false,
            'items' => null,
        ],
    ];

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::SHEETS);
    }

    /**
     * The months that hold five weeks when nothing is set for the year: a week
     * belongs to the month of its Thursday, and the year starts at its first
     * Monday, so Januari always has four (the 52 columns of the 2026 sheet).
     *
     * @return list<int>
     */
    public static function defaultFiveWeekMonths(int $year): array
    {
        return array_values(array_filter(range(2, 12), function (int $month) use ($year): bool {
            $first = CarbonImmutable::create($year, $month, 1);

            return $first->addDays((4 - $first->dayOfWeekIso + 7) % 7)->addWeeks(4)->month === $month;
        }));
    }

    /**
     * @return array{five_week_months: list<int>, red_weeks: list<string>, activities: list<array{week: string, label: string}>, document: array<string, string>, items: list<string>}
     */
    public static function defaultSettings(string $key, int $year): array
    {
        return [
            'five_week_months' => self::defaultFiveWeekMonths($year),
            'red_weeks' => [],
            'activities' => [],
            'document' => array_fill_keys(self::DOCUMENT_FIELDS, ''),
            'items' => self::SHEETS[$key]['items'] ?? [],
        ];
    }

    /**
     * Every week column of the year as "{month}-{week}", in order.
     *
     * @param  list<int>  $fiveWeekMonths
     * @return list<string>
     */
    public static function weekKeys(array $fiveWeekMonths): array
    {
        $keys = [];
        foreach (range(1, 12) as $month) {
            foreach (range(1, in_array($month, $fiveWeekMonths, true) ? 5 : 4) as $week) {
                $keys[] = "{$month}-{$week}";
            }
        }

        return $keys;
    }

    /** "M2 Maret" of "3-2". */
    public static function weekLabel(string $weekKey): string
    {
        [$month, $week] = explode('-', $weekKey);

        return "M{$week} ".ucfirst(strtolower(self::MONTHS[(int) $month - 1]));
    }
}
