<?php

namespace App\Services\UpKendari;

use App\Enums\PermissionName;
use App\Models\Unit;
use App\Models\UpKendariFormulirRecord;
use App\Models\User;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use App\Support\UpKendariFormulir;
use App\Support\UpKendariJadwal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The dashboard section of UP Kendari (user, 2026-12-24), read only from what
 * the unit fills in itself: the yearly Jadwal (rencana against realisasi) and
 * the CBM/PDM Formulir. Each half follows the view permission of its menu.
 */
class UpKendariDashboard
{
    /** Visits listed as coming up / not yet realised. */
    private const MAX_VISITS = 8;

    /** Months of measurements the trend can draw. */
    private const TREND_MONTHS = 12;

    public function __construct(private readonly JadwalSheet $sheet) {}

    /**
     * @param  Carbon|DashboardPeriod  $now  now, or the period of the dashboard
     * @return array{jadwal: array<string, mixed>|null, formulir: array<string, mixed>|null}
     */
    public function build(User $user, Carbon|DashboardPeriod $now): array
    {
        $period = DashboardPeriod::of($now)->inTimezone(PresenceRecorder::TIMEZONE);

        return [
            'jadwal' => $user->hasPermissionTo(PermissionName::UpKendariJadwalView) ? $this->jadwal($period) : null,
            'formulir' => $user->hasPermissionTo(PermissionName::UpKendariFormulirView) ? $this->formulir($period) : null,
        ];
    }

    /**
     * Per sheet the year it opens on. The n-th planned week of a pembangkit
     * counts as realised once it has n realisasi, whichever week that was.
     *
     * @return array<string, mixed>
     */
    private function jadwal(DashboardPeriod $period): array
    {
        $today = $period->end;
        // Of a past period every week of its last month is over.
        $current = $period->closed
            ? [$today->year, $today->month + 1, 1]
            : [$today->year, $today->month, intdiv($today->day - 1, 7) + 1];
        $sheets = [];
        $upcoming = [];
        $late = [];

        foreach (UpKendariJadwal::keys() as $key) {
            $year = $this->sheet->defaultYear($key, $today->year);
            $sheet = $this->sheet->build($key, $year);
            $monthly = ['rencana' => array_fill(0, 12, 0), 'realisasi' => array_fill(0, 12, 0)];
            $due = 0;
            $lateBefore = count($late);

            foreach ($sheet['rows'] as $row) {
                foreach (['rencana', 'realisasi'] as $status) {
                    foreach ($row[$status] as $week) {
                        $monthly[$status][(int) $week - 1]++;
                    }
                }

                foreach (array_values($row['rencana']) as $index => $week) {
                    [$month, $number] = array_map('intval', explode('-', $week));
                    $position = [$year, $month, $number];
                    $isDue = $position < $current;
                    $due += (int) $isDue;

                    if ($index < count($row['realisasi'])) {
                        continue;
                    }

                    $visit = [
                        'jadwal' => $key,
                        'title' => UpKendariJadwal::SHEETS[$key]['short'],
                        'site' => $row['name'],
                        'week' => UpKendariJadwal::weekLabel($week).' '.$year,
                        'position' => $year * 1000 + $month * 10 + $number,
                    ];
                    $isDue ? $late[] = $visit : $upcoming[] = $visit;
                }
            }

            $sheets[] = [
                'key' => $key,
                'title' => UpKendariJadwal::SHEETS[$key]['short'],
                'year' => $year,
                'rencana' => array_sum($monthly['rencana']),
                'realisasi' => array_sum($monthly['realisasi']),
                'due' => $due,
                'late' => count($late) - $lateBefore,
                'monthly' => [
                    'labels' => array_map(fn (int $month): string => mb_substr(Indonesian::monthName($month), 0, 3), range(1, 12)),
                    'series' => [
                        ['name' => 'Rencana', 'values' => $monthly['rencana']],
                        ['name' => 'Realisasi', 'values' => $monthly['realisasi']],
                    ],
                ],
            ];
        }

        return [
            'sheets' => $sheets,
            'upcoming' => $this->visits($upcoming),
            'upcoming_count' => count($upcoming),
            // The oldest first: they have waited longest.
            'late' => $this->visits($late),
            'late_count' => count($late),
        ];
    }

    /**
     * @param  list<array{jadwal: string, title: string, site: string, week: string, position: int}>  $visits
     * @return list<array{jadwal: string, title: string, site: string, week: string}>
     */
    private function visits(array $visits): array
    {
        return collect($visits)->sortBy('position')->take(self::MAX_VISITS)
            ->map(fn (array $visit): array => collect($visit)->except('position')->all())
            ->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formulir(DashboardPeriod $period): array
    {
        $today = $period->end;
        $months = $period->trend();
        $start = $today->copy()->startOfMonth()->subMonths(self::TREND_MONTHS - 1)->toDateString();

        /** @var Collection<int, UpKendariFormulirRecord> $records */
        $records = UpKendariFormulirRecord::query()->ofOpenSites()
            ->when($period->closed, fn ($query) => $query->whereDate('measured_at', '<=', $today->toDateString()))
            ->with('site:id,name')->orderBy('measured_at')->orderBy('id')
            ->get(['id', 'formulir', 'site_unit_id', 'measured_at', 'engine', 'titik_ambil_data', 'values', 'keterangan']);
        $latest = $records->groupBy('site_unit_id')->map(fn (Collection $perSite): Collection => $perSite->keyBy('formulir'));

        return [
            'forms' => array_map(fn (string $key): array => [
                'key' => $key,
                'title' => $this->shortTitle($key),
                'total' => $records->filter(fn (UpKendariFormulirRecord $r): bool => $r->formulir === $key && $r->measured_at->year === $today->year)->count(),
                'columns' => UpKendariFormulir::FORMS[$key]['columns'],
                'rows' => array_values(array_map(
                    fn (array $row): array => ['key' => $row['key'], 'label' => $row['label']],
                    array_filter(UpKendariFormulir::FORMS[$key]['rows'], fn (array $row): bool => in_array($row['key'], UpKendariFormulir::measuredRows($key), true)),
                )),
            ], UpKendariFormulir::keys()),
            'year' => $today->year,
            'monthly' => [
                'labels' => array_column($months, 'label'),
                'series' => array_map(fn (string $key): array => [
                    'name' => $this->shortTitle($key),
                    'values' => array_map(fn (array $m): int => $records->filter(
                        fn (UpKendariFormulirRecord $r): bool => $r->formulir === $key && $r->measured_at->month === $m['month'] && $r->measured_at->year === $m['year'],
                    )->count(), $months),
                ], UpKendariFormulir::keys()),
            ],
            // Per pembangkit the last measurement of each formulir, so a gap is seen at once.
            'coverage' => $this->sheet->sites()->map(fn (Unit $unit): array => [
                'site' => $unit->name,
                'dates' => array_map(function (string $key) use ($latest, $unit): ?array {
                    $record = $latest->get($unit->id)?->get($key);

                    return $record === null ? null : ['id' => $record->id, 'date' => $record->measured_at->format('Y-m-d')];
                }, UpKendariFormulir::keys()),
            ])->all(),
            'recent' => $records->sortByDesc(fn (UpKendariFormulirRecord $r): array => [$r->measured_at->timestamp, $r->id])->take(self::MAX_VISITS)
                ->map(fn (UpKendariFormulirRecord $r): array => [
                    'id' => $r->id,
                    'formulir' => $r->formulir,
                    'title' => $this->shortTitle($r->formulir),
                    'site' => $r->site->name,
                    'date' => $r->measured_at->format('Y-m-d'),
                    'engine' => $r->engine ?? '',
                    'status' => $this->status($r),
                    'keterangan' => $r->keterangan ?? '',
                ])->values()->all(),
            'measurements' => $records->filter(fn (UpKendariFormulirRecord $r): bool => $r->measured_at->toDateString() >= $start)
                ->map(fn (UpKendariFormulirRecord $r): array => [
                    'formulir' => $r->formulir,
                    'site' => $r->site->name,
                    'engine' => trim(($r->engine ?? '').($r->titik_ambil_data ? " · {$r->titik_ambil_data}" : ''), ' ·'),
                    'date' => $r->measured_at->format('Y-m-d'),
                    'values' => $this->numbers($r),
                    // A single number is drawn as the limit; a range is not.
                    'limits' => array_map(self::number(...), UpKendariFormulir::values($r->formulir, $r->values)['standard']),
                ])->values()->all(),
        ];
    }

    private function shortTitle(string $formulir): string
    {
        return str_replace('Formulir Pengukuran ', '', UpKendariFormulir::FORMS[$formulir]['title']);
    }

    /**
     * The STATUS cells as typed, each named after its column when there are several.
     */
    private function status(UpKendariFormulirRecord $record): string
    {
        return self::statusText($record->formulir, UpKendariFormulir::values($record->formulir, $record->values));
    }

    /**
     * @param  array<string, array<string, string>>  $values  {@see UpKendariFormulir::values()}
     */
    public static function statusText(string $formulir, array $values): string
    {
        $status = array_filter($values['status']);
        $labels = array_column(UpKendariFormulir::FORMS[$formulir]['columns'], 'label', 'key');

        return count($labels) === 1
            ? (string) reset($status)
            : implode(' · ', array_map(fn (string $column, string $text): string => "{$labels[$column]}: {$text}", array_keys($status), $status));
    }

    /**
     * The measured cells that hold a number ("6,59", "76 dB(A)"), row => column => number.
     *
     * @return array<string, array<string, float>>
     */
    private function numbers(UpKendariFormulirRecord $record): array
    {
        $values = UpKendariFormulir::values($record->formulir, $record->values);
        $numbers = [];
        foreach (UpKendariFormulir::measuredRows($record->formulir) as $row) {
            foreach ($values[$row] as $column => $text) {
                $number = self::number($text);
                if ($number !== null) {
                    $numbers[$row][$column] = $number;
                }
            }
        }

        return $numbers;
    }

    /**
     * An Indonesian number with an optional unit behind it: "1.250,5 ppm" is
     * 1250.5, "0.18" is 0.18. A range or plain text is no number.
     */
    public static function number(string $text): ?float
    {
        if (! preg_match('/^\s*(-?[\d.,]*\d)\s*(?![\d\-–])[^\d]*$/u', $text, $match)) {
            return null;
        }

        $digits = $match[1];
        if (str_contains($digits, ',')) {
            $digits = str_replace(',', '.', str_replace('.', '', $digits));
        } elseif (preg_match('/^-?[1-9]\d{0,2}(\.\d{3})+$/', $digits)) {
            $digits = str_replace('.', '', $digits);
        }

        return is_numeric($digits) ? (float) $digits : null;
    }
}
