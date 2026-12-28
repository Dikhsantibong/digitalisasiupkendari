<?php

namespace App\Services\Dashboard;

use App\Enums\EmployeePosition;
use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Models\Employee;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\OperatorMutasi;
use App\Models\OperatorStartStop;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Notifications\ScheduleCatalog;
use App\Services\Notifications\ScheduleTaskTracker;
use App\Services\Operasi\LogsheetMachineHours;
use App\Services\Operator\MutasiShiftWindow;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Data pengawasan & kepatuhan khusus Super Admin di halaman Dashboard:
 * - Data shift / regu & anggotanya per unit
 * - Mesin yang belum diinput logsheet dan/atau belum memiliki status mesin
 * - Tugas sesuai jadwal di seluruh divisi yang belum diinput
 * - Koordinator / Project Leader yang belum menyusun penjadwalan bulan berjalan
 * - Lembar mutasi shift yang telah berakhir namun belum dibuat / diserahkan / diterima
 */
class SuperAdminOversight
{
    public const WINDOW_DAYS = 7;

    public const MAX_ITEMS = 1500;

    /** @var array<string, string> */
    private const MODULE_COORDINATOR_DIVISION = [
        'operasi' => 'operasi',
        'har' => 'pemeliharaan',
        'k3' => 'k3',
        'logistik' => 'logistik',
        'pdm' => 'pdm',
    ];

    /** @var array<string, string> */
    private const SHIFT_CODE_TO_PERIOD = [
        'P' => 'pagi',
        'S' => 'sore',
        'M' => 'malam',
    ];

    public function __construct(
        private readonly ScheduleCatalog $catalog,
        private readonly ScheduleTaskTracker $tracker,
        private readonly ComplianceResponsibility $responsibility,
        private readonly LogsheetMachineHours $machineHours,
    ) {}

    /**
     * Modul pengawasan yang boleh dilihat oleh user di dashboard (kosong = tidak tampil).
     *
     * @return list<string>
     */
    public static function allowedModulesFor(User $user): array
    {
        if (! $user->isSuperAdmin() && ($user->usesPortal() || $user->isReadOnly())) {
            return [];
        }

        if ($user->isSuperAdmin()
            || $user->hasRole(RoleName::ProjectLeaderOperasi)
            || $user->hasRole(RoleName::SiteLeader)) {
            return array_keys(ScheduleCatalog::MODULES);
        }

        $roleModules = [];

        if ($user->hasRole(RoleName::TeamLeaderOperasi) || $user->hasRole(RoleName::KoordinatorOperasi)) {
            $roleModules['operasi'] = true;
        }
        if ($user->hasRole(RoleName::TeamLeaderPemeliharaan)) {
            $roleModules['har'] = true;
            $roleModules['logistik'] = true;
            $roleModules['pdm'] = true;
        }
        if ($user->hasRole(RoleName::TeamLeaderOphar)) {
            $roleModules['operasi'] = true;
            $roleModules['har'] = true;
            $roleModules['logistik'] = true;
            $roleModules['pdm'] = true;
        }
        if ($user->hasRole(RoleName::TeamLeaderK3) || $user->hasRole(RoleName::KoordinatorK3)) {
            $roleModules['k3'] = true;
        }
        if ($user->hasRole(RoleName::KoordinatorPemeliharaan)) {
            $roleModules['har'] = true;
        }
        if ($user->hasRole(RoleName::KoordinatorLogistik)) {
            $roleModules['logistik'] = true;
        }
        if ($user->hasRole(RoleName::KoordinatorPdm)) {
            $roleModules['pdm'] = true;
        }

        if ($roleModules === []) {
            return [];
        }

        return array_values(array_filter(
            array_keys(ScheduleCatalog::MODULES),
            fn (string $module): bool => isset($roleModules[$module]),
        ));
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @param  list<string>|null  $allowedModules
     * @return array<string, mixed>
     */
    public function build(Collection $units, CarbonInterface $now, ?array $allowedModules = null): array
    {
        $localNow = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE);

        return $this->buildForPeriod(
            $units,
            $localNow->month,
            $localNow->year,
            $allowedModules,
            '7d',
            self::MAX_ITEMS,
            $localNow,
        );
    }

    /**
     * Bangun ringkasan & daftar temuan kepatuhan untuk bulan/tahun tertentu dan rentang audit ('7d' | 'month').
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<string>|null  $allowedModules
     * @return array<string, mixed>
     */
    public function buildForPeriod(
        Collection $units,
        int $month,
        int $year,
        ?array $allowedModules = null,
        string $range = '7d',
        ?int $maxItems = null,
        ?CarbonInterface $now = null,
    ): array {
        $canonicalModules = array_keys(ScheduleCatalog::MODULES);
        $allowedModules = $allowedModules === null
            ? $canonicalModules
            : array_values(array_intersect($canonicalModules, $allowedModules));
        $includeOperasiField = in_array('operasi', $allowedModules, true);

        $localNow = Carbon::instance($now ?? Carbon::now())->timezone(PresenceRecorder::TIMEZONE);
        $activeUnits = $units->filter(fn (Unit $u): bool => (bool) $u->is_active)->values();
        if ($activeUnits->isEmpty()) {
            $activeUnits = $units->values();
        }

        $today = $localNow->copy()->startOfDay();
        $periodStart = Carbon::create($year, $month, 1, 0, 0, 0, PresenceRecorder::TIMEZONE)->startOfDay();
        $periodEnd = $periodStart->copy()->endOfMonth()->startOfDay();

        /** @var list<Carbon> $windowDates */
        $windowDates = [];
        $auditEnd = null;
        $windowStart = null;

        if ($periodStart->lte($today)) {
            $auditEnd = $periodEnd->gt($today) ? $today->copy() : $periodEnd->copy();
            if ($range === 'month') {
                $windowStart = $periodStart->copy();
            } else {
                $windowStart = $auditEnd->copy()->subDays(self::WINDOW_DAYS - 1);
                if ($windowStart->lt($periodStart)) {
                    $windowStart = $periodStart->copy();
                }
            }

            for ($d = $windowStart->copy(); $d->lte($auditEnd); $d->addDay()) {
                $windowDates[] = $d->copy();
            }
        }

        $isCurrentMonth = $year === $localNow->year && $month === $localNow->month;
        $rosterRef = $isCurrentMonth ? $localNow : $periodEnd->copy()->startOfDay();
        $auditRef = $auditEnd !== null && $auditEnd->isSameDay($today)
            ? $localNow
            : ($auditEnd !== null ? $auditEnd->copy()->endOfDay() : $periodStart->copy()->startOfDay());

        $unitList = $activeUnits->map(fn (Unit $u): array => [
            'id' => (int) $u->id,
            'name' => $u->name,
        ])->values()->all();

        if ($windowDates === [] || $windowStart === null || $auditEnd === null) {
            $windowLabel = Indonesian::monthName($month).' '.$year.' (belum jatuh tempo)';
        } elseif ($windowStart->isSameDay($auditEnd)) {
            $windowLabel = $auditEnd->day.' '.Indonesian::monthName($auditEnd->month).' '.$auditEnd->year;
        } else {
            $windowLabel = $windowStart->day.'–'.$auditEnd->day.' '.Indonesian::monthName($auditEnd->month).' '.$auditEnd->year.' ('.count($windowDates).' hari)';
        }

        if ($windowDates !== []) {
            $this->responsibility->load(
                $activeUnits->pluck('id')->map(fn ($id): int => (int) $id)->all(),
                $windowDates[0]->toDateString(),
                $windowDates[count($windowDates) - 1]->toDateString(),
            );
        }

        $sections = [
            'logsheet_issues' => $includeOperasiField ? $this->buildLogsheetIssues($activeUnits, $windowDates, $auditRef, $maxItems) : null,
            'missed_schedules' => $this->buildMissedSchedules($activeUnits, $windowDates, $allowedModules, $maxItems),
            'unscheduled_coordinators' => $this->buildUnscheduledCoordinators($activeUnits, $rosterRef, $allowedModules),
            'mutasi_issues' => $includeOperasiField ? $this->buildMutasiIssues($activeUnits, $windowDates, $auditRef, $maxItems) : null,
        ];

        return [
            'window_label' => $windowLabel,
            'range' => $range === 'month' ? 'month' : '7d',
            'as_of' => $localNow->day.' '.Indonesian::monthName($localNow->month).' '.$localNow->year.', '.$localNow->format('H:i').' WITA',
            'allowed_modules' => $allowedModules,
            'include_operasi_field' => $includeOperasiField,
            'units' => $unitList,
            'shift_roster' => $this->buildShiftRoster($activeUnits, $rosterRef),
            ...$sections,
            // Who did not comply, by regu / name (user, 2026-12-21); only for the full list (Kepatuhan page).
            'violators' => $maxItems === null ? $this->responsibility->violators($sections) : null,
        ];
    }

    /**
     * Daftar jadwal bulanan periode berjalan yang masih kosong per unit & divisi.
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<string>  $allowedModules
     * @return array<string, mixed>
     */
    public function missingMonthlySchedules(Collection $units, CarbonInterface $now, array $allowedModules): array
    {
        $canonicalModules = array_keys(ScheduleCatalog::MODULES);
        $modules = array_values(array_intersect($canonicalModules, $allowedModules));
        $localNow = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE);
        $activeUnits = $units->filter(fn (Unit $u): bool => (bool) $u->is_active)->values();
        if ($activeUnits->isEmpty()) {
            $activeUnits = $units->values();
        }

        return $this->buildUnscheduledCoordinators($activeUnits, $localNow, $modules);
    }

    /**
     * Daftar regu & anggotanya per unit beserta kode shift hari ini.
     *
     * @param  Collection<int, Unit>  $units
     * @return array<string, mixed>
     */
    private function buildShiftRoster(Collection $units, Carbon $localNow): array
    {
        $unitIds = $units->pluck('id')->map(fn ($id): int => (int) $id)->all();
        if ($unitIds === []) {
            return [
                'summary' => [
                    'total_units' => 0,
                    'units_with_regu' => 0,
                    'units_without_regu' => 0,
                    'total_regus' => 0,
                    'total_members' => 0,
                ],
                'units' => [],
            ];
        }

        $todayStr = $localNow->toDateString();

        $employees = Employee::query()
            ->whereIn('unit_id', $unitIds)
            ->where('is_active', true)
            ->whereNotNull('regu')
            ->where('regu', '!=', '')
            ->with('user:id,name,is_active')
            ->orderBy('regu')
            ->orderByDesc('is_shift_leader')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'user_id', 'name', 'nip', 'position', 'regu', 'is_shift_leader'])
            ->reject(fn (Employee $e): bool => $e->isTeamLeader())
            ->values();

        $employeeIds = $employees->pluck('id')->all();

        $todayEntries = $employeeIds === []
            ? collect()
            : WorkScheduleEntry::query()
                ->whereIn('employee_id', $employeeIds)
                ->whereDate('work_date', $todayStr)
                ->with('attendanceCode:id,code,label,hitung_hadir')
                ->get(['id', 'employee_id', 'attendance_code_id', 'regu'])
                ->keyBy('employee_id');

        $scheduledUnitIds = WorkSchedule::query()
            ->whereIn('unit_id', $unitIds)
            ->where('year', $localNow->year)
            ->where('month', $localNow->month)
            ->where('group_type', ScheduleGroupType::Shift)
            ->whereHas('entries')
            ->pluck('unit_id')
            ->map(fn ($id): int => (int) $id)
            ->flip();

        $byUnit = $employees->groupBy('unit_id');
        $unitRows = [];
        $unitsWithRegu = 0;
        $totalRegus = 0;
        $totalMembers = 0;

        foreach ($units as $unit) {
            $unitId = (int) $unit->id;
            /** @var Collection<int, Employee> $unitEmployees */
            $unitEmployees = $byUnit->get($unitId, collect());
            $groupedRegu = $unitEmployees->groupBy(fn (Employee $e): string => strtoupper(trim((string) $e->regu)))
                ->sortKeys();

            if ($groupedRegu->isNotEmpty()) {
                $unitsWithRegu++;
            }

            $regus = [];
            foreach ($groupedRegu as $reguCode => $members) {
                $totalRegus++;
                $totalMembers += $members->count();

                $leader = $members->first(fn (Employee $e): bool => (bool) $e->is_shift_leader);
                $codeFreq = [];
                $memberItems = [];

                foreach ($members as $member) {
                    /** @var WorkScheduleEntry|null $entry */
                    $entry = $todayEntries->get($member->id);
                    $code = $entry?->attendanceCode;
                    $todayCode = $code !== null ? strtoupper(trim($code->code)) : null;
                    $todayLabel = $code?->label;

                    if ($todayCode !== null && $todayCode !== '') {
                        $codeFreq[$todayCode] = ($codeFreq[$todayCode] ?? 0) + 1;
                    }

                    $memberItems[] = [
                        'id' => (int) $member->id,
                        'name' => $member->name,
                        'nip' => $member->nip,
                        'position' => $member->position,
                        'is_shift_leader' => (bool) $member->is_shift_leader,
                        'has_account' => $member->user !== null && $member->user->is_active,
                        'today_code' => $todayCode,
                        'today_label' => $todayLabel,
                    ];
                }

                arsort($codeFreq);
                $dominantCode = $codeFreq === [] ? null : (string) array_key_first($codeFreq);

                $regus[] = [
                    'regu' => $reguCode,
                    'leader_name' => $leader?->name,
                    'member_count' => count($memberItems),
                    'today_code' => $dominantCode,
                    'today_label' => $this->shiftCodeLabel($dominantCode),
                    'members' => $memberItems,
                ];
            }

            $unitRows[] = [
                'unit_id' => $unitId,
                'unit_name' => $unit->name,
                'has_shift_schedule' => $scheduledUnitIds->has($unitId),
                'regu_count' => count($regus),
                'member_count' => $unitEmployees->count(),
                'regus' => $regus,
            ];
        }

        return [
            'summary' => [
                'total_units' => count($unitRows),
                'units_with_regu' => $unitsWithRegu,
                'units_without_regu' => count($unitRows) - $unitsWithRegu,
                'total_regus' => $totalRegus,
                'total_members' => $totalMembers,
            ],
            'units' => $unitRows,
        ];
    }

    /**
     * Mesin yang tidak memiliki logsheet pada hari jatuh tempo, bertanda OPS namun
     * belum diisi pembacaan/jamnya, atau belum mencantumkan status mesin (OPS/RSH/FO/MO/PO/MB).
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<Carbon>  $windowDates
     * @return array<string, mixed>
     */
    private function buildLogsheetIssues(Collection $units, array $windowDates, Carbon $localNow, ?int $maxItems = self::MAX_ITEMS): array
    {
        $emptySummary = [
            'total' => 0,
            'tidak_input_tanpa_status' => 0,
            'ops_tanpa_input' => 0,
            'ops_jam_kosong' => 0,
            'kosong_tanpa_status' => 0,
            'tanpa_status_mesin' => 0,
            'stop_tanpa_status' => 0,
            'affected_units' => 0,
        ];

        $unitIds = $units->pluck('id')->map(fn ($id): int => (int) $id)->all();
        if ($unitIds === [] || $windowDates === []) {
            return [
                'summary' => $emptySummary,
                'items' => [],
                'truncated' => false,
            ];
        }

        $unitNames = $units->pluck('name', 'id')->all();
        $machines = Machine::query()
            ->whereIn('unit_id', $unitIds)
            ->where('is_active', true)
            ->orderBy('unit_id')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'name', 'logsheet_template_id']);

        if ($machines->isEmpty()) {
            return [
                'summary' => $emptySummary,
                'items' => [],
                'truncated' => false,
            ];
        }

        $templatesById = LogsheetTemplate::query()->get()->keyBy('id');
        $defaultTemplate = $templatesById->firstWhere('is_default', true);
        $slotsByTemplateKey = [];

        $startStr = $windowDates[0]->toDateString();
        $endStr = $windowDates[count($windowDates) - 1]->toDateString();
        $machineIds = $machines->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $logsheets = OperatorLogsheet::query()
            ->whereIn('unit_id', $unitIds)
            ->whereIn('engine_id', $machineIds)
            ->whereDate('log_date', '>=', $startStr)
            ->whereDate('log_date', '<=', $endStr)
            ->get(['id', 'unit_id', 'engine_id', 'log_date', 'shift', 'operator_name', 'status', 'machine_status', 'slot_statuses']);

        $sheetByKey = [];
        $logsheetIds = [];
        foreach ($logsheets as $sheet) {
            $key = $sheet->unit_id.'|'.$sheet->engine_id.'|'.$sheet->log_date->toDateString();
            $sheetByKey[$key] = $sheet;
            $logsheetIds[] = (int) $sheet->id;
        }

        $filledSlotsBySheet = [];
        if ($logsheetIds !== []) {
            $filledRows = OperatorLogsheetReading::query()
                ->whereIn('logsheet_id', $logsheetIds)
                ->select('logsheet_id', 'time_slot')
                ->distinct()
                ->get();

            foreach ($filledRows as $row) {
                $slot = str_pad(substr((string) $row->time_slot, 0, 5), 5, '0', STR_PAD_LEFT);
                $filledSlotsBySheet[(int) $row->logsheet_id][$slot] = true;
            }
        }

        // The last status entered stays in effect until another one is (user, 2026-12-23).
        $carriedStatuses = $this->machineHours->carriedDays($machineIds, $startStr, $endStr)['before'];

        $onDutyRegus = $this->loadOnDutyRegusByUnitAndDate($unitIds, $startStr, $endStr);
        // Start Stop Engine (user, 2026-12-21): an hour the machine was stopped is not "tidak input".
        $stopEvents = $this->loadStartStopEvents($machineIds, $startStr, $endStr);
        $standbySlotsByTemplate = [];
        $datesDesc = array_reverse($windowDates);
        $nowTimeStr = $localNow->format('H:i');

        $issues = [];
        $counts = [
            'tidak_input_tanpa_status' => 0,
            'ops_tanpa_input' => 0,
            'ops_jam_kosong' => 0,
            'kosong_tanpa_status' => 0,
            'tanpa_status_mesin' => 0,
            'stop_tanpa_status' => 0,
        ];
        $affectedUnitIds = [];

        foreach ($datesDesc as $date) {
            $isToday = $date->isSameDay($localNow);
            // Hari ini baru diaudit jika shift pagi sudah berjalan (mulai pukul 09:00 WITA).
            if ($isToday && $localNow->hour < 9) {
                continue;
            }

            $dateStr = $date->toDateString();

            foreach ($machines as $machine) {
                $unitId = (int) $machine->unit_id;
                $machineId = (int) $machine->id;
                $unitName = (string) ($unitNames[$unitId] ?? 'Unit');
                /** @var OperatorLogsheet|null $sheet */
                $sheet = $sheetByKey[$unitId.'|'.$machineId.'|'.$dateStr] ?? null;

                $tplId = $machine->logsheet_template_id ?? $defaultTemplate?->id ?? 0;
                if (! isset($slotsByTemplateKey[$tplId])) {
                    /** @var LogsheetTemplate|null $tpl */
                    $tpl = $machine->logsheet_template_id !== null
                        ? ($templatesById->get($machine->logsheet_template_id) ?? $defaultTemplate)
                        : $defaultTemplate;
                    $slotsByTemplateKey[$tplId] = $this->expectedSlotsForTemplate($tpl);
                }
                $expectedSlots = $slotsByTemplateKey[$tplId];
                if (! isset($standbySlotsByTemplate[$tplId])) {
                    /** @var LogsheetTemplate|null $tpl */
                    $tpl = $machine->logsheet_template_id !== null
                        ? ($templatesById->get($machine->logsheet_template_id) ?? $defaultTemplate)
                        : $defaultTemplate;
                    $standbySlotsByTemplate[$tplId] = $this->standbySlotsForTemplate($tpl);
                }
                $dueSlots = $isToday
                    ? array_values(array_filter($expectedSlots, fn (string $slot): bool => $slot <= $nowTimeStr))
                    : $expectedSlots;

                $filledMap = $sheet !== null ? ($filledSlotsBySheet[(int) $sheet->id] ?? []) : [];
                $filledCount = count($filledMap);
                $hasSlotStatuses = $sheet !== null && is_array($sheet->slot_statuses) && $sheet->slot_statuses !== [];
                $hasMachineStatus = $sheet?->machine_status !== null;
                $carried = $carriedStatuses[$machineId][$dateStr] ?? null;

                $issueType = null;
                $issueLabel = null;
                $missingSlots = [];
                $opsDueCount = 0;

                if (! $hasMachineStatus && ! $hasSlotStatuses && $filledCount === 0 && $carried !== null && ! $carried->allowsReadings()) {
                    // Still standby / out since the last status: nothing is missing, except a lembar
                    // that is filled while standby (fill_statuses RSH).
                    $missingSlots = $carried === MachineStatus::Rsh
                        ? array_values(array_filter($dueSlots, fn (string $slot): bool => isset($standbySlotsByTemplate[$tplId][$slot])))
                        : [];
                    if ($missingSlots !== []) {
                        $issueType = 'tidak_input_tanpa_status';
                        $issueLabel = 'Lembar Standby Belum Diisi';
                    }
                } elseif ($sheet === null) {
                    $issueType = 'tidak_input_tanpa_status';
                    $issueLabel = 'Belum Input & Tanpa Status';
                    $missingSlots = $dueSlots;
                } elseif (! $hasMachineStatus && ! $hasSlotStatuses) {
                    if ($filledCount === 0) {
                        $issueType = 'kosong_tanpa_status';
                        $issueLabel = 'Logsheet Kosong Tanpa Status';
                        $missingSlots = $dueSlots;
                    } else {
                        $issueType = 'tanpa_status_mesin';
                        $issueLabel = 'Ada Input Tanpa Status Mesin';
                    }
                } else {
                    foreach ($dueSlots as $slot) {
                        if ($this->activeStatusAtSlot($sheet, $slot) !== MachineStatus::Ops->value
                            || LogsheetMachineHours::stoppedAt($sheet, $carried, $slot) !== null) {
                            continue;
                        }
                        $opsDueCount++;
                        if (! isset($filledMap[$slot])) {
                            $missingSlots[] = $slot;
                        }
                    }

                    if ($opsDueCount > 0 && $filledCount === 0) {
                        $issueType = 'ops_tanpa_input';
                        $issueLabel = 'Status OPS — Belum Input Logsheet';
                    } elseif ($missingSlots !== []) {
                        $issueType = 'ops_jam_kosong';
                        $issueLabel = 'Jam Logsheet Kosong Tanpa Status';
                    }
                }

                // Hours the Start Stop Engine shows the machine stopped are not missing input — unless a
                // lembar is filled while standby (PLTD Poasia CCR 2, fill_statuses RSH): status not updated.
                $stoppedSlots = [];
                $stopEvent = null;
                if (in_array($issueType, ['tidak_input_tanpa_status', 'kosong_tanpa_status', 'ops_tanpa_input', 'ops_jam_kosong'], true)) {
                    foreach ($missingSlots as $slot) {
                        if (isset($standbySlotsByTemplate[$tplId][$slot])) {
                            continue;
                        }
                        $event = $this->stoppedAt($stopEvents[$machineId] ?? [], $this->slotMoment($dateStr, $slot));
                        if ($event !== null) {
                            $stoppedSlots[] = $slot;
                            $stopEvent ??= $event;
                        }
                    }

                    if ($stoppedSlots !== []) {
                        $missingSlots = array_values(array_diff($missingSlots, $stoppedSlots));
                        if ($missingSlots === []) {
                            $issueType = 'stop_tanpa_status';
                            $issueLabel = 'Mesin Stop (Start Stop) — Status Belum Diperbarui';
                        }
                    }
                }

                if ($issueType === null) {
                    continue;
                }

                $counts[$issueType]++;
                $affectedUnitIds[$unitId] = true;

                $reguDutyList = $onDutyRegus[$unitId.'|'.$dateStr] ?? [];

                $issues[] = [
                    'id' => "{$unitId}:{$machineId}:{$dateStr}",
                    'date' => $dateStr,
                    'unit_id' => $unitId,
                    'unit_name' => $unitName,
                    'machine_id' => $machineId,
                    'machine_name' => $machine->name,
                    'issue_type' => $issueType,
                    'issue_label' => $issueLabel,
                    'readings_count' => $filledCount,
                    'filled_slots' => $filledCount,
                    'expected_slots' => count($dueSlots),
                    'missing_slots_count' => count($missingSlots),
                    'missing_slots_sample' => array_slice($missingSlots, 0, 6),
                    'stopped_slots_count' => count($stoppedSlots),
                    'stop_note' => $stopEvent === null ? null : $this->stopNote($stopEvent),
                    // Regu on duty in the shifts of the empty (or stopped) hours, with names.
                    'responsible' => $this->responsibility->forSlots(
                        $unitId,
                        $dateStr,
                        $missingSlots !== [] ? $missingSlots : ($stoppedSlots !== [] ? $stoppedSlots : $dueSlots),
                    ),
                    'operator_name' => $sheet?->operator_name,
                    'on_duty_regus' => $reguDutyList,
                    'last_known_status' => $carried?->value,
                    'url' => route('operator.logsheet.index', [
                        'unit_id' => $unitId,
                        'engine_id' => $machineId,
                        'log_date' => $dateStr,
                    ], false),
                    'start_stop_url' => $stopEvent === null ? null : route('operator.start-stop.index', [
                        'unit_id' => $unitId,
                        'month' => (int) substr($dateStr, 5, 2),
                        'year' => (int) substr($dateStr, 0, 4),
                    ], false),
                ];
            }
        }

        $total = count($issues);
        $items = $maxItems === null ? $issues : array_slice($issues, 0, $maxItems);

        return [
            'summary' => [
                'total' => $total,
                'tidak_input_tanpa_status' => $counts['tidak_input_tanpa_status'],
                'ops_tanpa_input' => $counts['ops_tanpa_input'],
                'ops_jam_kosong' => $counts['ops_jam_kosong'],
                'kosong_tanpa_status' => $counts['kosong_tanpa_status'],
                'tanpa_status_mesin' => $counts['tanpa_status_mesin'],
                'stop_tanpa_status' => $counts['stop_tanpa_status'],
                'affected_units' => count($affectedUnitIds),
            ],
            'items' => $items,
            'truncated' => $maxItems !== null && $total > $maxItems,
        ];
    }

    /**
     * @return list<string>
     */
    private function expectedSlotsForTemplate(?LogsheetTemplate $template): array
    {
        if ($template === null) {
            return LogsheetTemplate::DEFAULT_SLOTS;
        }

        $slots = [];
        if (! empty($template->sheets)) {
            foreach ($template->sheetList() as $sheetDef) {
                foreach ($sheetDef['slots'] ?? [] as $s) {
                    $slots[] = str_pad(substr((string) $s, 0, 5), 5, '0', STR_PAD_LEFT);
                }
            }
        } else {
            foreach ($template->slots() as $s) {
                $slots[] = str_pad(substr((string) $s, 0, 5), 5, '0', STR_PAD_LEFT);
            }
        }

        $slots = array_values(array_unique(array_filter($slots, fn (string $s): bool => $s !== '')));
        sort($slots);

        return $slots !== [] ? $slots : LogsheetTemplate::DEFAULT_SLOTS;
    }

    private function activeStatusAtSlot(OperatorLogsheet $sheet, string $slot): string
    {
        $slotStatuses = $sheet->slot_statuses;
        if (! is_array($slotStatuses) || $slotStatuses === []) {
            return $sheet->machine_status?->value ?? MachineStatus::Ops->value;
        }

        $normalized = [];
        foreach ($slotStatuses as $k => $v) {
            $normKey = str_pad(substr((string) $k, 0, 5), 5, '0', STR_PAD_LEFT);
            $normalized[$normKey] = strtoupper((string) $v);
        }
        ksort($normalized);

        $active = null;
        foreach ($normalized as $time => $statusCode) {
            if ($time <= $slot) {
                $active = $statusCode;
            } else {
                break;
            }
        }

        if ($active !== null) {
            return $active;
        }

        $dayStatus = $sheet->machine_status?->value;
        if ($dayStatus !== null && $dayStatus !== MachineStatus::Ops->value && ! in_array(MachineStatus::Ops->value, $normalized, true)) {
            return $dayStatus;
        }

        return MachineStatus::Ops->value;
    }

    /**
     * Tugas terjadwal (Patrol Check, 5S5R, FLM, P0-P5, Meeting, Air/Pelumas, dll.)
     * di seluruh divisi yang input/realisasinya belum dikerjakan.
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<Carbon>  $windowDates
     * @param  list<string>  $allowedModules
     * @return array<string, mixed>
     */
    private function buildMissedSchedules(Collection $units, array $windowDates, array $allowedModules, ?int $maxItems = self::MAX_ITEMS): array
    {
        $unitIds = $units->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $byModule = array_fill_keys($allowedModules, 0);

        if ($unitIds === [] || $windowDates === [] || $allowedModules === []) {
            return [
                'summary' => [
                    'total' => 0,
                    'affected_units' => 0,
                    'by_module' => $byModule,
                ],
                'items' => [],
                'truncated' => false,
            ];
        }

        $unitNames = $units->pluck('name', 'id')->all();
        $allItems = [];

        foreach ($this->catalog->tables() as $table) {
            if (empty($table['requires_input']) || ! in_array($table['module'], $allowedModules, true)) {
                continue;
            }

            foreach ($this->tracker->auditMissedTasksForTable($table, $windowDates, $unitIds, $unitNames) as $item) {
                $allItems[] = $item;
                $mod = $item['module'];
                $byModule[$mod] = ($byModule[$mod] ?? 0) + 1;
            }
        }

        usort($allItems, fn (array $a, array $b): int => strcmp($b['date'], $a['date'])
            ?: strcmp($a['module'], $b['module'])
            ?: strcmp($a['unit_name'], $b['unit_name'])
            ?: strcmp($a['label'], $b['label']));

        $affectedUnits = [];
        foreach ($allItems as $item) {
            $affectedUnits[$item['unit_id']] = true;
        }

        $total = count($allItems);
        $items = $maxItems === null ? $allItems : array_slice($allItems, 0, $maxItems);

        return [
            'summary' => [
                'total' => $total,
                'affected_units' => count($affectedUnits),
                'by_module' => $byModule,
            ],
            'items' => $items,
            'truncated' => $maxItems !== null && $total > $maxItems,
        ];
    }

    /**
     * Koordinator / Project Leader per unit & divisi yang belum mengisi jadwal bulanan
     * untuk periode berjalan.
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<string>  $allowedModules
     * @return array<string, mixed>
     */
    private function buildUnscheduledCoordinators(Collection $units, Carbon $localNow, array $allowedModules): array
    {
        $unitIds = $units->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $byModule = array_fill_keys($allowedModules, 0);

        if ($unitIds === [] || $allowedModules === []) {
            return [
                'summary' => [
                    'total_missing_schedules' => 0,
                    'affected_coordinators' => 0,
                    'affected_units' => 0,
                    'by_module' => $byModule,
                ],
                'items' => [],
            ];
        }

        $coordinators = $this->loadUnitCoordinators($unitIds);

        // Kelompokkan daftar jadwal bulanan yang wajib dibuat per divisi.
        $schedulesByModule = [];
        foreach ($allowedModules as $moduleKey) {
            $schedulesByModule[$moduleKey] = [];
        }

        // 1. Jadwal Shift & Non-Shift Operator (WorkSchedule) — bagian divisi Operasi.
        if (in_array('operasi', $allowedModules, true)) {
            $shiftUnitIds = WorkSchedule::query()
                ->whereIn('unit_id', $unitIds)
                ->where('year', $localNow->year)
                ->where('month', $localNow->month)
                ->where('group_type', ScheduleGroupType::Shift)
                ->whereHas('entries')
                ->pluck('unit_id')
                ->map(fn ($id): int => (int) $id)
                ->flip()
                ->all();

            $nonShiftUnitIds = WorkSchedule::query()
                ->whereIn('unit_id', $unitIds)
                ->where('year', $localNow->year)
                ->where('month', $localNow->month)
                ->where('group_type', ScheduleGroupType::NonShift)
                ->whereHas('entries')
                ->pluck('unit_id')
                ->map(fn ($id): int => (int) $id)
                ->flip()
                ->all();

            $schedulesByModule['operasi'][] = [
                'key' => 'work_schedule:shift',
                'label' => 'Jadwal Shift Operator',
                'route' => 'operator.absensi.index',
                'route_params' => [],
                'year' => $localNow->year,
                'month' => $localNow->month,
                'present_units' => $shiftUnitIds,
            ];
            $schedulesByModule['operasi'][] = [
                'key' => 'work_schedule:non_shift',
                'label' => 'Jadwal Non-Shift',
                'route' => 'operator.absensi.index',
                'route_params' => [],
                'year' => $localNow->year,
                'month' => $localNow->month,
                'present_units' => $nonShiftUnitIds,
            ];
        }

        // 2. Seluruh tabel jadwal bulanan di ScheduleCatalog (kecuali logistik:shift yg ditarik otomatis).
        foreach ($this->catalog->tables() as $table) {
            if (($table['period'] ?? '') !== 'month' || $table['key'] === 'logistik:shift' || ! in_array($table['module'], $allowedModules, true)) {
                continue;
            }

            $period = ScheduleTaskTracker::periodFor($table, $localNow);
            $query = $table['model']::query()
                ->whereIn('unit_id', $unitIds)
                ->where('year', $period['year'])
                ->where('month', $period['month']);

            if (isset($table['where'])) {
                ($table['where'])($query);
            }

            $presentUnits = $query->select('unit_id')
                ->distinct()
                ->pluck('unit_id')
                ->map(fn ($id): int => (int) $id)
                ->flip()
                ->all();

            $schedulesByModule[$table['module']][] = [
                'key' => $table['key'],
                'label' => $table['label'],
                'route' => $table['route'],
                'route_params' => $table['route_params'] ?? [],
                'year' => $period['year'],
                'month' => $period['month'],
                'present_units' => $presentUnits,
            ];
        }

        $items = [];
        $totalMissing = 0;
        $affectedUnits = [];

        foreach ($units as $unit) {
            $unitId = (int) $unit->id;

            foreach ($schedulesByModule as $moduleKey => $defs) {
                $totalSchedules = count($defs);
                if ($totalSchedules === 0) {
                    continue;
                }

                $missing = [];
                foreach ($defs as $def) {
                    if (isset($def['present_units'][$unitId])) {
                        continue;
                    }

                    $url = null;
                    try {
                        $url = route($def['route'], [
                            ...$def['route_params'],
                            'unit_id' => $unitId,
                            'month' => $def['month'],
                            'year' => $def['year'],
                        ], false);
                    } catch (\Throwable) {
                        $url = null;
                    }

                    $missing[] = [
                        'key' => $def['key'],
                        'label' => $def['label'],
                        'url' => $url,
                    ];
                }

                if ($missing === []) {
                    continue;
                }

                [$moduleLabel] = ScheduleCatalog::MODULES[$moduleKey];
                $division = self::MODULE_COORDINATOR_DIVISION[$moduleKey];
                $expectedRole = EmployeePosition::koordinatorFor($division)->value;
                $coordinator = $coordinators[$unitId][$expectedRole] ?? null;

                // Khusus Operasi: jika Koordinator Operasi belum terisi, fallback ke Project Leader.
                $resolvedRole = $expectedRole;
                if ($coordinator === null && $moduleKey === 'operasi' && isset($coordinators[$unitId][EmployeePosition::ProjectLeader->value])) {
                    $coordinator = $coordinators[$unitId][EmployeePosition::ProjectLeader->value];
                    $resolvedRole = EmployeePosition::ProjectLeader->value;
                }

                $missingCount = count($missing);
                $totalMissing += $missingCount;
                $byModule[$moduleKey] = ($byModule[$moduleKey] ?? 0) + $missingCount;
                $affectedUnits[$unitId] = true;

                $items[] = [
                    'id' => "{$unitId}:{$moduleKey}",
                    'unit_id' => $unitId,
                    'unit_name' => $unit->name,
                    'module' => $moduleKey,
                    'module_label' => $moduleLabel,
                    'coordinator_role' => $resolvedRole,
                    'coordinator_name' => $coordinator,
                    'missing_count' => $missingCount,
                    'total_schedules' => $totalSchedules,
                    'missing_schedules' => $missing,
                ];
            }
        }

        usort($items, fn (array $a, array $b): int => ($b['missing_count'] <=> $a['missing_count'])
            ?: strcmp($a['unit_name'], $b['unit_name'])
            ?: strcmp($a['module_label'], $b['module_label']));

        return [
            'summary' => [
                'total_missing_schedules' => $totalMissing,
                'affected_coordinators' => count($items),
                'affected_units' => count($affectedUnits),
                'by_module' => $byModule,
            ],
            'items' => $items,
        ];
    }

    /**
     * Shift yang telah selesai namun Lembar Mutasi belum dibuat, belum diserahkan,
     * atau belum diterima regu berikutnya.
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<Carbon>  $windowDates
     * @return array<string, mixed>
     */
    private function buildMutasiIssues(Collection $units, array $windowDates, Carbon $localNow, ?int $maxItems = self::MAX_ITEMS): array
    {
        $unitIds = $units->pluck('id')->map(fn ($id): int => (int) $id)->all();
        if ($unitIds === [] || $windowDates === []) {
            return [
                'summary' => [
                    'total' => 0,
                    'belum_dibuat' => 0,
                    'belum_diserahkan' => 0,
                    'belum_diterima' => 0,
                    'affected_units' => 0,
                ],
                'items' => [],
                'truncated' => false,
            ];
        }

        $unitNames = $units->pluck('name', 'id')->all();
        $datesDesc = array_reverse($windowDates);

        // Kumpulkan slot (tanggal, shift) yang jam shift-nya sudah berakhir per $localNow.
        $endedSlots = [];
        foreach ($datesDesc as $date) {
            $dateStr = $date->toDateString();
            foreach (['malam', 'sore', 'pagi'] as $shift) {
                $bounds = MutasiShiftWindow::bounds($dateStr, $shift);
                if ($bounds === null || $bounds[1]->gt($localNow)) {
                    continue;
                }
                $endedSlots[] = ['date' => $dateStr, 'shift' => $shift];
            }
        }

        if ($endedSlots === []) {
            return [
                'summary' => [
                    'total' => 0,
                    'belum_dibuat' => 0,
                    'belum_diserahkan' => 0,
                    'belum_diterima' => 0,
                    'affected_units' => 0,
                ],
                'items' => [],
                'truncated' => false,
            ];
        }

        $startStr = $windowDates[0]->toDateString();
        $endStr = $windowDates[count($windowDates) - 1]->toDateString();

        $mutasis = OperatorMutasi::query()
            ->whereIn('unit_id', $unitIds)
            ->whereDate('tanggal', '>=', $startStr)
            ->whereDate('tanggal', '<=', $endStr)
            ->get(['id', 'unit_id', 'tanggal', 'shift', 'regu_penyerah', 'penyerah_nama', 'diserahkan_at', 'diterima_at']);

        $mutasiByKey = [];
        foreach ($mutasis as $mutasi) {
            $key = $mutasi->unit_id.'|'.$mutasi->tanggal->toDateString().'|'.$mutasi->shift;
            $mutasiByKey[$key] = $mutasi;
        }

        $scheduledRegus = $this->loadScheduledShiftReguMap($unitIds, $startStr, $endStr);

        $counts = [
            'belum_dibuat' => 0,
            'belum_diserahkan' => 0,
            'belum_diterima' => 0,
        ];
        $affectedUnits = [];
        $items = [];

        foreach ($endedSlots as ['date' => $dateStr, 'shift' => $shift]) {
            foreach ($units as $unit) {
                $unitId = (int) $unit->id;
                $key = "{$unitId}|{$dateStr}|{$shift}";
                /** @var OperatorMutasi|null $mutasi */
                $mutasi = $mutasiByKey[$key] ?? null;

                $status = null;
                $statusLabel = null;

                if ($mutasi === null) {
                    $status = 'belum_dibuat';
                    $statusLabel = 'Belum Dibuat & Diserahkan';
                } elseif ($mutasi->diserahkan_at === null) {
                    $status = 'belum_diserahkan';
                    $statusLabel = 'Draft — Belum Diserahkan';
                } elseif ($mutasi->diterima_at === null) {
                    $status = 'belum_diterima';
                    $statusLabel = 'Belum Diterima Regu Berikutnya';
                }

                if ($status === null) {
                    continue;
                }

                $counts[$status]++;
                $affectedUnits[$unitId] = true;

                $scheduled = $scheduledRegus[$key] ?? null;
                $reguLabel = $mutasi?->regu_penyerah
                    ? 'Regu '.$mutasi->regu_penyerah
                    : ($scheduled['regu'] ?? null);

                $items[] = [
                    'id' => "{$unitId}:{$dateStr}:{$shift}",
                    'date' => $dateStr,
                    'shift' => $shift,
                    'shift_label' => ucfirst($shift).' ('.OperatorMutasi::SHIFTS[$shift].')',
                    'unit_id' => $unitId,
                    'unit_name' => (string) ($unitNames[$unitId] ?? $unit->name),
                    'regu' => $reguLabel,
                    'leader_name' => $mutasi?->penyerah_nama ?: ($scheduled['leader_name'] ?? null),
                    'status' => $status,
                    'status_label' => $statusLabel,
                    // The regu that owes it, with names (user, 2026-12-21).
                    'responsible' => $this->responsibility->forMutasi($unitId, $dateStr, $shift, $status, $mutasi?->regu_penyerah),
                    'url' => route('operator.mutasi.index', [
                        'unit_id' => $unitId,
                        'tanggal' => $dateStr,
                        'shift' => $shift,
                    ], false),
                ];
            }
        }

        $total = count($items);
        $sliced = $maxItems === null ? $items : array_slice($items, 0, $maxItems);

        return [
            'summary' => [
                'total' => $total,
                'belum_dibuat' => $counts['belum_dibuat'],
                'belum_diserahkan' => $counts['belum_diserahkan'],
                'belum_diterima' => $counts['belum_diterima'],
                'affected_units' => count($affectedUnits),
            ],
            'items' => $sliced,
            'truncated' => $maxItems !== null && $total > $maxItems,
        ];
    }

    /**
     * Daftar regu yang dijadwalkan hadir per unit + tanggal, misal ["Regu A (P)", "Regu B (S)"].
     *
     * @param  list<int>  $unitIds
     * @return array<string, list<string>>
     */
    private function loadOnDutyRegusByUnitAndDate(array $unitIds, string $startStr, string $endStr): array
    {
        $entries = WorkScheduleEntry::query()
            ->whereDate('work_date', '>=', $startStr)
            ->whereDate('work_date', '<=', $endStr)
            ->whereHas('employee', fn ($q) => $q->whereIn('unit_id', $unitIds)->where('is_active', true)->whereNotNull('regu')->where('regu', '!=', ''))
            ->whereHas('attendanceCode', fn ($q) => $q->where('hitung_hadir', true))
            ->with(['employee:id,unit_id,regu', 'attendanceCode:id,code'])
            ->get(['id', 'employee_id', 'work_date', 'attendance_code_id', 'regu']);

        $grouped = [];
        foreach ($entries as $entry) {
            $employee = $entry->employee;
            $code = $entry->attendanceCode;
            if ($employee === null || $code === null) {
                continue;
            }

            $unitId = (int) $employee->unit_id;
            $regu = strtoupper(trim((string) ($entry->regu ?: $employee->regu)));
            if ($regu === '') {
                continue;
            }

            $shiftCode = strtoupper(trim($code->code));
            $key = $unitId.'|'.$entry->work_date->toDateString();
            $label = "Regu {$regu} ({$shiftCode})";
            $grouped[$key][$label] = true;
        }

        return array_map(fn (array $set): array => array_keys($set), $grouped);
    }

    /**
     * Memetakan "unit_id|Y-m-d|pagi|sore|malam" → regu & nama Leader Shift bertugas.
     *
     * @param  list<int>  $unitIds
     * @return array<string, array{regu: string, leader_name: string|null}>
     */
    private function loadScheduledShiftReguMap(array $unitIds, string $startStr, string $endStr): array
    {
        $entries = WorkScheduleEntry::query()
            ->whereDate('work_date', '>=', $startStr)
            ->whereDate('work_date', '<=', $endStr)
            ->whereHas('employee', fn ($q) => $q->whereIn('unit_id', $unitIds)->where('is_active', true)->whereNotNull('regu')->where('regu', '!=', ''))
            ->whereHas('attendanceCode', fn ($q) => $q->whereIn('code', array_keys(self::SHIFT_CODE_TO_PERIOD)))
            ->with(['employee:id,unit_id,name,regu,is_shift_leader', 'attendanceCode:id,code'])
            ->get(['id', 'employee_id', 'work_date', 'attendance_code_id', 'regu']);

        $buckets = [];
        foreach ($entries as $entry) {
            $employee = $entry->employee;
            $code = $entry->attendanceCode;
            if ($employee === null || $code === null) {
                continue;
            }

            $shiftPeriod = self::SHIFT_CODE_TO_PERIOD[strtoupper(trim($code->code))] ?? null;
            if ($shiftPeriod === null) {
                continue;
            }

            $regu = strtoupper(trim((string) ($entry->regu ?: $employee->regu)));
            if ($regu === '') {
                continue;
            }

            $key = $employee->unit_id.'|'.$entry->work_date->toDateString().'|'.$shiftPeriod;
            $buckets[$key]['regus'][$regu] = true;
            if ($employee->is_shift_leader) {
                $buckets[$key]['leaders'][] = $employee->name;
            }
        }

        $result = [];
        foreach ($buckets as $key => $info) {
            $reguCodes = array_keys($info['regus']);
            sort($reguCodes);
            $leaders = array_values(array_unique($info['leaders'] ?? []));

            $result[$key] = [
                'regu' => 'Regu '.implode('/', $reguCodes),
                'leader_name' => $leaders === [] ? null : implode(', ', $leaders),
            ];
        }

        return $result;
    }

    /**
     * @param  list<int>  $unitIds
     * @return array<int, array<string, string>>
     */
    private function loadUnitCoordinators(array $unitIds): array
    {
        $koordinators = [
            EmployeePosition::KoordinatorOperasi,
            EmployeePosition::KoordinatorPemeliharaan,
            EmployeePosition::KoordinatorK3,
            EmployeePosition::KoordinatorLogistik,
            EmployeePosition::KoordinatorPdm,
        ];
        $positions = collect($koordinators)
            ->flatMap(fn (EmployeePosition $koordinator): array => [$koordinator, ...$koordinator->standIns()])
            ->push(EmployeePosition::ProjectLeader)
            ->map(fn (EmployeePosition $position): string => $position->value)
            ->all();

        $employees = Employee::query()
            ->whereIn('unit_id', $unitIds)
            ->where('is_active', true)
            ->whereIn('position', $positions)
            ->get(['unit_id', 'name', 'position']);

        $map = [];
        foreach ($employees as $employee) {
            if ($employee->unit_id === null || $employee->position === null) {
                continue;
            }
            $map[(int) $employee->unit_id][$employee->position] = $employee->name;
        }

        // A divisi without a Koordinator is led by its Office, as on the reports.
        foreach ($map as $unitId => $names) {
            foreach ($koordinators as $koordinator) {
                foreach ($koordinator->standIns() as $standIn) {
                    if (isset($names[$standIn->value])) {
                        $map[$unitId][$koordinator->value] ??= $names[$standIn->value];
                    }
                }
            }
        }

        return $map;
    }

    /**
     * Start / stop events per machine, oldest first (14 days back so a machine
     * stopped earlier is still known as stopped). A stop earlier than its start
     * falls on the next day.
     *
     * @param  list<int>  $machineIds
     * @return array<int, list<array{at: Carbon, type: string, cause: string|null}>>
     */
    private function loadStartStopEvents(array $machineIds, string $startStr, string $endStr): array
    {
        if ($machineIds === []) {
            return [];
        }

        $records = OperatorStartStop::query()
            ->whereIn('engine_id', $machineIds)
            ->whereDate('tanggal', '>=', Carbon::parse($startStr)->subDays(14)->toDateString())
            ->whereDate('tanggal', '<=', Carbon::parse($endStr)->addDay()->toDateString())
            ->get(['id', 'engine_id', 'tanggal', 'start_time', 'stop_time', 'penyebab_stop', 'keterangan']);

        $events = [];
        foreach ($records as $record) {
            $date = Carbon::parse($record->tanggal->toDateString(), PresenceRecorder::TIMEZONE);
            $start = $this->timeOn($date, $record->start_time);
            $stop = $this->timeOn($date, $record->stop_time);
            if ($start !== null && $stop !== null && $stop->lessThan($start)) {
                $stop = $stop->addDay();
            }

            if ($start !== null) {
                $events[(int) $record->engine_id][] = ['at' => $start, 'type' => 'start', 'cause' => null];
            }
            if ($stop !== null) {
                $cause = OperatorStartStop::PENYEBAB[$record->penyebab_stop] ?? $record->penyebab_stop;
                $events[(int) $record->engine_id][] = ['at' => $stop, 'type' => 'stop', 'cause' => trim($cause.($record->keterangan ? ": {$record->keterangan}" : ''))];
            }
        }

        foreach ($events as &$list) {
            usort($list, fn (array $a, array $b): int => $a['at'] <=> $b['at']);
        }

        return $events;
    }

    /**
     * The stop event when the machine was stopped at `$moment` (its last event
     * before it is a stop), with the next start; null when running / unknown.
     *
     * @param  list<array{at: Carbon, type: string, cause: string|null}>  $events
     * @return array{at: Carbon, cause: string|null, restart: Carbon|null}|null
     */
    private function stoppedAt(array $events, Carbon $moment): ?array
    {
        $last = null;
        $restart = null;
        foreach ($events as $event) {
            if ($event['at']->lessThanOrEqualTo($moment)) {
                $last = $event;

                continue;
            }
            if ($event['type'] === 'start') {
                $restart = $event['at'];
                break;
            }
        }

        return $last !== null && $last['type'] === 'stop'
            ? ['at' => $last['at'], 'cause' => $last['cause'], 'restart' => $restart]
            : null;
    }

    /**
     * @param  array{at: Carbon, cause: string|null, restart: Carbon|null}  $event
     */
    private function stopNote(array $event): string
    {
        $note = 'Stop '.$event['at']->format('d/m H:i').($event['cause'] ? " ({$event['cause']})" : '');

        return $note.($event['restart'] !== null ? ' · start lagi '.$event['restart']->format('d/m H:i') : ' · belum start lagi');
    }

    /** A logsheet hour of the log date ("24:00" = midnight after it). */
    private function slotMoment(string $date, string $slot): Carbon
    {
        [$hour, $minute] = array_map('intval', array_pad(explode(':', $slot), 2, 0));

        return Carbon::parse($date, PresenceRecorder::TIMEZONE)->startOfDay()->addHours($hour)->addMinutes($minute);
    }

    private function timeOn(Carbon $date, ?string $time): ?Carbon
    {
        if ($time === null || trim($time) === '') {
            return null;
        }

        [$hour, $minute] = array_map('intval', array_pad(explode(':', $time), 2, 0));

        return $date->copy()->setTime($hour, $minute);
    }

    /**
     * Hours a lembar is filled even while the machine is standby (fill_statuses
     * with RSH, e.g. PLTD Poasia CCR 2): a stop does not excuse those hours.
     *
     * @return array<string, true>
     */
    private function standbySlotsForTemplate(?LogsheetTemplate $template): array
    {
        if ($template === null || empty($template->sheets)) {
            return [];
        }

        $slots = [];
        foreach ($template->sheetList() as $sheet) {
            if (! in_array(MachineStatus::Rsh->value, $sheet['fill_statuses'], true)) {
                continue;
            }
            foreach ($sheet['slots'] as $slot) {
                $slots[str_pad(substr((string) $slot, 0, 5), 5, '0', STR_PAD_LEFT)] = true;
            }
        }

        return $slots;
    }

    private function shiftCodeLabel(?string $code): string
    {
        return match ($code) {
            'P' => 'Pagi',
            'S' => 'Sore',
            'M' => 'Malam',
            'OF', 'OFF' => 'Off / Libur',
            'SKT' => 'Sakit',
            'I' => 'Izin',
            'C' => 'Cuti',
            'A' => 'Alpha',
            null, '' => 'Belum Dijadwalkan',
            default => $code,
        };
    }
}
