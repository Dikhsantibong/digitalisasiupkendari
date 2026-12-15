<?php

namespace App\Services\Har;

use App\Models\HarLubeQuality;
use Illuminate\Support\Carbon;

/**
 * Realisasi Monitoring Pelumas follows the Formulir PdM — Pengukuran Kualitas
 * Pelumas (user, 2026-12-10): every test date of a machine is a realisasi day
 * ("v"), next to the days typed on the sheet.
 */
class PelumasRealisasiSync
{
    /** The mark of a realisasi day on the pelumas sheets. */
    public const MARK = 'v';

    /**
     * The test days of the month per machine.
     *
     * @param  int|list<int>  $unitIds
     * @return array<int, list<int>>
     */
    public static function testDays(int|array $unitIds, int $year, int $month): array
    {
        $ids = is_array($unitIds) ? $unitIds : [$unitIds];

        return HarLubeQuality::query()
            ->whereIn('unit_id', $ids)
            ->whereNotNull('machine_id')
            ->whereYear('test_date', $year)
            ->whereMonth('test_date', $month)
            ->get(['machine_id', 'test_date'])
            ->groupBy('machine_id')
            ->map(fn ($tests): array => $tests->map(fn (HarLubeQuality $test): int => Carbon::parse($test->test_date)->day)->unique()->sort()->values()->all())
            ->all();
    }

    /**
     * A realisasi day map with the formulir test days added.
     *
     * @param  array<int|string, mixed>  $days
     * @param  list<int>  $testDays
     * @return array<string, mixed>
     */
    public static function merge(array $days, array $testDays): array
    {
        foreach ($testDays as $day) {
            if (trim((string) ($days[(string) $day] ?? $days[$day] ?? '')) === '') {
                $days[(string) $day] = self::MARK;
            }
        }

        return $days;
    }
}
