<?php

namespace App\Services\Notifications;

use App\Enums\MaintenanceScope;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Employee;
use App\Models\HarDailyMeeting;
use App\Models\HarLembarRow;
use App\Models\HarLubeQuality;
use App\Models\HarProgram5s5rEvidence;
use App\Models\HarProgram5s5rItem;
use App\Models\LogistikJadwalRow;
use App\Models\MaintenanceSchedule;
use App\Models\Operasi5s5rJadwal;
use App\Models\OperasiFlmJadwal;
use App\Models\OperasiFlmMonitoring;
use App\Models\OperasiMaterialPeralatan;
use App\Models\OperasiMeetingShiftJadwal;
use App\Models\OperasiPatrolCheckJadwal;
use App\Models\OperasiProgram5s5rEvidence;
use App\Models\OperasiProgram5s5rItem;
use App\Models\OperatorMutasi;
use App\Models\PdmFormDocument;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkScheduleEntry;
use App\Services\Har\P0P5Formulir;
use App\Services\Operasi\PatrolCheckJadwalSync;
use App\Services\Operasi\PatrolCheckMachineState;
use App\Services\Operator\PresenceRecorder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Resolves personal and regu-level jadwal assignments for a date and tracks
 * whether required field inputs have been completed.
 *
 * Shared by {@see ScheduleReminders} (cron), {@see EventNotifier} (instant save),
 * and {@see HandleInertiaRequests} (live UI banners & cards).
 */
class ScheduleTaskTracker
{
    public function __construct(private readonly ScheduleCatalog $catalog) {}

    /** Status mesin per shift for the Patrol Check Operasi (loaded on first use). */
    private ?PatrolCheckMachineState $patrolMachineState = null;

    /**
     * All today's scheduled duties assigned to the given user (by employee_id or regu),
     * ordered with incomplete required inputs first.
     *
     * @return list<array{
     *     id: string,
     *     table_key: string,
     *     module: string,
     *     module_label: string,
     *     label: string,
     *     title: string,
     *     unit_id: int,
     *     unit_name: string,
     *     date: string,
     *     assignment_type: 'personal'|'regu',
     *     regu: string|null,
     *     leader_name: string|null,
     *     requires_input: bool,
     *     completed: bool,
     *     action_label: string|null,
     *     url: string|null,
     *     forms: list<array{slug: string, label: string, done: bool, url: string|null}>,
     * }>
     */
    public function forUser(User $user, CarbonInterface $now): array
    {
        if (! $user->is_active || $user->isSuperAdmin() || $user->usesPortal() || $user->isReadOnly()) {
            return [];
        }

        $employee = Employee::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->first(['id', 'unit_id', 'name', 'regu', 'is_shift_leader']);

        if ($employee === null || $employee->unit_id === null || ! $user->canAccessUnit($employee->unit_id)) {
            return [];
        }

        $date = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE)->startOfDay();

        return $this->deduplicateAndSort($this->tasksOn($user, $date, (int) $employee->unit_id));
    }

    /**
     * The account's scheduled inputs of the last `$days` days (today excluded)
     * that are still not inputted — "Tugas terlewat" on the phone home — newest
     * day first. Same assignment rules as forUser().
     *
     * @return list<array<string, mixed>>
     */
    public function missedForUser(User $user, CarbonInterface $now, int $days = 7): array
    {
        if (! $user->is_active || $user->isSuperAdmin() || $user->usesPortal() || $user->isReadOnly()) {
            return [];
        }

        $employee = Employee::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->first(['id', 'unit_id']);

        if ($employee === null || $employee->unit_id === null || ! $user->canAccessUnit($employee->unit_id)) {
            return [];
        }

        $today = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE)->startOfDay();
        $missed = [];

        for ($daysAgo = 1; $daysAgo <= $days; $daysAgo++) {
            $tasks = $this->deduplicateAndSort($this->tasksOn($user, $today->copy()->subDays($daysAgo), (int) $employee->unit_id));

            foreach ($tasks as $task) {
                if ($task['requires_input'] && ! $task['completed']) {
                    $missed[] = $task;
                }
            }
        }

        return $missed;
    }

    /**
     * The duties of every assignable jadwal table on one day that fall to this account.
     *
     * @return list<array<string, mixed>>
     */
    private function tasksOn(User $user, Carbon $date, int $unitId): array
    {
        $tasks = [];

        foreach ($this->catalog->tables() as $table) {
            if (! $this->supportsAssignee($table)) {
                continue;
            }

            foreach ($this->dutiesForTableOnDate($table, $date, $unitId) as [$recipient, $task]) {
                if ($recipient->id === $user->id) {
                    $tasks[] = $task;
                }
            }
        }

        return $tasks;
    }

    /**
     * Resolve all (User, task) assignments for one jadwal table on a calendar date.
     *
     * @param  array<string, mixed>  $table
     * @return list<array{0: User, 1: array{
     *     id: string,
     *     table_key: string,
     *     module: string,
     *     module_label: string,
     *     label: string,
     *     title: string,
     *     unit_id: int,
     *     unit_name: string,
     *     date: string,
     *     assignment_type: 'personal'|'regu',
     *     regu: string|null,
     *     leader_name: string|null,
     *     requires_input: bool,
     *     completed: bool,
     *     action_label: string|null,
     *     url: string|null,
     *     forms: list<array{slug: string, label: string, done: bool, url: string|null}>,
     * }}>
     */
    public function dutiesForTableOnDate(array $table, CarbonInterface $date, ?int $unitId = null): array
    {
        if (! $this->supportsAssignee($table)) {
            return [];
        }

        $localDate = Carbon::instance($date)->timezone(PresenceRecorder::TIMEZONE)->startOfDay();
        $key = self::cellKey($table['period'], $table['match'] ?? 'day', $localDate);
        if ($key === null) {
            return [];
        }

        ['year' => $year, 'month' => $month] = self::periodFor($table, $localDate);

        $query = $table['model']::query()->where('year', $year);
        if ($table['period'] === 'month') {
            $query->where('month', $month);
        }
        if ($unitId !== null) {
            $query->where('unit_id', $unitId);
        }
        if (isset($table['where'])) {
            ($table['where'])($query);
        }
        if (isset($table['with'])) {
            $query->with($table['with']);
        }

        $rows = $query->get();
        if ($rows->isEmpty()) {
            return [];
        }

        $matchedRows = [];
        $employeeIds = [];
        $reguUnitIds = [];

        foreach ($rows as $row) {
            $details = [];
            foreach ($table['cells'] as $column) {
                $value = self::cellValue(
                    data_get($row, $column),
                    $key,
                    $table['codes'] ?? [],
                    $table['exclude_codes'] ?? [],
                );

                if ($value !== null) {
                    $details[] = str_starts_with($column, 'beban_') ? 'beban '.substr($column, 6).'%' : $value;
                }
            }

            if ($details === []) {
                continue;
            }

            $personColumn = $table['person'] ?? null;
            $employeeId = $personColumn !== null && $row->{$personColumn} !== null ? (int) $row->{$personColumn} : null;

            $reguCodes = [];
            if (! empty($table['regu_cell'])) {
                foreach ($details as $detail) {
                    $reguCodes = [...$reguCodes, ...ScheduleCatalog::extractReguCodes($detail)];
                }
            }
            if ($reguCodes === [] && $employeeId === null && isset($table['regu_column'])) {
                $reguCodes = ScheduleCatalog::extractReguCodes((string) ($row->{$table['regu_column']} ?? ''));
            }
            $reguCodes = array_values(array_unique($reguCodes));

            $unitAssign = $employeeId === null && $reguCodes === [] && (isset($table['assign_permissions']) || isset($table['assign_employees']));
            if ($employeeId === null && $reguCodes === [] && ! $unitAssign) {
                continue;
            }

            if ($employeeId !== null) {
                $employeeIds[] = $employeeId;
            }
            if ($reguCodes !== []) {
                $reguUnitIds[] = (int) $row->unit_id;
            }

            $matchedRows[] = [
                'row' => $row,
                'details' => $details,
                'employee_id' => $employeeId,
                'regu_codes' => $reguCodes,
                'unit_assign' => $unitAssign,
            ];
        }

        if ($matchedRows === []) {
            return [];
        }

        $allUnitIds = collect($matchedRows)->pluck('row.unit_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();
        $unitNames = Unit::query()->whereIn('id', $allUnitIds)->pluck('name', 'id');

        $employeesById = $employeeIds === []
            ? collect()
            : Employee::query()
                ->whereIn('id', array_values(array_unique($employeeIds)))
                ->where('is_active', true)
                ->whereNotNull('user_id')
                ->with('user')
                ->get()
                ->keyBy('id');

        $reguEmployeesByUnitAndCode = $reguUnitIds === []
            ? collect()
            : Employee::query()
                ->whereIn('unit_id', array_values(array_unique($reguUnitIds)))
                ->where('is_active', true)
                ->whereNotNull('regu')
                ->where('regu', '!=', '')
                ->with('user')
                ->get()
                ->groupBy(fn (Employee $e): string => $e->unit_id.'|'.strtoupper(trim((string) $e->regu)));

        // `assign_employees`: the unit's own list (e.g. the PdM personnel); otherwise
        // `assign_permissions`: every active employee of the row's unit whose account holds one of them.
        $unitAssignIds = collect($matchedRows)->where('unit_assign', true)->pluck('row.unit_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();
        $permissionEmployeesByUnit = $unitAssignIds === []
            ? collect()
            : (isset($table['assign_employees'])
                ? Unit::query()->whereIn('id', $unitAssignIds)->get()
                    ->mapWithKeys(fn (Unit $unit): array => [$unit->id => collect(($table['assign_employees'])($unit))
                        ->filter(fn (Employee $e): bool => $e->user_id !== null && $e->is_active !== false)
                        ->each(fn (Employee $e) => $e->loadMissing('user'))
                        ->filter(fn (Employee $e): bool => $e->user instanceof User)
                        ->values()])
                : Employee::query()
                    ->whereIn('unit_id', $unitAssignIds)
                    ->where('is_active', true)
                    ->whereNotNull('user_id')
                    ->with('user')
                    ->get()
                    ->filter(fn (Employee $e): bool => $e->user instanceof User
                        && collect($table['assign_permissions'])->contains(fn ($permission): bool => $e->user->hasPermissionTo($permission)))
                    ->groupBy('unit_id'));

        [$moduleLabel] = ScheduleCatalog::MODULES[$table['module']];
        $requiresInput = (bool) ($table['requires_input'] ?? false);
        $completionCache = [];
        $duties = [];
        $seenAssignment = [];

        foreach ($matchedRows as $entry) {
            /** @var Model $row */
            $row = $entry['row'];
            $rowUnitId = (int) $row->unit_id;
            $unitName = (string) ($unitNames[$rowUnitId] ?? 'Unit');
            $rawTitle = trim(($table['title'])($row)) ?: $table['label'];
            $shown = array_values(array_filter(
                $entry['details'],
                fn (string $d): bool => $d !== '' && ! in_array(strtoupper($d), ['1', 'R', 'D', 'TRUE', 'X', 'V'], true),
            ));
            $title = $shown === [] ? $rawTitle : $rawTitle.' ('.implode(', ', $shown).')';

            if ($entry['unit_assign']) {
                foreach ($permissionEmployeesByUnit->get($rowUnitId, collect()) as $employee) {
                    $user = $employee->user;
                    $dedup = $table['key'].'|'.$rowUnitId.'|'.$user->id.'|'.$title;
                    if (! $this->canAssignToUser($user, $rowUnitId) || isset($seenAssignment[$dedup])) {
                        continue;
                    }
                    $seenAssignment[$dedup] = true;
                    $regu = $employee->regu !== null && trim($employee->regu) !== '' ? strtoupper(trim($employee->regu)) : null;
                    $completed = $this->checkCompleted($table['key'], $row, $user, $employee, $regu, $rowUnitId, $localDate, $requiresInput, $completionCache);

                    $duties[] = [
                        $user,
                        $this->buildTaskPayload($table, $moduleLabel, $title, $rowUnitId, $unitName, $localDate, 'personal', $regu, null, $requiresInput, $completed, $user, $row, $entry['details']),
                    ];
                }

                continue;
            }

            if ($entry['employee_id'] !== null) {
                /** @var Employee|null $employee */
                $employee = $employeesById->get($entry['employee_id']);
                $user = $employee?->user;

                if ($user instanceof User && $this->canAssignToUser($user, $rowUnitId)) {
                    $regu = $employee->regu !== null && trim($employee->regu) !== '' ? strtoupper(trim($employee->regu)) : null;
                    $dedup = $table['key'].'|'.$rowUnitId.'|'.$user->id.'|'.$title;
                    if (! isset($seenAssignment[$dedup])) {
                        $seenAssignment[$dedup] = true;
                        $completed = $this->checkCompleted(
                            $table['key'],
                            $row,
                            $user,
                            $employee,
                            $regu,
                            $rowUnitId,
                            $localDate,
                            $requiresInput,
                            $completionCache,
                        );

                        $duties[] = [
                            $user,
                            $this->buildTaskPayload(
                                $table,
                                $moduleLabel,
                                $title,
                                $rowUnitId,
                                $unitName,
                                $localDate,
                                'personal',
                                $regu,
                                null,
                                $requiresInput,
                                $completed,
                                $user,
                                $row,
                                $entry['details'],
                            ),
                        ];
                    }
                }

                continue;
            }

            foreach ($entry['regu_codes'] as $reguCode) {
                /** @var Collection<int, Employee> $members */
                $members = $reguEmployeesByUnitAndCode->get($rowUnitId.'|'.$reguCode, collect());
                $leader = $members->first(fn (Employee $e): bool => (bool) $e->is_shift_leader);
                $leaderName = $table['key'] === 'operasi:patrol-check' ? null : $leader?->name;

                foreach ($members as $member) {
                    $user = $member->user;
                    if (! $user instanceof User || ! $this->canAssignToUser($user, $rowUnitId)) {
                        continue;
                    }

                    $reguTitle = str_contains($title, $reguCode) ? $title : "{$title} (Regu {$reguCode})";
                    $dedup = $table['key'].'|'.$rowUnitId.'|'.$user->id.'|'.$reguTitle;
                    if (isset($seenAssignment[$dedup])) {
                        continue;
                    }
                    $seenAssignment[$dedup] = true;

                    $completed = $this->checkCompleted(
                        $table['key'],
                        $row,
                        $user,
                        $member,
                        $reguCode,
                        $rowUnitId,
                        $localDate,
                        $requiresInput,
                        $completionCache,
                    );

                    $duties[] = [
                        $user,
                        $this->buildTaskPayload(
                            $table,
                            $moduleLabel,
                            $reguTitle,
                            $rowUnitId,
                            $unitName,
                            $localDate,
                            'regu',
                            $reguCode,
                            $leaderName,
                            $requiresInput,
                            $completed,
                            $user,
                            $row,
                            $entry['details'],
                        ),
                    ];
                }
            }
        }

        return $duties;
    }

    /**
     * Audit incomplete required tasks for one jadwal table across multiple dates & units.
     *
     * Grouped by table period so each jadwal table is queried at most once per
     * (year, month) instead of once per day.
     *
     * @param  array<string, mixed>  $table
     * @param  list<Carbon>  $dates
     * @param  list<int>  $unitIds
     * @param  array<int, string>  $unitNames
     * @return list<array{
     *     id: string,
     *     table_key: string,
     *     module: string,
     *     module_label: string,
     *     label: string,
     *     title: string,
     *     unit_id: int,
     *     unit_name: string,
     *     date: string,
     *     assignment_type: 'personal'|'regu'|'unit',
     *     assignee_label: string,
     *     regu: string|null,
     *     leader_name: string|null,
     *     action_label: string|null,
     *     url: string|null,
     * }>
     */
    public function auditMissedTasksForTable(array $table, array $dates, array $unitIds, array $unitNames): array
    {
        if (empty($table['requires_input']) || $dates === [] || $unitIds === [] || ! $this->supportsAssignee($table)) {
            return [];
        }

        $periods = [];
        foreach ($dates as $date) {
            $localDate = Carbon::instance($date)->timezone(PresenceRecorder::TIMEZONE)->startOfDay();
            $key = self::cellKey($table['period'], $table['match'] ?? 'day', $localDate);
            if ($key === null) {
                continue;
            }

            $period = self::periodFor($table, $localDate);
            $periodKey = $period['year'].'-'.$period['month'];
            $periods[$periodKey]['year'] = $period['year'];
            $periods[$periodKey]['month'] = $period['month'];
            $periods[$periodKey]['dates'][] = ['date' => $localDate, 'key' => $key];
        }

        if ($periods === []) {
            return [];
        }

        [$moduleLabel] = ScheduleCatalog::MODULES[$table['module']];
        $completionCache = [];
        $shiftLeaders = null;
        $missed = [];
        $seen = [];

        foreach ($periods as $periodGroup) {
            $query = $table['model']::query()
                ->whereIn('unit_id', $unitIds)
                ->where('year', $periodGroup['year']);

            if ($table['period'] === 'month') {
                $query->where('month', $periodGroup['month']);
            }
            if (isset($table['where'])) {
                ($table['where'])($query);
            }
            if (isset($table['with'])) {
                $query->with($table['with']);
            }

            $rows = $query->get();
            if ($rows->isEmpty()) {
                continue;
            }

            $personColumn = $table['person'] ?? null;
            $employeesById = collect();
            if ($personColumn !== null) {
                $personIds = $rows->pluck($personColumn)->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
                if ($personIds !== []) {
                    $employeesById = Employee::query()
                        ->whereIn('id', $personIds)
                        ->with('user')
                        ->get()
                        ->keyBy('id');
                }
            }

            foreach ($periodGroup['dates'] as ['date' => $localDate, 'key' => $key]) {
                $dateStr = $localDate->toDateString();

                foreach ($rows as $row) {
                    $details = [];
                    foreach ($table['cells'] as $column) {
                        $value = self::cellValue(
                            data_get($row, $column),
                            $key,
                            $table['codes'] ?? [],
                            $table['exclude_codes'] ?? [],
                        );

                        if ($value !== null) {
                            $details[] = str_starts_with($column, 'beban_') ? 'beban '.substr($column, 6).'%' : $value;
                        }
                    }

                    if ($details === []) {
                        continue;
                    }

                    $rowUnitId = (int) $row->unit_id;
                    $unitName = (string) ($unitNames[$rowUnitId] ?? 'Unit');
                    $rawTitle = trim(($table['title'])($row)) ?: $table['label'];
                    $shown = array_values(array_filter(
                        $details,
                        fn (string $d): bool => $d !== '' && ! in_array(strtoupper($d), ['1', 'R', 'D', 'TRUE', 'X', 'V'], true),
                    ));
                    $title = $shown === [] ? $rawTitle : $rawTitle.' ('.implode(', ', $shown).')';

                    $employeeId = $personColumn !== null && $row->{$personColumn} !== null ? (int) $row->{$personColumn} : null;

                    $reguCodes = [];
                    if (! empty($table['regu_cell'])) {
                        foreach ($details as $detail) {
                            $reguCodes = [...$reguCodes, ...ScheduleCatalog::extractReguCodes($detail)];
                        }
                    }
                    if ($reguCodes === [] && $employeeId === null && isset($table['regu_column'])) {
                        $reguCodes = ScheduleCatalog::extractReguCodes((string) ($row->{$table['regu_column']} ?? ''));
                    }
                    $reguCodes = array_values(array_unique($reguCodes));

                    $unitAssign = $employeeId === null && $reguCodes === [] && (isset($table['assign_permissions']) || isset($table['assign_employees']));

                    if ($reguCodes !== []) {
                        if ($shiftLeaders === null) {
                            $shiftLeaders = Employee::query()
                                ->whereIn('unit_id', $unitIds)
                                ->where('is_active', true)
                                ->where('is_shift_leader', true)
                                ->whereNotNull('regu')
                                ->where('regu', '!=', '')
                                ->get(['unit_id', 'name', 'regu'])
                                ->keyBy(fn (Employee $e): string => $e->unit_id.'|'.strtoupper(trim((string) $e->regu)));
                        }

                        foreach ($reguCodes as $reguCode) {
                            $dedup = $table['key'].'|'.$rowUnitId.'|'.$dateStr.'|regu:'.$reguCode;
                            if (isset($seen[$dedup])) {
                                continue;
                            }
                            $seen[$dedup] = true;

                            $completed = $this->checkCompleted($table['key'], $row, null, null, $reguCode, $rowUnitId, $localDate, true, $completionCache);
                            if ($completed) {
                                continue;
                            }

                            $leaderName = $shiftLeaders->get($rowUnitId.'|'.$reguCode)?->name;
                            $reguTitle = str_contains($title, $reguCode) ? $title : "{$title} (Regu {$reguCode})";
                            [$url, $actionLabel] = $this->resolveAuditActionUrl($table, $rowUnitId, $localDate);

                            $missed[] = [
                                'id' => $table['key'].':'.$rowUnitId.':'.$dateStr.':regu:'.$reguCode,
                                'table_key' => $table['key'],
                                'module' => $table['module'],
                                'module_label' => $moduleLabel,
                                'label' => $table['label'],
                                'title' => $reguTitle,
                                'unit_id' => $rowUnitId,
                                'unit_name' => $unitName,
                                'date' => $dateStr,
                                'assignment_type' => 'regu',
                                'assignee_label' => "Regu {$reguCode}",
                                'regu' => $reguCode,
                                'leader_name' => $leaderName,
                                'action_label' => $actionLabel,
                                'url' => $url,
                            ];
                        }

                        continue;
                    }

                    if ($employeeId !== null) {
                        /** @var Employee|null $employee */
                        $employee = $employeesById->get($employeeId);
                        $empUser = $employee?->user;
                        $empRegu = $employee !== null && $employee->regu !== null && trim($employee->regu) !== ''
                            ? strtoupper(trim($employee->regu))
                            : null;

                        $dedup = $table['key'].'|'.$rowUnitId.'|'.$dateStr.'|emp:'.$employeeId.'|'.$title;
                        if (isset($seen[$dedup])) {
                            continue;
                        }
                        $seen[$dedup] = true;

                        $completed = $this->checkCompleted($table['key'], $row, $empUser, $employee, $empRegu, $rowUnitId, $localDate, true, $completionCache);
                        if ($completed) {
                            continue;
                        }

                        [$url, $actionLabel] = $this->resolveAuditActionUrl($table, $rowUnitId, $localDate);

                        $missed[] = [
                            'id' => $table['key'].':'.$rowUnitId.':'.$dateStr.':emp:'.$employeeId.':'.substr(md5($title), 0, 6),
                            'table_key' => $table['key'],
                            'module' => $table['module'],
                            'module_label' => $moduleLabel,
                            'label' => $table['label'],
                            'title' => $title,
                            'unit_id' => $rowUnitId,
                            'unit_name' => $unitName,
                            'date' => $dateStr,
                            'assignment_type' => 'personal',
                            'assignee_label' => (string) ($employee?->name ?? $rawTitle),
                            'regu' => $empRegu,
                            'leader_name' => null,
                            'action_label' => $actionLabel,
                            'url' => $url,
                        ];

                        continue;
                    }

                    if ($unitAssign) {
                        $dedup = $table['key'].'|'.$rowUnitId.'|'.$dateStr.'|unit|'.$title;
                        if (isset($seen[$dedup])) {
                            continue;
                        }
                        $seen[$dedup] = true;

                        $completed = $this->checkCompleted($table['key'], $row, null, null, null, $rowUnitId, $localDate, true, $completionCache);
                        if ($completed) {
                            continue;
                        }

                        [$url, $actionLabel] = $this->resolveAuditActionUrl($table, $rowUnitId, $localDate);

                        $missed[] = [
                            'id' => $table['key'].':'.$rowUnitId.':'.$dateStr.':unit:'.substr(md5($title), 0, 6),
                            'table_key' => $table['key'],
                            'module' => $table['module'],
                            'module_label' => $moduleLabel,
                            'label' => $table['label'],
                            'title' => $title,
                            'unit_id' => $rowUnitId,
                            'unit_name' => $unitName,
                            'date' => $dateStr,
                            'assignment_type' => 'unit',
                            'assignee_label' => "Tim {$moduleLabel}",
                            'regu' => null,
                            'leader_name' => null,
                            'action_label' => $actionLabel,
                            'url' => $url,
                        ];
                    }
                }
            }
        }

        return $missed;
    }

    /**
     * @param  array<string, mixed>  $table
     * @return array{0: string|null, 1: string|null}
     */
    private function resolveAuditActionUrl(array $table, int $unitId, Carbon $date): array
    {
        $action = $table['action'] ?? null;
        if (is_array($action) && isset($action['route'])) {
            $params = [
                ...($action['params'] ?? []),
                'unit_id' => $unitId,
                'month' => $date->month,
                'year' => $date->year,
            ];
            if (! empty($action['pass_day'])) {
                $params['day'] = $date->day;
            }
            if (! empty($action['pass_date'])) {
                $params['tanggal'] = $date->toDateString();
            }

            try {
                return [route($action['route'], $params, false), $action['label'] ?? 'Buka Input'];
            } catch (\Throwable) {
                return [null, $action['label'] ?? 'Buka Input'];
            }
        }

        ['year' => $periodYear, 'month' => $periodMonth] = self::periodFor($table, $date);

        try {
            $url = route($table['route'], [
                ...($table['route_params'] ?? []),
                'unit_id' => $unitId,
                'month' => $periodMonth,
                'year' => $periodYear,
            ], false);

            return [$url, 'Buka Jadwal'];
        } catch (\Throwable) {
            return [null, 'Buka Jadwal'];
        }
    }

    /**
     * Resolve period (year, month) for calendar date, accounting for cut-off
     * tables (16th previous month through 15th selected month).
     *
     * @param  array<string, mixed>  $table
     * @return array{year: int, month: int}
     */
    public static function periodFor(array $table, CarbonInterface $date): array
    {
        $local = Carbon::instance($date)->timezone(PresenceRecorder::TIMEZONE);

        if (! empty($table['cutoff']) && $local->day >= 16) {
            $target = $local->copy()->addMonthNoOverflow();

            return ['year' => $target->year, 'month' => $target->month];
        }

        return ['year' => $local->year, 'month' => $local->month];
    }

    /**
     * The cell key a date is planned in.
     */
    public static function cellKey(string $period, string $match, CarbonInterface $date): int|string|null
    {
        $local = Carbon::instance($date)->timezone(PresenceRecorder::TIMEZONE);

        if ($match === 'date') {
            return $local->toDateString();
        }

        if ($match === 'w_week') {
            return in_array($local->day, [1, 8, 15, 22], true)
                ? 'w'.(intdiv($local->day - 1, 7) + 1)
                : null;
        }

        if ($match === 'mw_week') {
            return in_array($local->day, [1, 8, 15, 22], true)
                ? 'm'.$local->month.'w'.(intdiv($local->day - 1, 7) + 1)
                : null;
        }

        if ($period === 'month') {
            return $local->day;
        }

        return match ($match) {
            'month' => $local->day === 1 ? $local->month : null,
            // M5 exists only on the sheets of UP Kendari.
            'week5' => in_array($local->day, [1, 8, 15, 22, 29], true) ? $local->month.'-'.(intdiv($local->day - 1, 7) + 1) : null,
            'week' => in_array($local->day, [1, 8, 15, 22], true) ? $local->month.'-'.(intdiv($local->day - 1, 7) + 1) : null,
            default => null,
        };
    }

    /**
     * The value planned in a cell, '' for a plain tick, or null when empty / excluded.
     *
     * @param  list<string>  $codes
     * @param  list<string>  $excludeCodes
     */
    public static function cellValue(mixed $cells, int|string $key, array $codes = [], array $excludeCodes = []): ?string
    {
        if (! is_array($cells) || $cells === []) {
            return null;
        }

        if (array_is_list($cells)) {
            foreach ($cells as $cell) {
                if (is_scalar($cell) && (string) $cell === (string) $key) {
                    return '';
                }
            }

            return null;
        }

        $value = $cells[(string) $key] ?? null;

        if ($value === null || $value === '' || $value === false || $value === 0 || $value === '0' || is_array($value)) {
            return null;
        }

        $value = trim((string) $value);
        $upper = strtoupper($value);

        if ($codes !== [] && ! in_array($upper, array_map('strtoupper', $codes), true)) {
            return null;
        }

        if ($excludeCodes !== [] && in_array($upper, array_map('strtoupper', $excludeCodes), true)) {
            return null;
        }

        return $value;
    }

    /**
     * Check whether the user is eligible to receive schedule task reminders / cards.
     */
    private function canAssignToUser(User $user, int $unitId): bool
    {
        return $user->is_active
            && ! $user->isSuperAdmin()
            && ! $user->usesPortal()
            && ! $user->isReadOnly()
            && $user->canAccessUnit($unitId);
    }

    /**
     * @param  array<string, mixed>  $table
     */
    private function supportsAssignee(array $table): bool
    {
        return isset($table['person']) || ! empty($table['regu_cell']) || isset($table['regu_column']) || isset($table['assign_permissions']) || isset($table['assign_employees']);
    }

    /**
     * @param  array<string, bool>  $cache
     */
    private function checkCompleted(
        string $tableKey,
        Model $row,
        ?User $user,
        ?Employee $employee,
        ?string $regu,
        int $unitId,
        Carbon $date,
        bool $requiresInput,
        array &$cache,
    ): bool {
        if (! $requiresInput) {
            return false;
        }

        $cacheKey = implode('|', [
            $tableKey,
            $unitId,
            $date->toDateString(),
            $row->getKey() ?? '0',
            $user?->id ?? 0,
            $regu ?? '-',
        ]);

        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        return $cache[$cacheKey] = $this->computeCompleted($tableKey, $row, $user, $employee, $regu, $unitId, $date);
    }

    private function computeCompleted(
        string $tableKey,
        Model $row,
        ?User $user,
        ?Employee $employee,
        ?string $regu,
        int $unitId,
        Carbon $date,
    ): bool {
        $year = $date->year;
        $month = $date->month;
        $day = $date->day;
        $dateString = $date->toDateString();

        return match ($tableKey) {
            'operasi:5s-5r' => $this->isOperasi5s5rCompleted($row, $user, $employee, $regu, $unitId, $year, $month, $day, $dateString),
            'operasi:patrol-check' => $this->isOperasiPatrolCompleted($row, $regu, $unitId, $date),
            'operasi:flm' => $this->isOperasiFlmCompleted($regu, $user, $unitId, $year, $month, $day, $dateString),
            'operasi:meeting-shift' => $this->isOperasiMeetingShiftCompleted($row, $regu, $unitId, $year, $month, $day, $dateString),
            'operasi:inventarisasi-tools' => $this->isOperasiInventarisCompleted($row, $unitId, $year, $month, $day, $dateString),
            'har:patrol-check' => $this->isHarPatrolCompleted($row, $unitId, $year, $month, $day),
            // Recorded when the petugas checks Material & Peralatan (realisasi_cek), or typed on the jadwal.
            'har:inventarisasi-tools' => (isset($row->realisasi) && self::cellValue($row->realisasi, $day) !== null)
                || (isset($row->realisasi_cek) && self::cellValue($row->realisasi_cek, $day) !== null),
            // The Laporan P0 - P5 marks the realisasi of the planned date.
            'har:p0-p5' => isset($row->realisasi) && self::cellValue($row->realisasi, $day) !== null,
            'har:meeting-pemeliharaan' => $this->isHarMeetingCompleted($row, $unitId, $day, $dateString),
            // Done when the Input Program 5S 5R Pemeliharaan has that day, or the realisasi is ticked on the jadwal.
            'har:5s-5r' => $this->isHar5s5rCompleted($row, $unitId, $year, $month, $day),
            'har:pengukuran-air', 'har:monitoring-pelumas' => $this->isMaintenanceRealisasiCompleted($row, $year, $month, $day, $dateString),
            'pdm:patrol-check' => $this->isPdmPatrolCompleted($unitId, $year, $month, $dateString),
            'pdm:5s-5r' => $this->isPdm5s5rCompleted($row, $unitId, $year, $month, $day, $dateString),
            'pdm:meeting' => isset($row->realisasi) && self::cellValue($row->realisasi, $day) !== null,
            'k3:patrol-check' => isset($row->realisasi) && self::cellValue($row->realisasi, $day) !== null,
            'logistik:5s5r' => $this->isLogistikSheetCompleted($row, 'inspeksi-5s5r', $unitId, $year, $month, $day, $dateString, checkDayCell: false),
            'logistik:piket-patrol-check' => $this->isLogistikSheetCompleted($row, 'patrol-check', $unitId, $year, $month, $day, $dateString, checkDayCell: true),
            'logistik:meeting', 'logistik:pemeliharaan', 'logistik:inventarisasi' => $row instanceof LogistikJadwalRow && strtoupper((string) self::cellValue($row->days, $day)) === 'D',
            default => false,
        };
    }

    /**
     * Pengukuran Air / Monitoring Pelumas: the realisasi sheet of that mesin
     * marks the day; pelumas also counts the Formulir PdM Kualitas Pelumas.
     */
    private function isMaintenanceRealisasiCompleted(Model $row, int $year, int $month, int $day, string $dateString): bool
    {
        if (! $row instanceof MaintenanceSchedule) {
            return false;
        }

        $realisasi = MaintenanceSchedule::query()
            ->where('unit_id', $row->unit_id)->where('year', $year)->where('month', $month)
            ->where('engine_id', $row->engine_id)->where('scope', $row->scope)->where('plan_type', 'realisasi')
            ->value('schedule_data');

        if (self::cellValue($realisasi, $day) !== null) {
            return true;
        }

        return $row->scope === MaintenanceScope::Pelumas
            && HarLubeQuality::query()
                ->where('unit_id', $row->unit_id)
                ->where('machine_id', $row->engine_id)
                ->whereDate('test_date', $dateString)
                ->exists();
    }

    private function isHar5s5rCompleted(Model $row, int $unitId, int $year, int $month, int $day): bool
    {
        if (isset($row->realisasi) && self::cellValue($row->realisasi, $day) !== null) {
            return true;
        }

        $sameDay = fn (Builder $query): Builder => $query->where('unit_id', $unitId)->where('year', $year)->where('month', $month)->where('day', $day);

        return $sameDay(HarProgram5s5rItem::query())->exists()
            || $sameDay(HarProgram5s5rEvidence::query())->exists();
    }

    private function isHarMeetingCompleted(Model $row, int $unitId, int $day, string $dateString): bool
    {
        if (isset($row->realisasi) && self::cellValue($row->realisasi, $day) !== null) {
            return true;
        }

        return HarDailyMeeting::query()
            ->where('unit_id', $unitId)
            ->whereDate('tanggal', $dateString)
            ->exists();
    }

    private function isPdm5s5rCompleted(Model $row, int $unitId, int $year, int $month, int $day, string $dateString): bool
    {
        if (isset($row->realisasi) && self::cellValue($row->realisasi, $day) !== null) {
            return true;
        }

        return PdmFormDocument::query()
            ->where('unit_id', $unitId)
            ->where('form', 'checklist-5s5r')
            ->where('year', $year)
            ->where('month', $month)
            ->get(['subject', 'header', 'updated_at'])
            ->contains(function (PdmFormDocument $doc) use ($dateString): bool {
                if (trim((string) $doc->subject) === $dateString) {
                    return true;
                }

                $headerDate = trim((string) ($doc->header['tanggal'] ?? ''));
                if ($headerDate === $dateString) {
                    return true;
                }

                return $doc->updated_at !== null
                    && $doc->updated_at->copy()->timezone(PresenceRecorder::TIMEZONE)->toDateString() === $dateString;
            });
    }

    private function isLogistikSheetCompleted(
        Model $row,
        string $inputSheetKey,
        int $unitId,
        int $year,
        int $month,
        int $day,
        string $dateString,
        bool $checkDayCell,
    ): bool {
        if ($row instanceof LogistikJadwalRow && strtoupper((string) self::cellValue($row->days, $day)) === 'D') {
            return true;
        }

        $query = LogistikJadwalRow::query()
            ->where('unit_id', $unitId)
            ->where('jadwal', $inputSheetKey)
            ->where('year', $year)
            ->where('month', $month);

        $rows = $query->get(['days', 'updated_at']);

        if ($rows->contains(fn (LogistikJadwalRow $r): bool => self::cellValue($r->days, $day) !== null)) {
            return true;
        }

        return ! $checkDayCell && $rows
            ->contains(fn (LogistikJadwalRow $r): bool => $r->updated_at !== null
                && $r->updated_at->copy()->timezone(PresenceRecorder::TIMEZONE)->toDateString() === $dateString);
    }

    private function isOperasi5s5rCompleted(
        Model $row,
        ?User $user,
        ?Employee $employee,
        ?string $regu,
        int $unitId,
        int $year,
        int $month,
        int $day,
        string $dateString,
    ): bool {
        if ($row instanceof Operasi5s5rJadwal && self::cellValue($row->realisasi, $day) !== null) {
            return true;
        }

        if ($regu !== null) {
            $hasReguRealisasi = Operasi5s5rJadwal::query()
                ->where('unit_id', $unitId)
                ->where('year', $year)
                ->where('month', $month)
                ->where('shift', $regu)
                ->get(['realisasi'])
                ->contains(fn (Operasi5s5rJadwal $r): bool => self::cellValue($r->realisasi, $day) !== null);

            if ($hasReguRealisasi) {
                return true;
            }
        }

        $scheduledShift = $employee !== null ? $this->scheduledShiftName($employee->id, $dateString) : null;

        $itemQuery = OperasiProgram5s5rItem::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->where('day', $day);

        $evidQuery = OperasiProgram5s5rEvidence::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->where('day', $day);

        $scopeCheck = function ($q) use ($user, $scheduledShift, $unitId, $regu): void {
            $hasCondition = false;

            if ($user !== null) {
                $q->where('input_by', $user->id);
                $hasCondition = true;
            }

            if ($scheduledShift !== null) {
                $hasCondition ? $q->orWhere('shift', $scheduledShift) : $q->where('shift', $scheduledShift);
                $hasCondition = true;
            }

            if ($regu !== null) {
                $reguUserIds = $this->reguUserIds($unitId, $regu);
                if ($reguUserIds !== []) {
                    $hasCondition ? $q->orWhereIn('input_by', $reguUserIds) : $q->whereIn('input_by', $reguUserIds);
                    $hasCondition = true;
                }
            }

            if (! $hasCondition) {
                $q->whereRaw('1 = 0');
            }
        };

        return $itemQuery->where($scopeCheck)->exists()
            || $evidQuery->where($scopeCheck)->exists();
    }

    /**
     * Jadwal Patrol Check Operasi: done when the day is ticked on the row or
     * the regu has a Patrol Check Mesin input that day ({@see PatrolCheckJadwalSync}).
     */
    private function isOperasiPatrolCompleted(Model $row, ?string $regu, int $unitId, Carbon $date): bool
    {
        if ($row instanceof OperasiPatrolCheckJadwal && self::cellValue($row->realisasi, $date->day) !== null) {
            return true;
        }

        $regu ??= $row instanceof OperasiPatrolCheckJadwal ? $row->regu : null;
        if ($regu === null) {
            return false;
        }

        $code = $row instanceof OperasiPatrolCheckJadwal ? self::cellValue($row->rencana, $date->day) : null;

        if (app(PatrolCheckJadwalSync::class)->isDone($unitId, $date, $regu, $code)) {
            return true;
        }

        // Not due while every machine of the unit was stopped during the shift (status mesin, user 2026-12-22).
        $this->patrolMachineState ??= app(PatrolCheckMachineState::class);

        return $this->patrolMachineState->noMachineRunning($unitId, $date, $code);
    }

    private function isOperasiFlmCompleted(
        ?string $regu,
        ?User $user,
        int $unitId,
        int $year,
        int $month,
        int $day,
        string $dateString,
    ): bool {
        $hasJadwalMark = OperasiFlmJadwal::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->where('section', 'rutin')
            ->where('row_type', 'mark')
            ->get(['days'])
            ->contains(fn (OperasiFlmJadwal $r): bool => self::cellValue($r->days, $day) !== null);

        if ($hasJadwalMark) {
            return true;
        }

        $reguUserIds = $regu !== null
            ? $this->reguUserIds($unitId, $regu)
            : ($user !== null ? [$user->id] : []);
        if ($user !== null && ! in_array($user->id, $reguUserIds, true)) {
            $reguUserIds[] = $user->id;
        }

        if ($reguUserIds === [] && $regu === null) {
            return false;
        }

        return OperasiFlmMonitoring::query()
            ->where('unit_id', $unitId)
            ->whereDate('tanggal', $dateString)
            ->where(function ($q) use ($reguUserIds, $regu): void {
                $hasCondition = false;
                if ($reguUserIds !== []) {
                    $q->whereIn('input_by', $reguUserIds)
                        ->orWhereIn('reported_by', $reguUserIds);
                    $hasCondition = true;
                }

                if ($regu !== null) {
                    $hasCondition
                        ? $q->orWhere('reporter_shift', 'like', "%Regu {$regu}%")
                        : $q->where('reporter_shift', 'like', "%Regu {$regu}%");
                }
            })
            ->exists();
    }

    private function isOperasiMeetingShiftCompleted(
        Model $row,
        ?string $regu,
        int $unitId,
        int $year,
        int $month,
        int $day,
        string $dateString,
    ): bool {
        $rowLabel = $row instanceof OperasiMeetingShiftJadwal ? strtoupper(trim($row->label)) : '';
        $periodHint = match (true) {
            str_contains($rowLabel, 'PAGI') => 'PAGI',
            str_contains($rowLabel, 'SORE') => 'SORE',
            str_contains($rowLabel, 'MALAM') => 'MALAM',
            default => null,
        };

        $markRows = OperasiMeetingShiftJadwal::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->where('row_type', 'mark')
            ->get(['label', 'days']);

        if ($periodHint !== null) {
            $matchingMarks = $markRows->filter(fn (OperasiMeetingShiftJadwal $r): bool => str_contains(strtoupper($r->label), $periodHint));
            if ($matchingMarks->isNotEmpty()) {
                $markRows = $matchingMarks;
            }
        }

        if ($markRows->contains(fn (OperasiMeetingShiftJadwal $r): bool => self::cellValue($r->days, $day) !== null)) {
            return true;
        }

        if ($regu === null) {
            return false;
        }

        return OperatorMutasi::query()
            ->where('unit_id', $unitId)
            ->whereDate('tanggal', $dateString)
            ->where(fn ($q) => $q->where('regu_penyerah', $regu)->orWhere('regu_penerima', $regu))
            ->exists();
    }

    private function isOperasiInventarisCompleted(
        Model $row,
        int $unitId,
        int $year,
        int $month,
        int $day,
        string $dateString,
    ): bool {
        if (isset($row->realisasi) && self::cellValue($row->realisasi, $day) !== null) {
            return true;
        }

        return OperasiMaterialPeralatan::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->whereDate('checked_at', $dateString)
            ->exists();
    }

    private function isHarPatrolCompleted(
        Model $row,
        int $unitId,
        int $year,
        int $month,
        int $day,
    ): bool {
        if (isset($row->realisasi) && self::cellValue($row->realisasi, $day) !== null) {
            return true;
        }

        return HarLembarRow::query()
            ->where('unit_id', $unitId)
            ->where('lembar', 'patrol-check-pemeliharaan')
            ->where('year', $year)
            ->where('month', $month)
            ->get(['cells'])
            ->contains(fn (HarLembarRow $r): bool => self::cellValue($r->cells['main'] ?? null, $day) !== null);
    }

    private function isPdmPatrolCompleted(
        int $unitId,
        int $year,
        int $month,
        string $dateString,
    ): bool {
        return PdmFormDocument::query()
            ->where('unit_id', $unitId)
            ->whereIn('form', ['patrol-check-pdm', 'checklist-patrol-check', 'checklist-patrol-check-pdm'])
            ->where('year', $year)
            ->where('month', $month)
            ->get(['subject', 'header', 'updated_at'])
            ->contains(function (PdmFormDocument $doc) use ($dateString): bool {
                if (trim((string) $doc->subject) === $dateString) {
                    return true;
                }

                $headerDate = trim((string) ($doc->header['tanggal'] ?? ''));
                if ($headerDate === $dateString) {
                    return true;
                }

                $patrolDate = trim((string) ($doc->header['tanggal_patroli'] ?? ''));
                if ($patrolDate === $dateString) {
                    return true;
                }

                return $doc->updated_at !== null
                    && $doc->updated_at->copy()->timezone(PresenceRecorder::TIMEZONE)->toDateString() === $dateString;
            });
    }

    private function scheduledShiftName(int $employeeId, string $dateString): ?string
    {
        $entry = WorkScheduleEntry::query()
            ->with('attendanceCode')
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', $dateString)
            ->first();

        $code = $entry?->attendanceCode;
        if ($code === null || ! $code->hitung_hadir) {
            return null;
        }

        $short = strtoupper(trim($code->code));
        $label = trim($code->label);

        return match (true) {
            $short === 'P' || strcasecmp($label, 'Pagi') === 0 => 'Pagi',
            $short === 'S' || strcasecmp($label, 'Sore') === 0 => 'Sore',
            $short === 'M' || strcasecmp($label, 'Malam') === 0 => 'Malam',
            default => null,
        };
    }

    /**
     * @return list<int>
     */
    private function reguUserIds(int $unitId, string $regu): array
    {
        return Employee::query()
            ->where('unit_id', $unitId)
            ->where('is_active', true)
            ->where('regu', $regu)
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $table
     * @return array{
     *     id: string,
     *     table_key: string,
     *     module: string,
     *     module_label: string,
     *     label: string,
     *     title: string,
     *     unit_id: int,
     *     unit_name: string,
     *     date: string,
     *     assignment_type: 'personal'|'regu',
     *     regu: string|null,
     *     leader_name: string|null,
     *     requires_input: bool,
     *     completed: bool,
     *     action_label: string|null,
     *     url: string|null,
     *     forms: list<array{slug: string, label: string, done: bool, url: string|null}>,
     * }
     */
    private function buildTaskPayload(
        array $table,
        string $moduleLabel,
        string $title,
        int $unitId,
        string $unitName,
        Carbon $date,
        string $assignmentType,
        ?string $regu,
        ?string $leaderName,
        bool $requiresInput,
        bool $completed,
        User $user,
        ?Model $row = null,
        array $details = [],
    ): array {
        [$url, $actionLabel] = $this->resolveUrlAndLabel($user, $table, $unitId, $date);

        // P0 - P5 (user, 2026-12-11): the Formulir Pemeliharaan due with the day's P1–P5; the task stays open until they are saved too.
        $forms = $table['key'] === 'har:p0-p5'
            ? P0P5Formulir::forTask($details[0] ?? null, $unitId, $row?->getAttribute('machine_id'), $date->toDateString(), $user)
            : [];
        if ($forms !== [] && collect($forms)->contains(fn (array $form): bool => ! $form['done'])) {
            $completed = false;
        }

        return [
            'id' => $table['key'].':'.$unitId.':'.substr(md5($title), 0, 8),
            'table_key' => $table['key'],
            'module' => $table['module'],
            'module_label' => $moduleLabel,
            'label' => $table['label'],
            'title' => $title,
            'unit_id' => $unitId,
            'unit_name' => $unitName,
            'date' => $date->toDateString(),
            'assignment_type' => $assignmentType,
            'regu' => $regu,
            'leader_name' => $leaderName,
            'requires_input' => $requiresInput,
            'completed' => $completed,
            'action_label' => $actionLabel,
            'url' => $url,
            'forms' => $forms,
        ];
    }

    /**
     * Prefer the direct field-input route when the user holds any action permission;
     * otherwise fall back to the jadwal view route when the user holds {module}.input.view.
     *
     * @param  array<string, mixed>  $table
     * @return array{0: string|null, 1: string|null}
     */
    private function resolveUrlAndLabel(User $user, array $table, int $unitId, Carbon $date): array
    {
        if (! $user->canAccessUnit($unitId)) {
            return [null, null];
        }

        $action = $table['action'] ?? null;
        if (is_array($action)) {
            $allowed = collect($action['permissions'] ?? [])->contains(fn ($perm): bool => $user->hasPermissionTo($perm));
            if ($allowed) {
                $params = [
                    ...($action['params'] ?? []),
                    'unit_id' => $unitId,
                    'month' => $date->month,
                    'year' => $date->year,
                ];
                if (! empty($action['pass_day'])) {
                    $params['day'] = $date->day;
                }
                if (! empty($action['pass_date'])) {
                    $params['tanggal'] = $date->toDateString();
                }

                return [route($action['route'], $params, false), $action['label'] ?? 'Kerjakan'];
            }
        }

        [, , $viewPermission] = ScheduleCatalog::MODULES[$table['module']];
        if ($user->hasPermissionTo($viewPermission)) {
            ['year' => $periodYear, 'month' => $periodMonth] = self::periodFor($table, $date);
            $url = route($table['route'], [
                ...($table['route_params'] ?? []),
                'unit_id' => $unitId,
                'month' => $periodMonth,
                'year' => $periodYear,
            ], false);

            return [$url, 'Buka Jadwal'];
        }

        return [null, null];
    }

    /**
     * @param  list<array<string, mixed>>  $tasks
     * @return list<array<string, mixed>>
     */
    private function deduplicateAndSort(array $tasks): array
    {
        $unique = collect($tasks)->unique('id')->values()->all();

        usort($unique, function (array $a, array $b): int {
            $rank = fn (array $t): int => match (true) {
                $t['requires_input'] && ! $t['completed'] => 0,
                ! $t['requires_input'] => 1,
                default => 2,
            };

            return ($rank($a) <=> $rank($b))
                ?: strcmp($a['module'], $b['module'])
                ?: strcmp($a['label'], $b['label']);
        });

        return $unique;
    }
}
