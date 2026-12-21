<?php

namespace App\Services\Monitoring;

use App\Enums\MachineStatus;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\Unit;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read model for Monitoring Logsheet (Koordinator Operasi, TL Operasi,
 * TL Ophar, Project Leader, Super Admin, dan portal Operasi): compiles
 * 3D comparison charts (hourly vs previous logsheet, daily vs previous month,
 * machine vs machine across periods, shift distribution) and machine recap.
 */
class LogsheetMonitoring
{
    /**
     * Parameter codes recognized as primary generator load (kW).
     *
     * @var list<string>
     */
    private const LOAD_CODES = ['LOAD', 'L01_BEBAN', 'BEBAN'];

    /**
     * Lightweight overview summary for Ringkasan Monitoring (`/monitoring`).
     *
     * @param  Collection<int, Unit>  $units
     * @return array{
     *     total_machines: int,
     *     sheets_filled: int,
     *     prev_sheets_filled: int,
     *     sheets_delta_percent: float|null,
     *     slots_filled: int,
     *     prev_slots_filled: int,
     *     avg_load_kw: float|null,
     *     prev_avg_load_kw: float|null,
     *     peak_load_kw: float|null,
     *     prev_peak_load_kw: float|null,
     *     peak_delta_percent: float|null,
     *     prev_period_label: string
     * }
     */
    public function summary(Collection $units, int $month, int $year): array
    {
        $unitIds = $units->pluck('id')->all();
        [$monthStart, $monthEnd, $prevStart, $prevEnd] = $this->periodBounds($month, $year);
        $prevPeriodLabel = Indonesian::monthName($prevStart->month).' '.$prevStart->year;

        $machines = $unitIds === []
            ? collect()
            : Machine::query()
                ->whereIn('unit_id', $unitIds)
                ->where('is_active', true)
                ->get(['id', 'unit_id', 'logsheet_template_id']);

        if ($machines->isEmpty()) {
            return [
                'total_machines' => 0,
                'sheets_filled' => 0,
                'prev_sheets_filled' => 0,
                'sheets_delta_percent' => null,
                'slots_filled' => 0,
                'prev_slots_filled' => 0,
                'avg_load_kw' => null,
                'prev_avg_load_kw' => null,
                'peak_load_kw' => null,
                'prev_peak_load_kw' => null,
                'peak_delta_percent' => null,
                'prev_period_label' => $prevPeriodLabel,
            ];
        }

        $engineIds = $machines->pluck('id')->all();

        $currentLogs = OperatorLogsheet::query()
            ->whereIn('unit_id', $unitIds)
            ->whereIn('engine_id', $engineIds)
            ->whereDate('log_date', '>=', $monthStart->toDateString())
            ->whereDate('log_date', '<=', $monthEnd->toDateString())
            ->get(['id', 'engine_id']);

        $prevLogs = OperatorLogsheet::query()
            ->whereIn('unit_id', $unitIds)
            ->whereIn('engine_id', $engineIds)
            ->whereDate('log_date', '>=', $prevStart->toDateString())
            ->whereDate('log_date', '<=', $prevEnd->toDateString())
            ->get(['id', 'engine_id']);

        $loadParamIds = $this->allLoadParameterIds();

        $currentStats = $this->periodSlotAndLoadStats($currentLogs->pluck('id')->all(), $loadParamIds);
        $prevStats = $this->periodSlotAndLoadStats($prevLogs->pluck('id')->all(), $loadParamIds);

        return [
            'total_machines' => $machines->count(),
            'sheets_filled' => $currentLogs->count(),
            'prev_sheets_filled' => $prevLogs->count(),
            'sheets_delta_percent' => $this->deltaPercent($currentLogs->count(), $prevLogs->count()),
            'slots_filled' => $currentStats['slots_filled'],
            'prev_slots_filled' => $prevStats['slots_filled'],
            'avg_load_kw' => $currentStats['avg_load'],
            'prev_avg_load_kw' => $prevStats['avg_load'],
            'peak_load_kw' => $currentStats['peak_load'],
            'prev_peak_load_kw' => $prevStats['peak_load'],
            'peak_delta_percent' => $this->deltaPercent($currentStats['peak_load'], $prevStats['peak_load']),
            'prev_period_label' => $prevPeriodLabel,
        ];
    }

    /**
     * Full Monitoring Logsheet payload with 3D chart datasets and comparisons.
     *
     * @param  Collection<int, Unit>  $units
     * @return array<string, mixed>
     */
    public function build(
        Collection $units,
        int $month,
        int $year,
        ?int $engineId = null,
        ?string $lembar = null,
        ?int $parameterId = null,
        ?string $logDate = null,
        ?string $compareDate = null,
    ): array {
        $unitIds = $units->pluck('id')->all();
        [$monthStart, $monthEnd, $prevStart, $prevEnd] = $this->periodBounds($month, $year);
        $currentPeriodLabel = Indonesian::monthName($month).' '.$year;
        $prevPeriodLabel = Indonesian::monthName($prevStart->month).' '.$prevStart->year;

        $machines = $unitIds === []
            ? collect()
            : Machine::query()
                ->with('unit:id,name')
                ->whereIn('unit_id', $unitIds)
                ->where('is_active', true)
                ->orderBy('unit_id')
                ->orderBy('name')
                ->get(['id', 'unit_id', 'name', 'logsheet_template_id']);

        $defaultTemplate = LogsheetTemplate::default();
        $templates = LogsheetTemplate::query()->get()->keyBy('id');

        if ($machines->isEmpty()) {
            return $this->emptyPayload(
                $monthStart->daysInMonth,
                $currentPeriodLabel,
                $prevPeriodLabel,
            );
        }

        // Load all monthly logsheets in scope once to pick smart defaults and compute comparisons.
        $currentUnitLogs = OperatorLogsheet::query()
            ->whereIn('unit_id', $unitIds)
            ->whereIn('engine_id', $machines->pluck('id')->all())
            ->whereDate('log_date', '>=', $monthStart->toDateString())
            ->whereDate('log_date', '<=', $monthEnd->toDateString())
            ->orderByDesc('log_date')
            ->get(['id', 'unit_id', 'engine_id', 'log_date', 'shift', 'operator_name', 'status', 'machine_status', 'machine_status_note']);

        $prevUnitLogs = OperatorLogsheet::query()
            ->whereIn('unit_id', $unitIds)
            ->whereIn('engine_id', $machines->pluck('id')->all())
            ->whereDate('log_date', '>=', $prevStart->toDateString())
            ->whereDate('log_date', '<=', $prevEnd->toDateString())
            ->orderByDesc('log_date')
            ->get(['id', 'unit_id', 'engine_id', 'log_date', 'shift', 'operator_name', 'status', 'machine_status', 'machine_status_note']);

        $activeMachine = $this->resolveActiveMachine($machines, $currentUnitLogs, $engineId);
        $template = $this->resolveTemplate($activeMachine, $templates, $defaultTemplate);
        $sheets = $template?->sheetList() ?? [];
        $activeSheet = $template?->sheet($lembar);
        $activeLembar = $activeSheet['key'] ?? null;

        // The sheet's parameters plus those that hold readings on this machine in either period —
        // logsheets filled under an earlier template (e.g. LOAD before L01_BEBAN) stay comparable.
        $withReadings = $this->parameterIdsWithReadings($activeMachine->id, $prevStart, $monthEnd);
        $parameters = $this->numericParametersOf($template, $activeLembar)
            ->concat($this->numericParametersById($withReadings))
            ->unique('id')
            ->values();
        $activeParameter = $this->resolveActiveParameter($parameters, $parameterId, $withReadings);

        $availableDateRows = OperatorLogsheet::query()
            ->where('engine_id', $activeMachine->id)
            ->orderByDesc('log_date')
            ->limit(45)
            ->get(['id', 'log_date', 'shift', 'operator_name', 'status', 'machine_status']);

        $resolvedLogDate = $this->resolveLogDate(
            $logDate,
            $currentUnitLogs->where('engine_id', $activeMachine->id),
            $availableDateRows,
            $monthStart,
        );

        $resolvedCompareDate = $this->resolveCompareDate(
            $compareDate,
            $resolvedLogDate,
            $activeMachine->id,
        );

        $hourlyComparison = $this->buildHourlyComparison(
            $activeMachine,
            $activeSheet['slots'] ?? LogsheetTemplate::DEFAULT_SLOTS,
            $activeParameter,
            $resolvedLogDate,
            $resolvedCompareDate,
        );

        $dailyComparison = $this->buildDailyComparison(
            $activeMachine,
            $activeParameter,
            $currentUnitLogs->where('engine_id', $activeMachine->id),
            $prevUnitLogs->where('engine_id', $activeMachine->id),
            max($monthStart->daysInMonth, $prevStart->daysInMonth),
            $currentPeriodLabel,
            $prevPeriodLabel,
        );

        $shiftDistribution = $this->buildShiftDistribution($currentUnitLogs);
        $machineStatusDistribution = $this->buildMachineStatusDistribution($currentUnitLogs);

        [$machineComparison, $machineRows, $unitSlotTotals] = $this->buildMachineComparison(
            $machines,
            $templates,
            $defaultTemplate,
            $currentUnitLogs,
            $prevUnitLogs,
            $units->count() > 1,
            $currentPeriodLabel,
            $prevPeriodLabel,
        );

        $activeCurrentLogs = $currentUnitLogs->where('engine_id', $activeMachine->id);
        $activePrevLogs = $prevUnitLogs->where('engine_id', $activeMachine->id);
        $activeCurrentStats = $this->parameterPeriodStats($activeCurrentLogs->pluck('id')->all(), $activeParameter?->id);
        $activePrevStats = $this->parameterPeriodStats($activePrevLogs->pluck('id')->all(), $activeParameter?->id);

        return [
            'selection' => [
                'unit_id' => $activeMachine->unit_id,
                'unit_name' => $activeMachine->unit?->name ?? '—',
                'engine_id' => $activeMachine->id,
                'engine_name' => $activeMachine->name,
                'lembar' => $activeLembar,
                'lembar_name' => $activeSheet['name'] ?? null,
                'parameter_id' => $activeParameter?->id,
                'parameter_label' => $activeParameter?->label() ?? 'Parameter',
                'parameter_unit' => $activeParameter?->unit_of_measure ?? '',
                'log_date' => $resolvedLogDate,
                'compare_date' => $resolvedCompareDate,
                'current_period_label' => $currentPeriodLabel,
                'prev_period_label' => $prevPeriodLabel,
                'logsheet_url' => route('operator.logsheet.index', array_filter([
                    'unit_id' => $activeMachine->unit_id,
                    'engine_id' => $activeMachine->id,
                    'log_date' => $resolvedLogDate,
                    'lembar' => $activeLembar,
                ], fn ($v) => $v !== null && $v !== ''), false),
            ],
            'logsheet_options' => [
                'machines' => $machines->map(fn (Machine $m): array => [
                    'id' => $m->id,
                    'unit_id' => $m->unit_id,
                    'unit_name' => $m->unit?->name ?? '—',
                    'name' => $m->name,
                    'label' => $units->count() > 1 ? "{$m->name} ({$m->unit?->name})" : $m->name,
                ])->values()->all(),
                'sheets' => array_map(fn (array $s): array => [
                    'key' => $s['key'],
                    'name' => $s['name'],
                    'interval' => $s['interval'],
                ], $sheets),
                'parameters' => $parameters->map(fn (LogsheetParameter $p): array => [
                    'id' => $p->id,
                    'code' => $p->code,
                    'label' => $p->fullLabel(),
                    'short_label' => $p->label(),
                    'unit_of_measure' => $p->unit_of_measure ?? '',
                ])->values()->all(),
                'available_dates' => $availableDateRows->map(fn (OperatorLogsheet $l): array => [
                    'date' => $l->log_date->toDateString(),
                    'label' => $this->shortDate($l->log_date->toDateString()).' '.$l->log_date->year,
                    'shift' => $l->shift,
                    'status' => $l->status->label(),
                ])->values()->all(),
            ],
            'kpis' => [
                'sheets_filled' => $currentUnitLogs->count(),
                'prev_sheets_filled' => $prevUnitLogs->count(),
                'sheets_delta_percent' => $this->deltaPercent($currentUnitLogs->count(), $prevUnitLogs->count()),
                'slots_filled' => $unitSlotTotals['current'],
                'prev_slots_filled' => $unitSlotTotals['prev'],
                'slots_delta_percent' => $this->deltaPercent($unitSlotTotals['current'], $unitSlotTotals['prev']),
                'avg_param' => $activeCurrentStats['avg'],
                'prev_avg_param' => $activePrevStats['avg'],
                'avg_param_delta_percent' => $this->deltaPercent($activeCurrentStats['avg'], $activePrevStats['avg']),
                'peak_param' => $activeCurrentStats['peak'],
                'prev_peak_param' => $activePrevStats['peak'],
                'peak_param_delta_percent' => $this->deltaPercent($activeCurrentStats['peak'], $activePrevStats['peak']),
            ],
            'hourly_comparison' => $hourlyComparison,
            'daily_comparison' => $dailyComparison,
            'machine_comparison' => $machineComparison,
            'shift_distribution' => $shiftDistribution,
            // Status mesin (OPS / RSH / FO / MO / PO / MB) of the month's logsheets, machine × day.
            'machine_status_distribution' => $machineStatusDistribution,
            'machine_rows' => $machineRows,
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon}
     */
    private function periodBounds(int $month, int $year): array
    {
        $monthStart = Carbon::create($year, $month, 1, 0, 0, 0, PresenceRecorder::TIMEZONE);
        $monthEnd = $monthStart->copy()->endOfMonth();
        $prevStart = $monthStart->copy()->subMonth();
        $prevEnd = $prevStart->copy()->endOfMonth();

        return [$monthStart, $monthEnd, $prevStart, $prevEnd];
    }

    /**
     * @param  Collection<int, Machine>  $machines
     * @param  Collection<int, OperatorLogsheet>  $currentLogs
     */
    private function resolveActiveMachine(Collection $machines, Collection $currentLogs, ?int $engineId): Machine
    {
        if ($engineId !== null) {
            $match = $machines->firstWhere('id', $engineId);
            if ($match !== null) {
                return $match;
            }
        }

        $machineIdsWithLogs = $currentLogs->pluck('engine_id')->unique()->all();
        if ($machineIdsWithLogs !== []) {
            $withLogs = $machines->first(fn (Machine $m): bool => in_array($m->id, $machineIdsWithLogs, true));
            if ($withLogs !== null) {
                return $withLogs;
            }
        }

        return $machines->first();
    }

    /**
     * @param  Collection<int, LogsheetTemplate>  $templates
     */
    private function resolveTemplate(Machine $machine, Collection $templates, ?LogsheetTemplate $defaultTemplate): ?LogsheetTemplate
    {
        if ($machine->logsheet_template_id !== null && $templates->has($machine->logsheet_template_id)) {
            return $templates->get($machine->logsheet_template_id);
        }

        return $defaultTemplate;
    }

    /**
     * @return Collection<int, LogsheetParameter>
     */
    private function numericParametersOf(?LogsheetTemplate $template, ?string $lembar): Collection
    {
        $query = LogsheetParameter::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($template !== null && $lembar !== null) {
            $query->ofSheet($template, $lembar);
        } else {
            $query->ofTemplate($template);
        }

        $params = $query->get()->filter(fn (LogsheetParameter $p): bool => $p->isNumeric())->values();

        if ($params->isEmpty() && $template !== null) {
            $params = LogsheetParameter::query()
                ->where('is_active', true)
                ->ofTemplate($template)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->filter(fn (LogsheetParameter $p): bool => $p->isNumeric())
                ->values();
        }

        return $params;
    }

    /**
     * Parameters with a value on the machine between the two dates.
     *
     * @return list<int>
     */
    private function parameterIdsWithReadings(int $engineId, Carbon $from, Carbon $to): array
    {
        return OperatorLogsheetReading::query()
            ->join('operator_logsheets', 'operator_logsheets.id', '=', 'operator_logsheet_readings.logsheet_id')
            ->where('operator_logsheets.engine_id', $engineId)
            ->whereDate('operator_logsheets.log_date', '>=', $from->toDateString())
            ->whereDate('operator_logsheets.log_date', '<=', $to->toDateString())
            ->whereNotNull('operator_logsheet_readings.value')
            ->distinct()
            ->pluck('operator_logsheet_readings.parameter_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, LogsheetParameter>
     */
    private function numericParametersById(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return LogsheetParameter::query()
            ->whereIn('id', $ids)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (LogsheetParameter $p): bool => $p->isNumeric())
            ->values();
    }

    /**
     * The requested parameter, else the load (beban) that has readings, else any load, else the first with readings.
     *
     * @param  Collection<int, LogsheetParameter>  $parameters
     * @param  list<int>  $withReadings
     */
    private function resolveActiveParameter(Collection $parameters, ?int $parameterId, array $withReadings = []): ?LogsheetParameter
    {
        if ($parameters->isEmpty()) {
            return null;
        }

        if ($parameterId !== null) {
            $found = $parameters->firstWhere('id', $parameterId);
            if ($found !== null) {
                return $found;
            }
        }

        $hasReadings = fn (LogsheetParameter $p): bool => in_array($p->id, $withReadings, true);

        return $parameters->first(fn (LogsheetParameter $p): bool => $this->isLoadParameter($p) && $hasReadings($p))
            ?? $parameters->first(fn (LogsheetParameter $p): bool => $this->isLoadParameter($p))
            ?? $parameters->first($hasReadings)
            ?? $parameters->first();
    }

    private function isLoadParameter(LogsheetParameter $parameter): bool
    {
        $code = strtoupper(trim($parameter->code));
        if (in_array($code, self::LOAD_CODES, true)) {
            return true;
        }

        $name = mb_strtolower($parameter->name);

        return str_contains($name, 'beban') || str_contains($name, 'load');
    }

    /**
     * @return list<int>
     */
    private function allLoadParameterIds(): array
    {
        return LogsheetParameter::query()
            ->where('is_active', true)
            ->get(['id', 'code', 'name', 'input_type'])
            ->filter(fn (LogsheetParameter $p): bool => $p->isNumeric() && $this->isLoadParameter($p))
            ->pluck('id')
            ->all();
    }

    /**
     * @param  Collection<int, OperatorLogsheet>  $machineMonthLogs
     * @param  Collection<int, OperatorLogsheet>  $availableDateRows
     */
    private function resolveLogDate(
        ?string $requestedDate,
        Collection $machineMonthLogs,
        Collection $availableDateRows,
        Carbon $monthStart,
    ): string {
        if ($requestedDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate) === 1) {
            return $requestedDate;
        }

        $latestInMonth = $machineMonthLogs->first();
        if ($latestInMonth !== null) {
            return $latestInMonth->log_date->toDateString();
        }

        $latestAny = $availableDateRows->first();
        if ($latestAny !== null && $latestAny->log_date->year === $monthStart->year && $latestAny->log_date->month === $monthStart->month) {
            return $latestAny->log_date->toDateString();
        }

        $now = Carbon::now(PresenceRecorder::TIMEZONE);
        if ($now->year === $monthStart->year && $now->month === $monthStart->month) {
            return $now->toDateString();
        }

        return $monthStart->toDateString();
    }

    private function resolveCompareDate(?string $requestedCompareDate, string $logDate, int $engineId): string
    {
        if (
            $requestedCompareDate !== null
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedCompareDate) === 1
            && $requestedCompareDate !== $logDate
        ) {
            return $requestedCompareDate;
        }

        $previousLog = OperatorLogsheet::query()
            ->where('engine_id', $engineId)
            ->whereDate('log_date', '<', $logDate)
            ->orderByDesc('log_date')
            ->first(['log_date']);

        if ($previousLog !== null) {
            return $previousLog->log_date->toDateString();
        }

        return Carbon::parse($logDate, PresenceRecorder::TIMEZONE)->subDay()->toDateString();
    }

    /**
     * @param  list<string>  $slots
     * @return array<string, mixed>
     */
    private function buildHourlyComparison(
        Machine $machine,
        array $slots,
        ?LogsheetParameter $parameter,
        string $logDate,
        string $compareDate,
    ): array {
        $slotList = $slots !== [] ? array_values($slots) : LogsheetTemplate::DEFAULT_SLOTS;

        $currentLog = OperatorLogsheet::query()
            ->where('engine_id', $machine->id)
            ->whereDate('log_date', $logDate)
            ->first();

        $compareLog = OperatorLogsheet::query()
            ->where('engine_id', $machine->id)
            ->whereDate('log_date', $compareDate)
            ->first();

        $currentValuesBySlot = [];
        $compareValuesBySlot = [];
        $currentSlotCount = 0;
        $compareSlotCount = 0;

        if ($currentLog !== null) {
            $currentSlotCount = (int) OperatorLogsheetReading::query()
                ->where('logsheet_id', $currentLog->id)
                ->where(fn ($q) => $q->whereNotNull('value')->orWhereNotNull('value_text'))
                ->distinct()
                ->count('time_slot');

            if ($parameter !== null) {
                $currentValuesBySlot = OperatorLogsheetReading::query()
                    ->where('logsheet_id', $currentLog->id)
                    ->where('parameter_id', $parameter->id)
                    ->whereNotNull('value')
                    ->get(['time_slot', 'value'])
                    // MySQL TIME columns come back as "08:00:00"; the sheet slots are "08:00".
                    ->mapWithKeys(fn (OperatorLogsheetReading $r): array => [substr((string) $r->time_slot, 0, 5) => $r->value])
                    ->map(fn ($v): ?float => self::number($v))
                    ->filter(fn (?float $v): bool => $v !== null)
                    ->map(fn (float $v): float => round($v, 2))
                    ->all();
            }
        }

        if ($compareLog !== null) {
            $compareSlotCount = (int) OperatorLogsheetReading::query()
                ->where('logsheet_id', $compareLog->id)
                ->where(fn ($q) => $q->whereNotNull('value')->orWhereNotNull('value_text'))
                ->distinct()
                ->count('time_slot');

            if ($parameter !== null) {
                $compareValuesBySlot = OperatorLogsheetReading::query()
                    ->where('logsheet_id', $compareLog->id)
                    ->where('parameter_id', $parameter->id)
                    ->whereNotNull('value')
                    ->get(['time_slot', 'value'])
                    // MySQL TIME columns come back as "08:00:00"; the sheet slots are "08:00".
                    ->mapWithKeys(fn (OperatorLogsheetReading $r): array => [substr((string) $r->time_slot, 0, 5) => $r->value])
                    ->map(fn ($v): ?float => self::number($v))
                    ->filter(fn (?float $v): bool => $v !== null)
                    ->map(fn (float $v): float => round($v, 2))
                    ->all();
            }
        }

        // An hour with no reading stays null (not 0) so the line chart breaks there instead of dropping to zero.
        $currentSeriesValues = array_map(fn (string $s): ?float => $currentValuesBySlot[$s] ?? null, $slotList);
        $compareSeriesValues = array_map(fn (string $s): ?float => $compareValuesBySlot[$s] ?? null, $slotList);

        $currentNonEmpty = array_values($currentValuesBySlot);
        $compareNonEmpty = array_values($compareValuesBySlot);

        $currentAvg = $currentNonEmpty !== [] ? round(array_sum($currentNonEmpty) / count($currentNonEmpty), 2) : null;
        $compareAvg = $compareNonEmpty !== [] ? round(array_sum($compareNonEmpty) / count($compareNonEmpty), 2) : null;
        $currentPeak = $currentNonEmpty !== [] ? round(max($currentNonEmpty), 2) : null;
        $comparePeak = $compareNonEmpty !== [] ? round(max($compareNonEmpty), 2) : null;

        [$threshold, $thresholdLabel] = $this->parseThreshold(
            $parameter?->alarm_value,
            $parameter?->trip_value,
        );

        return [
            'has_data' => $currentNonEmpty !== [] || $compareNonEmpty !== [],
            'labels' => $slotList,
            'series' => [
                [
                    'name' => 'Logsheet '.$this->shortDate($logDate),
                    'values' => $currentSeriesValues,
                ],
                [
                    'name' => 'Sebelumnya ('.$this->shortDate($compareDate).')',
                    'values' => $compareSeriesValues,
                ],
            ],
            'threshold' => $threshold,
            'threshold_label' => $thresholdLabel,
            'unit_of_measure' => $parameter?->unit_of_measure ?? '',
            'avg_delta_percent' => $this->deltaPercent($currentAvg, $compareAvg),
            'peak_delta_percent' => $this->deltaPercent($currentPeak, $comparePeak),
            'current_meta' => [
                'date' => $logDate,
                'label' => $this->longDate($logDate),
                'shift' => $currentLog?->shift,
                'operator_name' => $currentLog?->operator_name,
                'status' => $currentLog?->status?->label(),
                'machine_status' => $currentLog?->currentMachineStatus()->value,
                'machine_status_label' => $currentLog?->currentMachineStatus()->label(),
                'machine_status_note' => $currentLog?->machine_status_note,
                'filled_slots' => $currentSlotCount,
                'avg' => $currentAvg,
                'peak' => $currentPeak,
            ],
            'compare_meta' => [
                'date' => $compareDate,
                'label' => $this->longDate($compareDate),
                'shift' => $compareLog?->shift,
                'operator_name' => $compareLog?->operator_name,
                'status' => $compareLog?->status?->label(),
                'machine_status' => $compareLog?->currentMachineStatus()->value,
                'machine_status_label' => $compareLog?->currentMachineStatus()->label(),
                'machine_status_note' => $compareLog?->machine_status_note,
                'filled_slots' => $compareSlotCount,
                'avg' => $compareAvg,
                'peak' => $comparePeak,
            ],
        ];
    }

    /**
     * @param  Collection<int, OperatorLogsheet>  $currentLogs
     * @param  Collection<int, OperatorLogsheet>  $prevLogs
     * @return array<string, mixed>
     */
    private function buildDailyComparison(
        Machine $machine,
        ?LogsheetParameter $parameter,
        Collection $currentLogs,
        Collection $prevLogs,
        int $daysInMonth,
        string $currentPeriodLabel,
        string $prevPeriodLabel,
    ): array {
        $labels = array_map('strval', range(1, $daysInMonth));

        $currentByDay = $this->dailyStatsByDay($currentLogs, $parameter?->id, $daysInMonth);
        $prevByDay = $this->dailyStatsByDay($prevLogs, $parameter?->id, $daysInMonth);

        $hasData = collect($currentByDay['slots'])->sum() > 0 || collect($prevByDay['slots'])->sum() > 0;

        return [
            'has_data' => $hasData,
            'labels' => $labels,
            'metrics' => [
                'avg' => [
                    'labels' => $labels,
                    'series' => [
                        ['name' => $currentPeriodLabel, 'values' => $currentByDay['avg']],
                        ['name' => $prevPeriodLabel, 'values' => $prevByDay['avg']],
                    ],
                ],
                'peak' => [
                    'labels' => $labels,
                    'series' => [
                        ['name' => $currentPeriodLabel, 'values' => $currentByDay['peak']],
                        ['name' => $prevPeriodLabel, 'values' => $prevByDay['peak']],
                    ],
                ],
                'slots' => [
                    'labels' => $labels,
                    'series' => [
                        ['name' => $currentPeriodLabel, 'values' => $currentByDay['slots']],
                        ['name' => $prevPeriodLabel, 'values' => $prevByDay['slots']],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  Collection<int, OperatorLogsheet>  $logs
     *                                                   A day without a reading keeps a null average/peak (the line chart breaks there instead of dropping to 0).
     * @return array{avg: list<float|null>, peak: list<float|null>, slots: list<int>}
     */
    private function dailyStatsByDay(Collection $logs, ?int $parameterId, int $daysInMonth): array
    {
        $avg = array_fill(0, $daysInMonth, null);
        $peak = array_fill(0, $daysInMonth, null);
        $slots = array_fill(0, $daysInMonth, 0);

        if ($logs->isEmpty()) {
            return ['avg' => $avg, 'peak' => $peak, 'slots' => $slots];
        }

        $logIds = $logs->pluck('id')->all();
        $logDayMap = $logs->mapWithKeys(fn (OperatorLogsheet $l): array => [$l->id => $l->log_date->day])->all();

        // Distinct time slots filled per logsheet (any parameter).
        $slotCountsByLog = OperatorLogsheetReading::query()
            ->selectRaw('logsheet_id, COUNT(DISTINCT time_slot) as cnt')
            ->whereIn('logsheet_id', $logIds)
            ->where(fn ($q) => $q->whereNotNull('value')->orWhereNotNull('value_text'))
            ->groupBy('logsheet_id')
            ->pluck('cnt', 'logsheet_id')
            ->all();

        foreach ($slotCountsByLog as $logId => $count) {
            $day = $logDayMap[$logId] ?? null;
            if ($day !== null && $day >= 1 && $day <= $daysInMonth) {
                $slots[$day - 1] += (int) $count;
            }
        }

        if ($parameterId !== null) {
            $readings = OperatorLogsheetReading::query()
                ->whereIn('logsheet_id', $logIds)
                ->where('parameter_id', $parameterId)
                ->whereNotNull('value')
                ->get(['logsheet_id', 'value']);

            $valuesByDay = [];
            foreach ($readings as $r) {
                $day = $logDayMap[$r->logsheet_id] ?? null;
                $number = self::number($r->value);
                if ($day !== null && $day >= 1 && $day <= $daysInMonth && $number !== null) {
                    $valuesByDay[$day][] = $number;
                }
            }

            foreach ($valuesByDay as $day => $vals) {
                if ($vals !== []) {
                    $avg[$day - 1] = round(array_sum($vals) / count($vals), 2);
                    $peak[$day - 1] = round(max($vals), 2);
                }
            }
        }

        return ['avg' => $avg, 'peak' => $peak, 'slots' => $slots];
    }

    /**
     * @param  Collection<int, Machine>  $machines
     * @param  Collection<int, LogsheetTemplate>  $templates
     * @param  Collection<int, OperatorLogsheet>  $currentLogs
     * @param  Collection<int, OperatorLogsheet>  $prevLogs
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>, 2: array{current: int, prev: int}}
     */
    private function buildMachineComparison(
        Collection $machines,
        Collection $templates,
        ?LogsheetTemplate $defaultTemplate,
        Collection $currentLogs,
        Collection $prevLogs,
        bool $multiUnit,
        string $currentPeriodLabel,
        string $prevPeriodLabel,
    ): array {
        $loadParamIds = $this->allLoadParameterIds();

        $allCurrentIds = $currentLogs->pluck('id')->all();
        $allPrevIds = $prevLogs->pluck('id')->all();

        $currentSlotsByLog = $this->slotCountsByLogsheet($allCurrentIds);
        $prevSlotsByLog = $this->slotCountsByLogsheet($allPrevIds);

        $currentLoadByLog = $this->loadStatsByLogsheet($allCurrentIds, $loadParamIds);
        $prevLoadByLog = $this->loadStatsByLogsheet($allPrevIds, $loadParamIds);

        $labels = [];
        $avgCurr = [];
        $avgPrev = [];
        $peakCurr = [];
        $peakPrev = [];
        $daysCurr = [];
        $daysPrev = [];
        $rows = [];

        $totalCurrentSlots = 0;
        $totalPrevSlots = 0;

        foreach ($machines as $machine) {
            $mCurrLogs = $currentLogs->where('engine_id', $machine->id);
            $mPrevLogs = $prevLogs->where('engine_id', $machine->id);

            $mCurrLogIds = $mCurrLogs->pluck('id')->all();
            $mPrevLogIds = $mPrevLogs->pluck('id')->all();

            $mCurrSlots = array_sum(array_map(fn (int $id): int => $currentSlotsByLog[$id] ?? 0, $mCurrLogIds));
            $mPrevSlots = array_sum(array_map(fn (int $id): int => $prevSlotsByLog[$id] ?? 0, $mPrevLogIds));
            $totalCurrentSlots += $mCurrSlots;
            $totalPrevSlots += $mPrevSlots;

            [$mCurrAvg, $mCurrPeak] = $this->aggregateLogsheetLoadStats($mCurrLogIds, $currentLoadByLog);
            [$mPrevAvg, $mPrevPeak] = $this->aggregateLogsheetLoadStats($mPrevLogIds, $prevLoadByLog);

            $mCurrDays = $mCurrLogs->map(fn (OperatorLogsheet $l): string => $l->log_date->toDateString())->unique()->count();
            $mPrevDays = $mPrevLogs->map(fn (OperatorLogsheet $l): string => $l->log_date->toDateString())->unique()->count();

            $label = $multiUnit ? "{$machine->name} ({$machine->unit?->name})" : $machine->name;
            $labels[] = $label;
            // No load reading in the period stays null, so the chart writes "—" instead of a misleading 0.
            $avgCurr[] = $mCurrAvg;
            $avgPrev[] = $mPrevAvg;
            $peakCurr[] = $mCurrPeak;
            $peakPrev[] = $mPrevPeak;
            $daysCurr[] = $mCurrDays;
            $daysPrev[] = $mPrevDays;

            $latestLog = $mCurrLogs->first();
            $tpl = $this->resolveTemplate($machine, $templates, $defaultTemplate);

            $rows[] = [
                'engine_id' => $machine->id,
                'unit_id' => $machine->unit_id,
                'unit_name' => $machine->unit?->name ?? '—',
                'machine_name' => $machine->name,
                'template_name' => $tpl?->name ?? 'Default',
                'days_filled' => $mCurrDays,
                'prev_days_filled' => $mPrevDays,
                'days_delta' => $mCurrDays - $mPrevDays,
                'slots_filled' => $mCurrSlots,
                'prev_slots_filled' => $mPrevSlots,
                'avg_load' => $mCurrAvg,
                'prev_avg_load' => $mPrevAvg,
                'avg_load_delta_percent' => $this->deltaPercent($mCurrAvg, $mPrevAvg),
                'peak_load' => $mCurrPeak,
                'prev_peak_load' => $mPrevPeak,
                'peak_load_delta_percent' => $this->deltaPercent($mCurrPeak, $mPrevPeak),
                'last_log_date' => $latestLog?->log_date?->toDateString(),
                'last_log_label' => $latestLog ? $this->shortDate($latestLog->log_date->toDateString()).' '.$latestLog->log_date->year : null,
                'last_shift' => $latestLog?->shift,
                'last_status' => $latestLog?->status?->label(),
                'machine_status' => $latestLog?->currentMachineStatus()->value,
                'machine_status_label' => $latestLog?->currentMachineStatus()->label(),
                'machine_status_note' => $latestLog?->machine_status_note,
                'status_days' => $this->statusDays($mCurrLogs),
                'url' => route('operator.logsheet.index', array_filter([
                    'unit_id' => $machine->unit_id,
                    'engine_id' => $machine->id,
                    'log_date' => $latestLog?->log_date?->toDateString(),
                ], fn ($v) => $v !== null), false),
            ];
        }

        $hasData = array_sum($daysCurr) > 0 || array_sum($daysPrev) > 0;

        return [
            [
                'has_data' => $hasData,
                'labels' => $labels,
                'metrics' => [
                    'avg_load' => [
                        'labels' => $labels,
                        'series' => [
                            ['name' => $currentPeriodLabel, 'values' => $avgCurr],
                            ['name' => $prevPeriodLabel, 'values' => $avgPrev],
                        ],
                    ],
                    'peak_load' => [
                        'labels' => $labels,
                        'series' => [
                            ['name' => $currentPeriodLabel, 'values' => $peakCurr],
                            ['name' => $prevPeriodLabel, 'values' => $peakPrev],
                        ],
                    ],
                    'days_filled' => [
                        'labels' => $labels,
                        'series' => [
                            ['name' => $currentPeriodLabel, 'values' => $daysCurr],
                            ['name' => $prevPeriodLabel, 'values' => $daysPrev],
                        ],
                    ],
                ],
            ],
            $rows,
            ['current' => $totalCurrentSlots, 'prev' => $totalPrevSlots],
        ];
    }

    /**
     * @param  Collection<int, OperatorLogsheet>  $logs
     * @return list<array{label: string, value: int}>
     */
    private function buildShiftDistribution(Collection $logs): array
    {
        if ($logs->isEmpty()) {
            return [];
        }

        $counts = [];
        foreach ($logs as $log) {
            $raw = trim((string) $log->shift);
            $label = match (true) {
                $raw === '' => 'Tanpa Shift',
                strlen($raw) === 1 => 'Shift '.strtoupper($raw),
                default => $raw,
            };
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }

        ksort($counts);

        $result = [];
        foreach ($counts as $label => $value) {
            $result[] = ['label' => $label, 'value' => $value];
        }

        return $result;
    }

    /**
     * Logsheets per status mesin (machine × day), in the enum order; empty statuses left out.
     *
     * @param  Collection<int, OperatorLogsheet>  $logs
     * @return list<array{label: string, value: int}>
     */
    private function buildMachineStatusDistribution(Collection $logs): array
    {
        $days = $this->statusDays($logs);

        return array_values(array_map(
            fn (string $code): array => ['label' => $code.' — '.MachineStatus::from($code)->label(), 'value' => $days[$code]],
            array_keys($days),
        ));
    }

    /**
     * Days per status mesin (a logsheet not marked = OPS), e.g. ['OPS' => 12, 'FO' => 2].
     *
     * @param  Collection<int, OperatorLogsheet>  $logs
     * @return array<string, int>
     */
    private function statusDays(Collection $logs): array
    {
        $counts = [];
        foreach (MachineStatus::cases() as $status) {
            $count = $logs->filter(fn (OperatorLogsheet $l): bool => $l->currentMachineStatus() === $status)->count();
            if ($count > 0) {
                $counts[$status->value] = $count;
            }
        }

        return $counts;
    }

    /**
     * @param  list<int>  $logIds
     * @return array<int, int>
     */
    private function slotCountsByLogsheet(array $logIds): array
    {
        if ($logIds === []) {
            return [];
        }

        return OperatorLogsheetReading::query()
            ->selectRaw('logsheet_id, COUNT(DISTINCT time_slot) as cnt')
            ->whereIn('logsheet_id', $logIds)
            ->where(fn ($q) => $q->whereNotNull('value')->orWhereNotNull('value_text'))
            ->groupBy('logsheet_id')
            ->pluck('cnt', 'logsheet_id')
            ->map(fn ($v): int => (int) $v)
            ->all();
    }

    /**
     * @param  list<int>  $logIds
     * @param  list<int>  $loadParamIds
     * @return array<int, array{sum: float, count: int, max: float}>
     */
    private function loadStatsByLogsheet(array $logIds, array $loadParamIds): array
    {
        if ($logIds === [] || $loadParamIds === []) {
            return [];
        }

        $readings = OperatorLogsheetReading::query()
            ->whereIn('logsheet_id', $logIds)
            ->whereIn('parameter_id', $loadParamIds)
            ->whereNotNull('value')
            ->get(['logsheet_id', 'value']);

        $stats = [];
        foreach ($readings as $r) {
            $val = self::number($r->value);
            if ($val === null) {
                continue;
            }
            $id = (int) $r->logsheet_id;
            if (! isset($stats[$id])) {
                $stats[$id] = ['sum' => 0.0, 'count' => 0, 'max' => $val];
            }
            $stats[$id]['sum'] += $val;
            $stats[$id]['count']++;
            if ($val > $stats[$id]['max']) {
                $stats[$id]['max'] = $val;
            }
        }

        return $stats;
    }

    /**
     * @param  list<int>  $logIds
     * @param  array<int, array{sum: float, count: int, max: float}>  $loadByLog
     * @return array{0: float|null, 1: float|null}
     */
    private function aggregateLogsheetLoadStats(array $logIds, array $loadByLog): array
    {
        $sum = 0.0;
        $count = 0;
        $peak = null;

        foreach ($logIds as $id) {
            if (! isset($loadByLog[$id])) {
                continue;
            }
            $sum += $loadByLog[$id]['sum'];
            $count += $loadByLog[$id]['count'];
            $max = $loadByLog[$id]['max'];
            if ($peak === null || $max > $peak) {
                $peak = $max;
            }
        }

        return [
            $count > 0 ? round($sum / $count, 2) : null,
            $peak !== null ? round($peak, 2) : null,
        ];
    }

    /**
     * @param  list<int>  $logIds
     * @param  list<int>  $loadParamIds
     * @return array{slots_filled: int, avg_load: float|null, peak_load: float|null}
     */
    private function periodSlotAndLoadStats(array $logIds, array $loadParamIds): array
    {
        if ($logIds === []) {
            return ['slots_filled' => 0, 'avg_load' => null, 'peak_load' => null];
        }

        $slotsByLog = $this->slotCountsByLogsheet($logIds);
        $loadByLog = $this->loadStatsByLogsheet($logIds, $loadParamIds);
        [$avgLoad, $peakLoad] = $this->aggregateLogsheetLoadStats($logIds, $loadByLog);

        return [
            'slots_filled' => array_sum($slotsByLog),
            'avg_load' => $avgLoad,
            'peak_load' => $peakLoad,
        ];
    }

    /**
     * @param  list<int>  $logIds
     * @return array{avg: float|null, peak: float|null}
     */
    private function parameterPeriodStats(array $logIds, ?int $parameterId): array
    {
        if ($logIds === [] || $parameterId === null) {
            return ['avg' => null, 'peak' => null];
        }

        $values = OperatorLogsheetReading::query()
            ->whereIn('logsheet_id', $logIds)
            ->where('parameter_id', $parameterId)
            ->whereNotNull('value')
            ->pluck('value')
            ->map(fn ($v): ?float => self::number($v))
            ->filter(fn (?float $v): bool => $v !== null)
            ->values()
            ->all();

        if ($values === []) {
            return ['avg' => null, 'peak' => null];
        }

        return [
            'avg' => round(array_sum($values) / count($values), 2),
            'peak' => round(max($values), 2),
        ];
    }

    /**
     * Parse an upper numeric limit (alarm/trip) when unambiguous.
     *
     * @return array{0: float|null, 1: string|null}
     */
    private function parseThreshold(?string $alarmValue, ?string $tripValue): array
    {
        foreach ([['Alarm', $alarmValue], ['Trip', $tripValue]] as [$label, $raw]) {
            if ($raw === null) {
                continue;
            }
            $trimmed = trim($raw);
            if ($trimmed === '' || preg_match('/^(?:<|<=|≤|min)/i', $trimmed) === 1) {
                continue;
            }
            if (preg_match('/^(?:max\.?\s*|maks\.?\s*|>=?\s*)?(\d+(?:[.,]\d+)?)/i', $trimmed, $m) === 1) {
                $num = (float) str_replace(',', '.', $m[1]);
                if ($num > 0) {
                    return [$num, $label];
                }
            }
        }

        return [null, null];
    }

    /** A logsheet value as a number ("1,5" and "1.5" alike); null when it is not numeric. */
    private static function number(mixed $raw): ?float
    {
        $text = str_replace(',', '.', trim((string) $raw));

        return is_numeric($text) ? (float) $text : null;
    }

    private function deltaPercent(float|int|null $current, float|int|null $previous): ?float
    {
        if ($current === null || $previous === null || (float) $previous === 0.0) {
            return null;
        }

        return round((((float) $current - (float) $previous) / abs((float) $previous)) * 100, 1);
    }

    private function shortDate(string $dateString): string
    {
        $date = Carbon::parse($dateString, PresenceRecorder::TIMEZONE);
        $shortMonth = mb_substr(Indonesian::monthName($date->month), 0, 3);

        return $date->day.' '.$shortMonth;
    }

    private function longDate(string $dateString): string
    {
        return Indonesian::longDate(Carbon::parse($dateString, PresenceRecorder::TIMEZONE));
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPayload(int $daysInMonth, string $currentPeriodLabel, string $prevPeriodLabel): array
    {
        $today = Carbon::now(PresenceRecorder::TIMEZONE)->toDateString();
        $yesterday = Carbon::parse($today, PresenceRecorder::TIMEZONE)->subDay()->toDateString();
        $dayLabels = array_map('strval', range(1, $daysInMonth));

        return [
            'selection' => [
                'unit_id' => null,
                'unit_name' => '—',
                'engine_id' => null,
                'engine_name' => '—',
                'lembar' => null,
                'lembar_name' => null,
                'parameter_id' => null,
                'parameter_label' => 'Parameter',
                'parameter_unit' => '',
                'log_date' => $today,
                'compare_date' => $yesterday,
                'current_period_label' => $currentPeriodLabel,
                'prev_period_label' => $prevPeriodLabel,
                'logsheet_url' => route('operator.logsheet.index', [], false),
            ],
            'logsheet_options' => [
                'machines' => [],
                'sheets' => [],
                'parameters' => [],
                'available_dates' => [],
            ],
            'kpis' => [
                'sheets_filled' => 0,
                'prev_sheets_filled' => 0,
                'sheets_delta_percent' => null,
                'slots_filled' => 0,
                'prev_slots_filled' => 0,
                'slots_delta_percent' => null,
                'avg_param' => null,
                'prev_avg_param' => null,
                'avg_param_delta_percent' => null,
                'peak_param' => null,
                'prev_peak_param' => null,
                'peak_param_delta_percent' => null,
            ],
            'hourly_comparison' => [
                'has_data' => false,
                'labels' => LogsheetTemplate::DEFAULT_SLOTS,
                'series' => [],
                'threshold' => null,
                'threshold_label' => null,
                'unit_of_measure' => '',
                'avg_delta_percent' => null,
                'peak_delta_percent' => null,
                'current_meta' => ['date' => $today, 'label' => $this->longDate($today), 'shift' => null, 'operator_name' => null, 'status' => null, 'filled_slots' => 0, 'avg' => null, 'peak' => null, 'machine_status' => null, 'machine_status_label' => null, 'machine_status_note' => null],
                'compare_meta' => ['date' => $yesterday, 'label' => $this->longDate($yesterday), 'shift' => null, 'operator_name' => null, 'status' => null, 'filled_slots' => 0, 'avg' => null, 'peak' => null, 'machine_status' => null, 'machine_status_label' => null, 'machine_status_note' => null],
            ],
            'daily_comparison' => [
                'has_data' => false,
                'labels' => $dayLabels,
                'metrics' => [
                    'avg' => ['labels' => $dayLabels, 'series' => []],
                    'peak' => ['labels' => $dayLabels, 'series' => []],
                    'slots' => ['labels' => $dayLabels, 'series' => []],
                ],
            ],
            'machine_comparison' => [
                'has_data' => false,
                'labels' => [],
                'metrics' => [
                    'avg_load' => ['labels' => [], 'series' => []],
                    'peak_load' => ['labels' => [], 'series' => []],
                    'days_filled' => ['labels' => [], 'series' => []],
                ],
            ],
            'shift_distribution' => [],
            'machine_status_distribution' => [],
            'machine_rows' => [],
        ];
    }
}
