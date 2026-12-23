<?php

namespace App\Services\Operator;

use App\Enums\MachineStatus;
use App\Enums\PermissionName;
use App\Http\Controllers\Operator\LogsheetController;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorMutasi;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Dashboard\SuperAdminOversight;
use App\Services\Notifications\AttendanceReminders;
use App\Services\Notifications\ScheduleCatalog;
use App\Services\Notifications\ScheduleTaskTracker;
use App\Services\Operasi\LogsheetMachineHours;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kepatuhan input per pegawai for the Resume Statistik (user, 2026-12-16):
 * what each one was scheduled to input and did or did not.
 *
 * - Jadwal: every task the jadwal pages assign to the employee on each day
 *   of the month up to today ({@see ScheduleTaskTracker}) — diinput, tidak
 *   diinput (the day has passed) or berjalan (today, not input yet).
 * - Logsheet (operators holding operator.logsheet.write): every reading hour
 *   of the unit's machines inside each shift they worked by the Jadwal Shift,
 *   once the hour is locked; an hour of a running machine (OPS, or a lembar
 *   kept in that status) without a reading counts as not input. A shift in
 *   which a machine got no status mesin at any hour counts as status mesin
 *   tidak tercatat.
 * - Lembar Mutasi (accounts holding operator.mutasi.write, user 2026-12-21):
 *   each ended shift they worked whose lembar was not made / handed over
 *   (as the handing-over regu), or handed over to their shift and not
 *   received (as the receiving regu).
 * - Jadwal bulanan (coordinators, current month only): the monthly jadwal
 *   of their divisi not made yet ({@see SuperAdminOversight::missingMonthlySchedules}).
 */
class ResumeCompliance
{
    public function __construct(
        private readonly ScheduleCatalog $catalog,
        private readonly ScheduleTaskTracker $tracker,
        private readonly AttendanceReminders $attendance,
        private readonly SuperAdminOversight $oversight,
    ) {}

    /**
     * The kepatuhan of each given employee of the unit in the month.
     *
     * @param  list<int>  $employeeIds
     * @return array<int, array{
     *     jadwal: array{total: int, diinput: int, tidak: int, berjalan: int, terjadwal: int, per_jenis: list<array{module: string, label: string, total: int, diinput: int, tidak: int, berjalan: int}>, diinput_list: list<array{date: string, module: string, label: string, title: string}>, tidak_list: list<array{date: string, module: string, label: string, title: string}>},
     *     logsheet: array{shifts: int, jam_wajib: int, jam_diisi: int, jam_kosong: int, status_wajib: int, status_kosong: int, tidak_list: list<array{date: string, shift: string, machine: string, sheet: string, slots: list<string>}>, status_list: list<array{date: string, shift: string, machine: string}>}|null,
     * }>
     */
    public function forEmployees(Unit $unit, array $employeeIds, int $month, int $year, ?CarbonInterface $now = null): array
    {
        $now = Carbon::instance($now ?? Carbon::now())->timezone(PresenceRecorder::TIMEZONE);
        $employees = Employee::query()->whereIn('id', $employeeIds)->with('user')->get()->keyBy('id');
        if ($employees->isEmpty()) {
            return [];
        }

        $jadwal = $this->jadwal($unit, $employees, $month, $year, $now);
        $logsheet = $this->logsheet($unit, $employees, $month, $year, $now);
        $mutasi = $this->mutasi($unit, $employees, $month, $year, $now);
        $penjadwalan = $this->penjadwalan($unit, $employees, $month, $year, $now);

        return $employees->mapWithKeys(fn (Employee $employee): array => [$employee->id => [
            'jadwal' => $jadwal[$employee->id] ?? $this->emptyJadwal(),
            'logsheet' => $logsheet[$employee->id] ?? null,
            'mutasi' => $mutasi[$employee->id] ?? null,
            'penjadwalan' => $penjadwalan[$employee->id] ?? [],
        ]])->all();
    }

    /**
     * Lembar Mutasi owed by each operator: per ended shift they worked (the
     * mutasi shift their start hour falls in; a night shift starting after
     * midnight belongs to the previous date's "malam").
     *
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array{wajib: int, kosong: int, list: list<array{date: string, shift: string, status: string, status_label: string, role: string}>}>
     */
    private function mutasi(Unit $unit, Collection $employees, int $month, int $year, Carbon $now): array
    {
        $operators = $employees->filter(fn (Employee $e): bool => $e->user instanceof User
            && ! $e->user->isSuperAdmin()
            && $e->user->hasPermissionTo(PermissionName::OperatorMutasiWrite));
        if ($operators->isEmpty()) {
            return [];
        }

        [$from, $to] = $this->period($month, $year);
        $codes = AttendanceCode::query()->get()->keyBy('id');
        $schedules = WorkSchedule::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->pluck('id');
        $entries = WorkScheduleEntry::query()->whereIn('work_schedule_id', $schedules)->whereIn('employee_id', $operators->keys())
            ->orderBy('work_date')->get()
            ->filter(fn (WorkScheduleEntry $entry): bool => ($code = $codes->get($entry->attendance_code_id)) !== null && $code->hitung_hadir && $code->jam_mulai !== null)
            ->groupBy('employee_id');

        $mutasis = OperatorMutasi::query()->where('unit_id', $unit->id)
            ->whereDate('tanggal', '>=', $from->copy()->subDay()->toDateString())
            ->whereDate('tanggal', '<=', $to->toDateString())
            ->get(['id', 'tanggal', 'shift', 'diserahkan_at', 'diterima_at'])
            ->keyBy(fn (OperatorMutasi $m): string => $m->tanggal->toDateString().'|'.$m->shift);

        $previous = ['pagi' => ['malam', -1], 'sore' => ['pagi', 0], 'malam' => ['sore', 0]];
        $result = [];

        foreach ($operators as $employee) {
            $row = ['wajib' => 0, 'kosong' => 0, 'list' => []];

            foreach ($entries->get($employee->id, collect()) as $entry) {
                [$start] = $this->attendance->shiftWindow($entry->work_date->toDateString(), $codes->get($entry->attendance_code_id));
                $shift = MutasiShiftWindow::shiftForHour($start->hour);
                $date = $shift === 'malam' && $start->hour < 8 ? $start->copy()->subDay()->toDateString() : $start->toDateString();
                $bounds = MutasiShiftWindow::bounds($date, $shift);
                if ($bounds === null || $bounds[1]->greaterThan($now)) {
                    continue;
                }

                $row['wajib']++;
                $own = $mutasis->get($date.'|'.$shift);
                $owed = match (true) {
                    $own === null => ['belum_dibuat', 'Belum dibuat & diserahkan', 'regu penyerah'],
                    $own->diserahkan_at === null => ['belum_diserahkan', 'Draft, belum diserahkan', 'regu penyerah'],
                    default => null,
                };

                // The shift before theirs handed over, waiting for them to receive it.
                [$prevShift, $dayOffset] = $previous[$shift];
                $prev = $mutasis->get(Carbon::parse($date)->addDays($dayOffset)->toDateString().'|'.$prevShift);
                $toReceive = $prev !== null && $prev->diserahkan_at !== null && $prev->diterima_at === null;

                if ($owed !== null) {
                    $row['list'][] = ['date' => $date, 'shift' => $shift, 'status' => $owed[0], 'status_label' => $owed[1], 'role' => $owed[2]];
                }
                if ($toReceive) {
                    $row['list'][] = ['date' => Carbon::parse($date)->addDays($dayOffset)->toDateString(), 'shift' => $prevShift, 'status' => 'belum_diterima', 'status_label' => 'Belum diterima', 'role' => 'regu penerima'];
                }
                if ($owed !== null || $toReceive) {
                    $row['kosong']++;
                }
            }

            $result[$employee->id] = $row;
        }

        return $result;
    }

    /**
     * Monthly jadwal not made yet, for the employees who are their divisi's
     * coordinator on the unit — only for the running month (the check reads
     * the current period).
     *
     * @param  Collection<int, Employee>  $employees
     * @return array<int, list<array{module: string, label: string}>>
     */
    private function penjadwalan(Unit $unit, Collection $employees, int $month, int $year, Carbon $now): array
    {
        if ($month !== $now->month || $year !== $now->year) {
            return [];
        }

        $items = $this->oversight->missingMonthlySchedules(collect([$unit]), $now, array_keys(ScheduleCatalog::MODULES))['items'] ?? [];
        $byName = $employees->keyBy(fn (Employee $e): string => mb_strtolower(trim((string) $e->name)));
        $result = [];

        foreach ($items as $item) {
            $employee = $item['coordinator_name'] !== null ? $byName->get(mb_strtolower(trim((string) $item['coordinator_name']))) : null;
            if ($employee === null) {
                continue;
            }

            foreach ($item['missing_schedules'] as $schedule) {
                $result[$employee->id][] = ['module' => (string) $item['module_label'], 'label' => (string) $schedule['label']];
            }
        }

        return $result;
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array<string, mixed>>
     */
    private function jadwal(Unit $unit, Collection $employees, int $month, int $year, Carbon $now): array
    {
        $employeeByUser = $employees->filter(fn (Employee $e): bool => $e->user_id !== null)->keyBy('user_id');
        if ($employeeByUser->isEmpty()) {
            return [];
        }

        [$from, $to] = $this->period($month, $year);
        $today = $now->toDateString();
        $last = $to->toDateString() < $today ? $to : Carbon::parse($today, PresenceRecorder::TIMEZONE);
        $result = [];

        foreach ($this->catalog->tables() as $table) {
            if (! $this->tableHasRowsInWindow($table, $unit->id, $from, $last)) {
                continue;
            }

            for ($date = $from->copy(); $date->lte($last); $date = $date->addDay()) {
                foreach ($this->tracker->dutiesForTableOnDate($table, $date, $unit->id) as [$user, $task]) {
                    /** @var User $user */
                    $employee = $employeeByUser->get($user->id);
                    if ($employee === null) {
                        continue;
                    }

                    $row = &$result[$employee->id];
                    $row ??= $this->emptyJadwal();

                    if (! $task['requires_input']) {
                        $row['terjadwal']++;
                        unset($row);

                        continue;
                    }

                    $state = $task['completed'] ? 'diinput' : ($task['date'] >= $today ? 'berjalan' : 'tidak');
                    $row['total']++;
                    $row[$state]++;

                    $jenis = $table['key'];
                    $row['per_jenis'][$jenis] ??= ['module' => ScheduleCatalog::MODULES[$table['module']][0], 'label' => $table['label'], 'total' => 0, 'diinput' => 0, 'tidak' => 0, 'berjalan' => 0];
                    $row['per_jenis'][$jenis]['total']++;
                    $row['per_jenis'][$jenis][$state]++;

                    if ($state === 'diinput' || $state === 'tidak') {
                        // The row title alone ("08:00 sd 15:00 (A)") does not say which jadwal.
                        $title = str_contains(mb_strtolower($task['title']), mb_strtolower($table['label'])) ? $task['title'] : $table['label'].' — '.$task['title'];
                        $entry = ['date' => $task['date'], 'module' => ScheduleCatalog::MODULES[$table['module']][0], 'label' => $table['label'], 'title' => $title];
                        $row[$state === 'diinput' ? 'diinput_list' : 'tidak_list'][] = $entry;
                    }
                    unset($row);
                }
            }
        }

        foreach ($result as &$row) {
            $row['per_jenis'] = collect($row['per_jenis'])->sortBy([['module', 'asc'], ['label', 'asc']])->values()->all();
            $row['diinput_list'] = collect($row['diinput_list'])->sortBy([['date', 'asc'], ['label', 'asc']])->values()->all();
            $row['tidak_list'] = collect($row['tidak_list'])->sortBy([['date', 'asc'], ['label', 'asc']])->values()->all();
        }
        unset($row);

        return $result;
    }

    /**
     * Quick check whether a jadwal table has any row in the unit & period before
     * scanning every calendar day of the month.
     *
     * @param  array<string, mixed>  $table
     */
    private function tableHasRowsInWindow(array $table, int $unitId, Carbon $from, Carbon $last): bool
    {
        $periods = [];
        foreach ([$from, $last] as $bound) {
            $p = ScheduleTaskTracker::periodFor($table, $bound);
            $periods[$p['year'].'-'.$p['month']] = $p;
        }

        $query = $table['model']::query()->where('unit_id', $unitId);
        if (isset($table['where'])) {
            ($table['where'])($query);
        }

        if (($table['period'] ?? 'month') === 'month') {
            $query->where(function ($sub) use ($periods): void {
                foreach ($periods as $p) {
                    $sub->orWhere(fn ($inner) => $inner->where('year', $p['year'])->where('month', $p['month']));
                }
            });
        } else {
            $years = array_values(array_unique(array_column($periods, 'year')));
            $query->whereIn('year', $years);
        }

        return $query->exists();
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array<string, mixed>>
     */
    private function logsheet(Unit $unit, Collection $employees, int $month, int $year, Carbon $now): array
    {
        $operators = $employees->filter(fn (Employee $e): bool => $e->user instanceof User
            && ! $e->user->isSuperAdmin()
            && $e->user->hasPermissionTo(PermissionName::OperatorLogsheetWrite));
        if ($operators->isEmpty()) {
            return [];
        }

        [$from, $to] = $this->period($month, $year);
        $codes = AttendanceCode::query()->get()->keyBy('id');
        $schedules = WorkSchedule::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->pluck('id');
        $shifts = WorkScheduleEntry::query()->whereIn('work_schedule_id', $schedules)->whereIn('employee_id', $operators->keys())
            ->orderBy('work_date')->get()
            ->filter(function (WorkScheduleEntry $entry) use ($codes): bool {
                $code = $codes->get($entry->attendance_code_id);

                return $code !== null && $code->hitung_hadir && $code->jam_mulai !== null;
            })
            ->groupBy('employee_id');

        $machines = Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'logsheet_template_id']);
        $templates = LogsheetTemplate::query()->get()->keyBy('id');
        $default = $templates->first(fn (LogsheetTemplate $t): bool => $t->is_default);
        $sheetsOf = $machines->mapWithKeys(function (Machine $machine) use ($templates, $default): array {
            $template = $templates->get($machine->logsheet_template_id) ?? $default;
            $sheets = $template?->sheetList()
                ?? [['key' => LogsheetTemplate::SINGLE_SHEET, 'name' => 'Logsheet', 'interval' => null, 'slots' => LogsheetTemplate::DEFAULT_SLOTS, 'summary' => false, 'fill_statuses' => []]];

            return [$machine->id => array_values(array_filter($sheets, fn (array $sheet): bool => ! $sheet['summary']))];
        });

        // The logsheets of the month (and the day after, for the night shift of the last day).
        $logsheets = $machines->isEmpty() ? collect() : OperatorLogsheet::query()->whereIn('engine_id', $machines->pluck('id'))
            ->whereDate('log_date', '>=', $from->toDateString())->whereDate('log_date', '<=', $to->copy()->addDay()->toDateString())
            ->get(['id', 'engine_id', 'log_date', 'machine_status', 'slot_statuses'])
            ->keyBy(fn (OperatorLogsheet $l): string => $l->engine_id.'|'.$l->log_date->toDateString());
        $filled = $this->filledSlots($logsheets->pluck('id')->all(), $templates, $default, $logsheets, $machines);
        $carried = $this->carriedStatuses($machines->pluck('id')->all(), $from);
        $before = app(LogsheetMachineHours::class)->carriedDays($machines->modelKeys(), $from->toDateString(), $to->copy()->addDay()->toDateString())['before'];

        $result = [];
        foreach ($operators as $employee) {
            $row = ['shifts' => 0, 'jam_wajib' => 0, 'jam_diisi' => 0, 'jam_kosong' => 0, 'status_wajib' => 0, 'status_kosong' => 0, 'tidak_list' => [], 'status_list' => []];

            foreach ($shifts->get($employee->id, collect()) as $entry) {
                $code = $codes->get($entry->attendance_code_id);
                [$start, $end] = $this->attendance->shiftWindow($entry->work_date->toDateString(), $code);
                if ($start->copy()->addMinutes(LogsheetController::LOCK_AFTER_MINUTES)->greaterThan($now)) {
                    continue;
                }
                $row['shifts']++;
                $shiftLabel = (string) $code->code;
                $dates = array_values(array_unique([$start->toDateString(), $end->copy()->subMinute()->toDateString()]));

                foreach ($machines as $machine) {
                    $row['status_wajib']++;
                    // The last status entered stays in effect (user, 2026-12-23): only a machine
                    // without any status by the end of the shift misses one.
                    $statusRecorded = ($before[$machine->id][$dates[0]] ?? null) !== null;
                    $missing = [];

                    foreach ($dates as $date) {
                        $logsheet = $logsheets->get($machine->id.'|'.$date);
                        $slotStatuses = (array) ($logsheet?->slot_statuses ?? []);
                        $dayStatus = $logsheet?->currentMachineStatus() ?? $this->statusBefore($logsheets, $machine->id, $date, $carried);

                        if ($slotStatuses === [] && $logsheet?->machine_status !== null) {
                            $statusRecorded = true;
                        }
                        foreach ($slotStatuses as $time => $status) {
                            $at = $this->slotAt($date, (string) $time);
                            if ($at !== null && $at->lessThan($end)) {
                                $statusRecorded = true;
                            }
                        }

                        foreach ($sheetsOf->get($machine->id, []) as $sheet) {
                            foreach ($sheet['slots'] as $slot) {
                                $at = $this->slotAt($date, $slot);
                                if ($at === null || $at->lessThan($start) || $at->greaterThanOrEqualTo($end)
                                    || $at->copy()->addMinutes(LogsheetController::LOCK_AFTER_MINUTES)->greaterThan($now)) {
                                    continue;
                                }

                                $status = LogsheetMachineHours::stoppedAt($logsheet, $before[$machine->id][$date] ?? null, $slot)
                                    ?? (isset($slotStatuses[$slot]) ? (MachineStatus::tryFrom((string) $slotStatuses[$slot]) ?? $dayStatus) : $dayStatus);
                                if (! LogsheetTemplate::sheetAllows($sheet, $status)) {
                                    continue;
                                }

                                $row['jam_wajib']++;
                                if ($logsheet !== null && isset($filled[$logsheet->id.'|'.$slot.'|'.$sheet['key']])) {
                                    $row['jam_diisi']++;
                                } else {
                                    $row['jam_kosong']++;
                                    $missing[$sheet['name']][] = $slot === '24:00' ? '24:00' : $slot;
                                }
                            }
                        }
                    }

                    foreach ($missing as $sheetName => $slots) {
                        $row['tidak_list'][] = ['date' => $start->toDateString(), 'shift' => $shiftLabel, 'machine' => (string) $machine->name, 'sheet' => (string) $sheetName, 'slots' => $slots];
                    }
                    if (! $statusRecorded) {
                        $row['status_kosong']++;
                        $row['status_list'][] = ['date' => $start->toDateString(), 'shift' => $shiftLabel, 'machine' => (string) $machine->name];
                    }
                }
            }

            $result[$employee->id] = $row;
        }

        return $result;
    }

    /**
     * The (logsheet, hour, lembar) that have at least one reading typed.
     *
     * @param  list<int>  $logsheetIds
     * @param  Collection<int, LogsheetTemplate>  $templates
     * @param  Collection<string, OperatorLogsheet>  $logsheets
     * @param  Collection<int, Machine>  $machines
     * @return array<string, true>
     */
    private function filledSlots(array $logsheetIds, Collection $templates, ?LogsheetTemplate $default, Collection $logsheets, Collection $machines): array
    {
        if ($logsheetIds === []) {
            return [];
        }

        // Only the parameters of the machine's own template count (a default template also owns
        // the parameters without one); a parameter without a lembar belongs to its first lembar.
        $templateOf = $machines->mapWithKeys(fn (Machine $machine): array => [$machine->id => $templates->get($machine->logsheet_template_id) ?? $default]);
        $firstSheet = $templates->map(fn (LogsheetTemplate $template): string => $template->sheetList()[0]['key']);
        $engineOf = $logsheets->mapWithKeys(fn (OperatorLogsheet $l): array => [$l->id => (int) $l->engine_id]);
        $filled = [];

        foreach (array_chunk($logsheetIds, 500) as $chunk) {
            DB::table('operator_logsheet_readings as r')
                ->join('logsheet_parameters as p', 'p.id', '=', 'r.parameter_id')
                ->whereIn('r.logsheet_id', $chunk)
                ->where(fn ($q) => $q->whereNotNull('r.value')->orWhere(fn ($q) => $q->whereNotNull('r.value_text')->where('r.value_text', '!=', '')))
                ->select('r.logsheet_id', 'r.time_slot', 'p.sheet_key', 'p.template_id')
                ->distinct()
                ->get()
                ->each(function (object $reading) use (&$filled, $engineOf, $templateOf, $firstSheet): void {
                    /** @var LogsheetTemplate|null $template */
                    $template = $templateOf->get($engineOf->get($reading->logsheet_id));
                    $ownTemplate = $template === null
                        ? $reading->template_id === null
                        : ((int) $reading->template_id === $template->id || ($reading->template_id === null && $template->is_default));
                    if (! $ownTemplate) {
                        return;
                    }

                    $sheetKey = $reading->sheet_key ?? ($template === null ? LogsheetTemplate::SINGLE_SHEET : $firstSheet->get($template->id));
                    $filled[$reading->logsheet_id.'|'.substr((string) $reading->time_slot, 0, 5).'|'.$sheetKey] = true;
                });
        }

        return $filled;
    }

    /**
     * Each machine's last status before the month (a standby machine stays RSH).
     *
     * @param  list<int>  $machineIds
     * @return Collection<int, MachineStatus>
     */
    private function carriedStatuses(array $machineIds, Carbon $from): Collection
    {
        if ($machineIds === []) {
            return collect();
        }

        $lastDates = OperatorLogsheet::query()
            ->selectRaw('engine_id, max(log_date) as last_date')
            ->whereIn('engine_id', $machineIds)
            ->whereDate('log_date', '<', $from->toDateString())
            ->groupBy('engine_id');

        return OperatorLogsheet::query()
            ->joinSub($lastDates, 'last', fn ($join) => $join->on('operator_logsheets.engine_id', '=', 'last.engine_id')->on('operator_logsheets.log_date', '=', 'last.last_date'))
            ->get(['operator_logsheets.engine_id', 'operator_logsheets.machine_status'])
            ->mapWithKeys(fn (OperatorLogsheet $l): array => [(int) $l->engine_id => $l->currentMachineStatus()]);
    }

    /**
     * The status a machine has on a day without a logsheet: that of the latest earlier day.
     *
     * @param  Collection<string, OperatorLogsheet>  $logsheets
     * @param  Collection<int, MachineStatus>  $carried
     */
    private function statusBefore(Collection $logsheets, int $machineId, string $date, Collection $carried): MachineStatus
    {
        $earlier = $logsheets
            ->filter(fn (OperatorLogsheet $l): bool => (int) $l->engine_id === $machineId && $l->log_date->toDateString() < $date)
            ->sortByDesc(fn (OperatorLogsheet $l): string => $l->log_date->toDateString())
            ->first();

        return $earlier?->currentMachineStatus() ?? $carried->get($machineId, MachineStatus::Ops);
    }

    /** The moment (WITA) of a reading hour; "24:00" is midnight after the log date. */
    private function slotAt(string $date, string $slot): ?Carbon
    {
        if (preg_match('/^(\d{1,2}):(\d{2})/', trim($slot), $match) !== 1) {
            return null;
        }

        return Carbon::parse($date, PresenceRecorder::TIMEZONE)->startOfDay()->addHours((int) $match[1])->addMinutes((int) $match[2]);
    }

    /**
     * @return array{total: int, diinput: int, tidak: int, berjalan: int, terjadwal: int, per_jenis: array<string, mixed>, diinput_list: list<array<string, string>>, tidak_list: list<array<string, string>>}
     */
    private function emptyJadwal(): array
    {
        return ['total' => 0, 'diinput' => 0, 'tidak' => 0, 'berjalan' => 0, 'terjadwal' => 0, 'per_jenis' => [], 'diinput_list' => [], 'tidak_list' => []];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function period(int $month, int $year): array
    {
        $from = Carbon::create($year, $month, 1, 0, 0, 0, PresenceRecorder::TIMEZONE)->startOfDay();

        return [$from, $from->copy()->endOfMonth()->startOfDay()];
    }
}
