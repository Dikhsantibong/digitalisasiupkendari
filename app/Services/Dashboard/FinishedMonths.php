<?php

namespace App\Services\Dashboard;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the Operasi figures of the months that are over, so the dashboard of a
 * year does not read every sheet of 24 months again (± 2.000 queries a month).
 *
 * A kept month is read again as soon as an input dated in or before it, Data
 * Master or the calculation itself changes. Later inputs do not count: a
 * figure only looks back (the stand and the saldo of the month before).
 * One instance serves one request: it looks at the inputs once.
 */
class FinishedMonths
{
    /** Input tables by the column that holds their date. Logsheet readings count through their logsheet, touched on every save. */
    public const DATED = [
        'daily_engine_reports' => 'report_date',
        'engine_status_logs' => 'report_date',
        'fuel_facility_bbm_receipts' => 'tanggal',
        'operator_logsheets' => 'log_date',
        'operator_opnames' => 'tanggal',
        'operator_start_stops' => 'tanggal',
    ];

    /** Sheets with a year and a month. */
    public const MONTHLY = [
        'operasi_jam_mesin', 'operasi_mesin_harian', 'operasi_pemakaian_bbm', 'operasi_pemakaian_pelumas',
        'operasi_persediaan', 'operasi_rekaps', 'operasi_stand_meters',
    ];

    public const MASTERS = [
        'bbm_types', 'calibration_factors', 'fuel_tanks', 'kwh_meters', 'logsheet_parameters', 'lubricant_types',
        'machine_lubricant_type', 'machines', 'service_units', 'unit_status_codes', 'units',
    ];

    /** The classes the figures are calculated in, under app/Services. */
    private const CALCULATED_IN = ['Dashboard', 'Operasi', 'Operator'];

    private const KEPT_DAYS = 90;

    /** @var array<string, array<string, mixed>> month => figures */
    private array $figures = [];

    /** @var array<string, true> months with figures read in this request */
    private array $changed = [];

    /** @var array<string, array<string, array{rows: int, updated: string}>>|null table => month => its inputs */
    private ?array $inputs = null;

    private ?string $basis = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public function remember(string $key, int $month, int $year, Closure $read): mixed
    {
        if (Carbon::create($year, $month, 1)->endOfMonth()->isFuture()) {
            return $read();
        }

        $id = $this->id($year, $month);
        $this->figures[$id] ??= $this->load($id);

        if (! array_key_exists($key, $this->figures[$id])) {
            $this->figures[$id][$key] = $read();
            $this->changed[$id] = true;
        }

        return $this->figures[$id][$key];
    }

    /** Whether the month has anything to read: an input of its own, or one of the month before that is carried over. */
    public function hasInput(int $month, int $year): bool
    {
        $this->inputs ??= $this->inputs();
        $before = Carbon::create($year, $month, 1)->subMonth();
        $ids = [$this->id($year, $month), $this->id($before->year, $before->month)];

        foreach ($this->inputs as $months) {
            if (isset($months[$ids[0]]) || isset($months[$ids[1]])) {
                return true;
            }
        }

        return false;
    }

    /** Store what was read since the last call. */
    public function keep(): void
    {
        foreach (array_keys($this->changed) as $id) {
            $stamp = $this->stamp($id);
            if ($stamp !== null) {
                // Operasi and Logistik are read by two requests at the same time.
                $this->figures[$id] += $this->load($id);
                Cache::put($this->cacheKey($id), ['stamp' => $stamp, 'figures' => $this->figures[$id]], now()->addDays(self::KEPT_DAYS));
            }
        }

        $this->changed = [];
    }

    /**
     * @return array<string, mixed>
     */
    private function load(string $id): array
    {
        $stamp = $this->stamp($id);
        $kept = $stamp === null ? null : Cache::get($this->cacheKey($id));

        return is_array($kept) && ($kept['stamp'] ?? null) === $stamp ? $kept['figures'] : [];
    }

    /** Sorts as text: 2026-09 comes before 2026-10. */
    private function id(int $year, int $month): string
    {
        return sprintf('%04d-%02d', $year, $month);
    }

    private function cacheKey(string $id): string
    {
        return "dashboard-operasi:{$id}";
    }

    /**
     * What the figures of the month were read from. Null while an input was
     * saved this very moment: `updated_at` counts whole seconds, so a next
     * change in the same second would go unnoticed.
     */
    private function stamp(string $id): ?string
    {
        $inputs = $this->until($id);
        $this->basis ??= $this->basis();

        return $inputs['updated'] >= now()->subSeconds(2)->toDateTimeString() ? null : md5($this->basis.$inputs['stamp']);
    }

    /**
     * The inputs dated in or before the month.
     *
     * @return array{updated: string, stamp: string}
     */
    private function until(string $id): array
    {
        $this->inputs ??= $this->inputs();
        $latest = '';
        $stamp = '';

        foreach ($this->inputs as $table => $months) {
            $counted = array_filter($months, fn (string $month): bool => $month <= $id, ARRAY_FILTER_USE_KEY);
            $rows = array_sum(array_column($counted, 'rows'));
            $updated = max(['', ...array_column($counted, 'updated')]);
            $latest = max($latest, $updated);
            $stamp .= "|{$table}:{$rows}:{$updated}";
        }

        return ['updated' => $latest, 'stamp' => $stamp];
    }

    /**
     * @return array<string, array<string, array{rows: int, updated: string}>>
     */
    private function inputs(): array
    {
        $inputs = [];
        foreach (self::DATED as $table => $date) {
            $inputs[$table] = DB::table($table)
                ->selectRaw("substr({$date}, 1, 7) as in_month, count(*) as total, max(updated_at) as updated")
                ->groupBy('in_month')->get()
                ->mapWithKeys(fn (object $row): array => [(string) $row->in_month => ['rows' => (int) $row->total, 'updated' => (string) $row->updated]])
                ->all();
        }
        foreach (self::MONTHLY as $table) {
            $inputs[$table] = DB::table($table)
                ->selectRaw('year, month, count(*) as total, max(updated_at) as updated')
                ->groupBy('year', 'month')->get()
                ->mapWithKeys(fn (object $row): array => [$this->id((int) $row->year, (int) $row->month) => ['rows' => (int) $row->total, 'updated' => (string) $row->updated]])
                ->all();
        }

        return $inputs;
    }

    /** Data Master and the version of the calculation. */
    private function basis(): string
    {
        $basis = '';
        foreach (self::MASTERS as $table) {
            $row = DB::table($table)->selectRaw('count(*) as total, max(updated_at) as updated')->first();
            $basis .= "|{$table}:{$row->total}:{$row->updated}";
        }
        foreach (self::CALCULATED_IN as $folder) {
            foreach (glob(app_path("Services/{$folder}/*.php")) ?: [] as $file) {
                $basis .= '|'.filemtime($file);
            }
        }

        return $basis;
    }
}
