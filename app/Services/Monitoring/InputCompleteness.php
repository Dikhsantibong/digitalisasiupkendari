<?php

namespace App\Services\Monitoring;

use App\Enums\MachineStatus;
use App\Enums\UnitType;
use App\Models\Unit;
use App\Services\Logistik\LogistikShiftAttendance;
use App\Services\Operasi\LogsheetMachineHours;
use App\Services\Operator\PresenceRecorder;
use App\Services\Reports\UlReportScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How complete each unit's inputs are for a month, for every entry of the
 * {@see InputCatalog}: one grouped query per input across all units.
 *
 * A daily input counts the days filled against the days due (the whole month
 * once it has passed, up to today in the current month); a per-machine input
 * counts machine-days against active machines × days due; any other input is
 * filled (100%) or not (0%). Nothing is due in a future month (null), nor from
 * the UP office, which runs no plant: it only shows what it did fill.
 *
 * A sheet the TL fills once for several units is stored on one of them
 * ({@see UlReportScope::sheetHeads()}) and counts for every unit it covers.
 */
class InputCompleteness
{
    /** Sheets of the Operasi and Pemeliharaan pages kept once per lingkup TL; the `k3_pengusahaan_*` ones are kept once per UL. */
    private const TEAM_LEADER_SHEETS = [
        'operasi_ikhtisar_sentrals', 'operasi_stand_meters', 'operasi_pemakaian_bbm', 'operasi_pemakaian_pelumas',
        'operasi_persediaan', 'operasi_jam_mesin', 'operasi_mesin_harian', 'operasi_rekaps', 'document_records',
        'maintenance_schedules',
    ];

    /** @var array<string, bool> */
    private array $columns = [];

    /** @var array{hours: array<string, array<int, array{filled: int, last: string|null}>>, gangguan: array<int, array{filled: int, last: string|null}>}|null */
    private ?array $logsheetSummary = null;

    /** @var array<int, array{tl: int, ul: int}> unit id => the units its shared sheets are stored on */
    private array $sheetHeads = [];

    /** @var array<string, array<int, array{filled: int, last: string|null}>> tables already counted in this build: several inputs share a source */
    private array $measured = [];

    public function __construct(
        private readonly InputCatalog $catalog,
        private readonly LogistikShiftAttendance $logistikShift,
    ) {}

    /**
     * @param  Collection<int, Unit>  $units
     * @param  list<string>|null  $groups  only these {@see InputCatalog::GROUPS} (null = all)
     * @return array{
     *     state: 'past'|'current'|'future',
     *     days_due: int,
     *     days_in_month: int,
     *     entries: list<array<string, mixed>>,
     *     units: list<array{id: int, name: string, percent: int|null, groups: array<string, int|null>, cells: array<string, array{filled: int, expected: int, percent: int|null, last: string|null}>}>,
     *     groups: array<string, int|null>,
     *     percent: int|null
     * }
     */
    public function build(Collection $units, int $month, int $year, ?Carbon $today = null, ?array $groups = null): array
    {
        $this->logsheetSummary = null;
        $this->measured = [];
        $today ??= Carbon::now(PresenceRecorder::TIMEZONE);
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth();
        $daysInMonth = (int) $start->daysInMonth;
        $state = match (true) {
            $end->lt($today->copy()->startOfDay()) => 'past',
            $start->gt($today) => 'future',
            default => 'current',
        };
        $daysDue = match ($state) {
            'past' => $daysInMonth,
            'future' => 0,
            default => (int) $today->day,
        };

        $unitIds = $units->pluck('id')->all();
        $this->sheetHeads = UlReportScope::sheetHeads($unitIds);
        $offices = Unit::query()->whereIn('id', $unitIds)->where('type', UnitType::Up)->pluck('id')->flip();
        $machines = DB::table('machines')->whereIn('unit_id', $unitIds)->where('is_active', true)
            ->selectRaw('unit_id, COUNT(*) as total')->groupBy('unit_id')->pluck('total', 'unit_id');

        $groupKeys = array_values(array_filter(array_keys(InputCatalog::GROUPS), fn (string $g): bool => $groups === null || in_array($g, $groups, true)));
        $entries = array_values(array_filter($this->catalog->entries(), fn (array $e): bool => in_array($e['group'], $groupKeys, true) && Schema::hasTable($e['table'])));
        $cells = [];

        foreach ($entries as $entry) {
            $rows = $this->measure($entry, $unitIds, $month, $year, $start, $end);

            foreach ($units as $unit) {
                $row = $rows[$unit->id] ?? ['filled' => 0, 'last' => null];
                $expected = match ($entry['kind']) {
                    'daily', 'daily_day' => $daysDue,
                    'daily_engine' => $daysDue * (int) ($machines[$unit->id] ?? 0),
                    'count' => $state === 'future' ? 0 : (int) $entry['expected'],
                    default => $state === 'future' ? 0 : 1,
                };
                $filled = (int) $row['filled'];
                if ($filled === 0 && $offices->has($unit->id)) {
                    $expected = 0;
                }
                if (! empty($row['complete']) && $expected > 0) {
                    $filled = max($filled, $expected);
                }
                $percent = $expected === 0 ? null : (int) min(100, round(min($filled, $expected) / $expected * 100));

                $cells[$unit->id][$entry['key']] = [
                    'filled' => $filled,
                    'expected' => $expected,
                    'percent' => $percent,
                    'last' => $row['last'],
                ];
            }
        }

        $average = function (array $values): ?int {
            $list = array_values(array_filter($values, fn ($v): bool => $v !== null));

            return $list === [] ? null : (int) round(array_sum($list) / count($list));
        };

        $unitRows = $units->map(function (Unit $unit) use ($cells, $entries, $average, $groupKeys): array {
            $groups = [];
            foreach ($groupKeys as $group) {
                $groups[$group] = $average(array_map(
                    fn (array $e): ?int => $cells[$unit->id][$e['key']]['percent'],
                    array_filter($entries, fn (array $e): bool => $e['group'] === $group),
                ));
            }

            return [
                'id' => $unit->id,
                'name' => $unit->name,
                'percent' => $average(array_map(fn (array $e): ?int => $cells[$unit->id][$e['key']]['percent'], $entries)),
                'groups' => $groups,
                'cells' => $cells[$unit->id] ?? [],
            ];
        })->values()->all();

        $groups = [];
        foreach ($groupKeys as $group) {
            $groups[$group] = $average(array_column(array_column($unitRows, 'groups'), $group));
        }

        return [
            'state' => $state,
            'days_due' => $daysDue,
            'days_in_month' => $daysInMonth,
            'entries' => array_map(fn (array $e): array => [
                'key' => $e['key'],
                'group' => $e['group'],
                'label' => $e['label'],
                'period' => $e['period'],
                'kind' => $e['kind'],
                'route' => $e['route'],
                'params' => $e['params'] ?? [],
            ], $entries),
            'units' => $unitRows,
            'groups' => $groups,
            'percent' => $average(array_column($unitRows, 'percent')),
        ];
    }

    /**
     * Filled count & last change per unit for one input, including auto-pulled
     * upstream sources when declared on the catalog entry.
     *
     * @param  array<string, mixed>  $entry
     * @param  list<int>  $unitIds
     * @return array<int, array{filled: int, last: string|null, complete?: bool}>
     */
    private function measure(array $entry, array $unitIds, int $month, int $year, Carbon $start, Carbon $end): array
    {
        if ($unitIds === []) {
            return [];
        }

        $sources = $entry['sources'] ?? [];
        if (count($sources) === 1 && ($sources[0]['derived'] ?? null) === 'ikhtisar_sentral') {
            return $this->measureIkhtisarSentral($unitIds, $month, $year, $start, $end);
        }

        return $this->merge(
            $this->measureTable($entry, $unitIds, $month, $year, $start, $end),
            $this->measureSources($sources, $unitIds, $month, $year, $start, $end),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @param  list<int>  $unitIds
     * @return array<int, array{filled: int, last: string|null, complete?: bool}>
     */
    private function measureSources(array $sources, array $unitIds, int $month, int $year, Carbon $start, Carbon $end): array
    {
        $results = [];

        foreach ($sources as $source) {
            $results = $this->merge($results, match (true) {
                isset($source['parts']) => $this->measureParts($source, $unitIds, $month, $year, $start, $end),
                isset($source['derived']) => $this->measureDerived($source, $unitIds, $month, $year, $start, $end),
                default => Schema::hasTable($source['table']) ? $this->measureTable($source, $unitIds, $month, $year, $start, $end) : [],
            });
        }

        return $results;
    }

    /**
     * How many parts of a sheet have a source, or 1 when `every` part has.
     *
     * @param  array{parts: list<list<array<string, mixed>>>, every?: bool}  $source
     * @param  list<int>  $unitIds
     * @return array<int, array{filled: int, last: string|null}>
     */
    private function measureParts(array $source, array $unitIds, int $month, int $year, Carbon $start, Carbon $end): array
    {
        $results = [];

        foreach ($source['parts'] as $sources) {
            foreach ($this->measureSources($sources, $unitIds, $month, $year, $start, $end) as $unitId => $row) {
                if ($row['filled'] > 0) {
                    $results[$unitId] = [
                        'filled' => ($results[$unitId]['filled'] ?? 0) + 1,
                        'last' => $this->latestStamp($results[$unitId]['last'] ?? null, $row['last']),
                    ];
                }
            }
        }

        return empty($source['every'])
            ? $results
            : array_filter(array_map(fn (array $row): array => [...$row, 'filled' => intdiv($row['filled'], count($source['parts']))], $results), fn (array $row): bool => $row['filled'] > 0);
    }

    /**
     * The rows of a table per unit; a sheet stored once for several units
     * counts for each of them.
     *
     * @param  array<string, mixed>  $spec
     * @param  list<int>  $unitIds
     * @return array<int, array{filled: int, last: string|null}>
     */
    private function measureTable(array $spec, array $unitIds, int $month, int $year, Carbon $start, Carbon $end): array
    {
        $key = serialize(array_intersect_key($spec, array_flip(['table', 'kind', 'date', 'day', 'distinct', 'unit', 'where', 'filled'])));
        if (isset($this->measured[$key])) {
            return $this->measured[$key];
        }

        $level = match (true) {
            in_array($spec['table'], self::TEAM_LEADER_SHEETS, true) => 'tl',
            str_starts_with($spec['table'], 'k3_pengusahaan_') => 'ul',
            default => null,
        };
        $heads = $level === null ? [] : array_map(fn (array $head): int => $head[$level], $this->sheetHeads);
        $rows = $this->countRows($spec, array_values(array_unique([...$unitIds, ...array_values($heads)])), $month, $year, $start, $end);

        foreach ($heads as $unitId => $headId) {
            if ($headId !== $unitId && isset($rows[$headId])) {
                $rows = $this->merge($rows, [$unitId => $rows[$headId]]);
            }
        }

        return $this->measured[$key] = array_intersect_key($rows, array_flip($unitIds));
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<int>  $unitIds
     * @return array<int, array{filled: int, last: string|null}>
     */
    private function countRows(array $spec, array $unitIds, int $month, int $year, Carbon $start, Carbon $end): array
    {
        $table = $spec['table'];
        $unit = isset($spec['unit']) ? "COALESCE({$table}.{$spec['unit']}, {$table}.unit_id)" : "{$table}.unit_id";
        $query = DB::table($table)->whereIn(DB::raw($unit), $unitIds);

        foreach ($spec['where'] ?? [] as $column => $value) {
            $query->where("{$table}.{$column}", $value);
        }

        if (isset($spec['filled'])) {
            $query->whereAny(array_map(fn (string $column): string => "{$table}.{$column}", $spec['filled']), '>', 0);
        }

        $range = fn (Builder $q, string $column) => $q->whereBetween("{$table}.{$column}", [$start->toDateString(), $end->toDateString().' 23:59:59']);

        match ($spec['kind']) {
            'month', 'daily_day', 'count' => $query->where("{$table}.year", $year)->where("{$table}.month", $month),
            'year' => $query->where("{$table}.year", $year),
            'date', 'daily', 'daily_engine' => $range($query, $spec['date']),
            'period' => $query->join('report_periods', 'report_periods.id', '=', "{$table}.report_period_id")
                ->where('report_periods.year', $year)->where('report_periods.month', $month),
        };

        $last = $this->hasColumn($table, 'updated_at') ? "MAX({$table}.updated_at)" : 'NULL';

        if ($spec['kind'] === 'daily_engine') {
            // One row per (unit, machine, day), counted per unit.
            $rows = (clone $query)->selectRaw("{$table}.unit_id as unit_id, {$table}.engine_id as engine_id, DATE({$table}.{$spec['date']}) as day")
                ->groupBy("{$table}.unit_id", "{$table}.engine_id", DB::raw("DATE({$table}.{$spec['date']})"))
                ->get()->countBy('unit_id');
            $lasts = $query->selectRaw("{$table}.unit_id as unit_id, {$last} as last")->groupBy("{$table}.unit_id")->pluck('last', 'unit_id');

            return $rows->map(fn (int $count, $unitId): array => ['filled' => $count, 'last' => $this->stamp($lasts[$unitId] ?? null)])->all();
        }

        $count = match ($spec['kind']) {
            'daily' => "COUNT(DISTINCT DATE({$table}.{$spec['date']}))",
            'daily_day' => "COUNT(DISTINCT {$table}.{$spec['day']})",
            'count' => "COUNT(DISTINCT {$table}.{$spec['distinct']})",
            default => 'COUNT(*)',
        };

        return $query->selectRaw("{$unit} as unit_id, {$count} as filled, {$last} as last")
            ->groupBy(DB::raw($unit))->get()
            ->mapWithKeys(fn ($row): array => [(int) $row->unit_id => ['filled' => (int) $row->filled, 'last' => $this->stamp($row->last)]])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  list<int>  $unitIds
     * @return array<int, array{filled: int, last: string|null, complete?: bool}>
     */
    private function measureDerived(array $source, array $unitIds, int $month, int $year, Carbon $start, Carbon $end): array
    {
        return match ($source['derived']) {
            'logsheet_hours' => $this->logsheetHoursSummary($unitIds, $start, $end)['hours'][(string) $source['jenis']] ?? [],
            'logsheet_gangguan' => $this->logsheetHoursSummary($unitIds, $start, $end)['gangguan'],
            'star_stop_hours' => $this->measureStarStopCategory($unitIds, (string) $source['category'], $start, $end, ! empty($source['require_duration'])),
            'logsheet_peak_load' => $this->measureLogsheetPeakLoad($unitIds, $start, $end),
            'k3_inspection' => $this->measureK3Inspection($unitIds, $month, $year, (string) $source['form_code']),
            'logistik_shift_attendance' => $this->logistikShift->completenessSummary($unitIds, $month, $year, $start, $end),
            default => [],
        };
    }

    /**
     * Ikhtisar Sentral: deduplicated (machine, day) entries from DailyEngineReport
     * and OperatorLogsheet, or 100% when the monthly Ikhtisar Sentral sheet was saved.
     *
     * @param  list<int>  $unitIds
     * @return array<int, array{filled: int, last: string|null, complete?: bool}>
     */
    private function measureIkhtisarSentral(array $unitIds, int $month, int $year, Carbon $start, Carbon $end): array
    {
        $machineDays = [];
        $lasts = [];

        $dailyRows = DB::table('daily_engine_reports')
            ->whereIn('unit_id', $unitIds)
            ->whereBetween('report_date', [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->selectRaw('unit_id, engine_id, DATE(report_date) as day, MAX(updated_at) as last')
            ->groupBy('unit_id', 'engine_id', DB::raw('DATE(report_date)'))
            ->get();

        foreach ($dailyRows as $row) {
            $unitId = (int) $row->unit_id;
            $machineDays[$unitId][$row->engine_id.'|'.$row->day] = true;
            $lasts[$unitId] = $this->latestStamp($lasts[$unitId] ?? null, $this->stamp($row->last));
        }

        if (Schema::hasTable('operator_logsheets')) {
            $hasSlotStatuses = $this->hasColumn('operator_logsheets', 'slot_statuses');
            $hasReadings = Schema::hasTable('operator_logsheet_readings');

            if ($hasSlotStatuses || $hasReadings) {
                $logRows = DB::table('operator_logsheets')
                    ->whereIn('unit_id', $unitIds)
                    ->whereBetween('log_date', [$start->toDateString(), $end->toDateString().' 23:59:59'])
                    ->where(function (Builder $q) use ($hasSlotStatuses, $hasReadings): void {
                        if ($hasSlotStatuses) {
                            $q->whereNotNull('slot_statuses')->where('slot_statuses', '!=', '[]');
                        }
                        if ($hasReadings) {
                            $method = $hasSlotStatuses ? 'orWhereExists' : 'whereExists';
                            $q->{$method}(function (Builder $sub): void {
                                $sub->select(DB::raw('1'))
                                    ->from('operator_logsheet_readings')
                                    ->whereColumn('operator_logsheet_readings.logsheet_id', 'operator_logsheets.id');
                            });
                        }
                    })
                    ->selectRaw('unit_id, engine_id, DATE(log_date) as day, MAX(updated_at) as last')
                    ->groupBy('unit_id', 'engine_id', DB::raw('DATE(log_date)'))
                    ->get();

                foreach ($logRows as $row) {
                    $unitId = (int) $row->unit_id;
                    $machineDays[$unitId][$row->engine_id.'|'.$row->day] = true;
                    $lasts[$unitId] = $this->latestStamp($lasts[$unitId] ?? null, $this->stamp($row->last));
                }
            }
        }

        foreach ($this->restingDays($unitIds, $start, $end) as $unitId => $days) {
            foreach (array_keys($days) as $machineDay) {
                $machineDays[$unitId][$machineDay] = true;
            }
        }

        $results = [];
        foreach ($machineDays as $unitId => $days) {
            $results[$unitId] = ['filled' => count($days), 'last' => $lasts[$unitId] ?? null];
        }

        if (Schema::hasTable('operasi_ikhtisar_sentrals')) {
            foreach ($this->measureTable(['table' => 'operasi_ikhtisar_sentrals', 'kind' => 'month'], $unitIds, $month, $year, $start, $end) as $unitId => $row) {
                $results[$unitId] = [
                    'filled' => $results[$unitId]['filled'] ?? 0,
                    'last' => $this->latestStamp($results[$unitId]['last'] ?? null, $row['last']),
                    'complete' => true,
                ];
            }
        }

        return $results;
    }

    /**
     * The days of the period without any logsheet entry while the machine stayed
     * in its last non-OPS status ({@see LogsheetMachineHours::carriedDays()}).
     *
     * @param  list<int>  $unitIds
     * @return array<int, array<string, MachineStatus>> unit id => "machine id|date" => status
     */
    private function restingDays(array $unitIds, Carbon $start, Carbon $end): array
    {
        if (! Schema::hasTable('operator_logsheet_readings') || ! $this->hasColumn('operator_logsheets', 'slot_statuses')) {
            return [];
        }

        $unitOf = DB::table('machines')->whereIn('unit_id', $unitIds)->where('is_active', true)->pluck('unit_id', 'id')->all();
        $days = [];
        foreach (app(LogsheetMachineHours::class)->carriedDays(array_keys($unitOf), $start->toDateString(), $end->toDateString())['resting'] as $machineId => $dates) {
            foreach ($dates as $date => $status) {
                $days[(int) $unitOf[$machineId]][$machineId.'|'.$date] = $status;
            }
        }

        return $days;
    }

    /**
     * Batched calculation of Jam Pembangkit hours and FO gangguan transitions
     * from `operator_logsheets.slot_statuses` across all units.
     *
     * @param  list<int>  $unitIds
     * @return array{hours: array<string, array<int, array{filled: int, last: string|null}>>, gangguan: array<int, array{filled: int, last: string|null}>}
     */
    private function logsheetHoursSummary(array $unitIds, Carbon $start, Carbon $end): array
    {
        if ($this->logsheetSummary !== null) {
            return $this->logsheetSummary;
        }

        $summary = ['hours' => [], 'gangguan' => []];
        if (! Schema::hasTable('operator_logsheets') || ! $this->hasColumn('operator_logsheets', 'slot_statuses')) {
            return $this->logsheetSummary = $summary;
        }

        $sheets = DB::table('operator_logsheets')
            ->whereIn('unit_id', $unitIds)
            ->whereBetween('log_date', [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->whereNotNull('slot_statuses')
            ->orderBy('log_date')
            ->get(['unit_id', 'engine_id', 'log_date', 'slot_statuses', 'updated_at']);

        // A machine left standby / out keeps its last status: those days count too (user, 2026-12-23).
        foreach ($this->restingDays($unitIds, $start, $end) as $unitId => $days) {
            foreach ($days as $status) {
                $jenis = $status->jamMesinJenis()->value;
                $summary['hours'][$jenis][$unitId] = ['filled' => ($summary['hours'][$jenis][$unitId]['filled'] ?? 0) + 1, 'last' => null];
            }
        }

        if ($sheets->isEmpty()) {
            return $this->logsheetSummary = $summary;
        }

        $engineIds = $sheets->pluck('engine_id')->unique()->values()->all();
        $carriedByEngine = [];

        $priorRows = DB::table('operator_logsheets')
            ->whereIn('engine_id', $engineIds)
            ->where('log_date', '<', $start->toDateString())
            ->whereNotNull('slot_statuses')
            ->orderByDesc('log_date')
            ->get(['engine_id', 'slot_statuses']);

        foreach ($priorRows as $prior) {
            $engineId = (int) $prior->engine_id;
            if (isset($carriedByEngine[$engineId])) {
                continue;
            }

            $statuses = json_decode((string) $prior->slot_statuses, true);
            if (! is_array($statuses) || $statuses === []) {
                continue;
            }

            ksort($statuses);
            $status = MachineStatus::tryFrom((string) end($statuses));
            if ($status !== null) {
                $carriedByEngine[$engineId] = $status;
            }
        }

        foreach ($sheets->groupBy('engine_id') as $engineId => $days) {
            $carried = $carriedByEngine[(int) $engineId] ?? null;

            foreach ($days as $sheet) {
                $statuses = json_decode((string) $sheet->slot_statuses, true);
                if (! is_array($statuses) || $statuses === []) {
                    continue;
                }

                $day = LogsheetMachineHours::day($statuses, $carried);
                $unitId = (int) $sheet->unit_id;
                $stamp = $this->stamp($sheet->updated_at);

                foreach (LogsheetMachineHours::hours($day['minutes']) as $jenis => $hours) {
                    if ($hours > 0) {
                        $summary['hours'][$jenis][$unitId] = [
                            'filled' => ($summary['hours'][$jenis][$unitId]['filled'] ?? 0) + 1,
                            'last' => $this->latestStamp($summary['hours'][$jenis][$unitId]['last'] ?? null, $stamp),
                        ];
                    }
                }

                if ($day['gangguan'] > 0) {
                    $summary['gangguan'][$unitId] = [
                        'filled' => ($summary['gangguan'][$unitId]['filled'] ?? 0) + 1,
                        'last' => $this->latestStamp($summary['gangguan'][$unitId]['last'] ?? null, $stamp),
                    ];
                }

                $carried = $day['last'];
            }
        }

        return $this->logsheetSummary = $summary;
    }

    /**
     * @param  list<int>  $unitIds
     * @return array<int, array{filled: int, last: string|null}>
     */
    private function measureStarStopCategory(array $unitIds, string $category, Carbon $start, Carbon $end, bool $requireDuration): array
    {
        if (! Schema::hasTable('engine_status_logs') || ! Schema::hasTable('unit_status_codes')) {
            return [];
        }

        return DB::table('engine_status_logs')
            ->join('unit_status_codes', 'unit_status_codes.id', '=', 'engine_status_logs.status_code_id')
            ->whereIn('engine_status_logs.unit_id', $unitIds)
            ->where('unit_status_codes.category', $category)
            ->whereBetween('engine_status_logs.report_date', [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->when($requireDuration, fn (Builder $q) => $q->where('engine_status_logs.duration_minutes', '>', 0))
            ->selectRaw('engine_status_logs.unit_id as unit_id, COUNT(*) as filled, MAX(engine_status_logs.updated_at) as last')
            ->groupBy('engine_status_logs.unit_id')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (int) $row->unit_id => ['filled' => (int) $row->filled, 'last' => $this->stamp($row->last)],
            ])
            ->all();
    }

    /**
     * @param  list<int>  $unitIds
     * @return array<int, array{filled: int, last: string|null}>
     */
    private function measureLogsheetPeakLoad(array $unitIds, Carbon $start, Carbon $end): array
    {
        if (! Schema::hasTable('operator_logsheet_readings') || ! Schema::hasTable('operator_logsheets') || ! Schema::hasTable('logsheet_parameters')) {
            return [];
        }

        $rows = DB::table('operator_logsheet_readings')
            ->join('operator_logsheets', 'operator_logsheets.id', '=', 'operator_logsheet_readings.logsheet_id')
            ->join('logsheet_parameters', 'logsheet_parameters.id', '=', 'operator_logsheet_readings.parameter_id')
            ->whereIn('operator_logsheets.unit_id', $unitIds)
            ->whereBetween('operator_logsheets.log_date', [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->whereIn('logsheet_parameters.code', ['LOAD', 'L01_BEBAN'])
            ->whereNotNull('operator_logsheet_readings.value')
            ->where('operator_logsheet_readings.value', '!=', '')
            ->get(['operator_logsheets.unit_id', 'operator_logsheet_readings.value', 'operator_logsheets.updated_at']);

        $out = [];
        foreach ($rows as $row) {
            $normalized = str_replace(',', '.', trim((string) $row->value));
            if (! is_numeric($normalized) || (float) $normalized <= 0) {
                continue;
            }

            $unitId = (int) $row->unit_id;
            $out[$unitId] = [
                'filled' => ($out[$unitId]['filled'] ?? 0) + 1,
                'last' => $this->latestStamp($out[$unitId]['last'] ?? null, $this->stamp($row->updated_at)),
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $unitIds
     * @return array<int, array{filled: int, last: string|null}>
     */
    private function measureK3Inspection(array $unitIds, int $month, int $year, string $formCode): array
    {
        if (! Schema::hasTable('inspections') || ! Schema::hasTable('inspection_results')) {
            return [];
        }

        return DB::table('inspections')
            ->join('inspection_results', 'inspection_results.inspection_id', '=', 'inspections.id')
            ->whereIn('inspections.unit_id', $unitIds)
            ->where('inspections.year', $year)
            ->where('inspections.month', $month)
            ->where('inspections.form_code', $formCode)
            ->selectRaw('inspections.unit_id as unit_id, COUNT(DISTINCT inspections.id) as filled, MAX(inspections.updated_at) as last')
            ->groupBy('inspections.unit_id')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (int) $row->unit_id => ['filled' => (int) $row->filled, 'last' => $this->stamp($row->last)],
            ])
            ->all();
    }

    /**
     * @param  array<int, array{filled: int, last: string|null, complete?: bool}>  $base
     * @param  array<int, array{filled: int, last: string|null, complete?: bool}>  $extra
     * @return array<int, array{filled: int, last: string|null, complete?: bool}>
     */
    private function merge(array $base, array $extra): array
    {
        foreach ($extra as $unitId => $row) {
            $current = $base[$unitId] ?? ['filled' => 0, 'last' => null];
            $merged = [
                'filled' => max((int) $current['filled'], (int) $row['filled']),
                'last' => $this->latestStamp($current['last'], $row['last']),
            ];

            if (! empty($current['complete']) || ! empty($row['complete'])) {
                $merged['complete'] = true;
            }

            $base[$unitId] = $merged;
        }

        return $base;
    }

    private function latestStamp(?string $a, ?string $b): ?string
    {
        if ($a === null) {
            return $b;
        }
        if ($b === null) {
            return $a;
        }

        return strcmp($a, $b) >= 0 ? $a : $b;
    }

    private function hasColumn(string $table, string $column): bool
    {
        return $this->columns["{$table}.{$column}"] ??= Schema::hasColumn($table, $column);
    }

    private function stamp(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse((string) $value)->toIso8601String();
    }
}
