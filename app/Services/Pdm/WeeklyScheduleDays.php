<?php

namespace App\Services\Pdm;

use App\Models\Holiday;
use Illuminate\Support\Carbon;

/**
 * "Isi Jadwal Otomatis" of the PdM jadwal (user, 2026-12-11): once a week.
 * Every calendar week (Senin–Minggu) that has a workday in the month gets one
 * day — the preferred weekday, or the closest workday of that week when it is
 * a Sabtu / Minggu / libur or outside the month (a tie goes to the earlier day).
 */
class WeeklyScheduleDays
{
    /** Jumat: the 5S5R day (Jumat bersih). */
    public const FRIDAY = 5;

    /**
     * The days of the month (1-based) picked once a week.
     *
     * @param  int  $preferredWeekday  ISO weekday, 1 = Senin … 5 = Jumat
     * @return list<int>
     */
    public function days(int $year, int $month, int $preferredWeekday = self::FRIDAY): array
    {
        $workdays = $this->workdays($year, $month);
        $weeks = [];

        foreach ($workdays as $day) {
            $date = Carbon::create($year, $month, $day);
            $weeks[$date->isoFormat('GGGG-WW')][] = $day;
        }

        $picked = [];
        foreach ($weeks as $days) {
            usort($days, function (int $a, int $b) use ($year, $month, $preferredWeekday): int {
                $distance = fn (int $d): int => abs(Carbon::create($year, $month, $d)->dayOfWeekIso - $preferredWeekday);

                return [$distance($a), $a] <=> [$distance($b), $b];
            });
            $picked[] = $days[0];
        }

        sort($picked);

        return $picked;
    }

    /**
     * The weekday a person is staggered on, so the piket rotates Senin → Jumat.
     */
    public static function staggeredWeekday(int $index): int
    {
        return ($index % 5) + 1;
    }

    /**
     * Days of the month that are not Sabtu, Minggu or a libur.
     *
     * @return list<int>
     */
    public function workdays(int $year, int $month): array
    {
        $holidays = Holiday::query()
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->pluck('date')
            ->map(fn ($date): int => Carbon::parse($date)->day)
            ->all();

        $days = [];
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = Carbon::create($year, $month, $day);
            if (! $date->isWeekend() && ! in_array($day, $holidays, true)) {
                $days[] = $day;
            }
        }

        return $days;
    }
}
