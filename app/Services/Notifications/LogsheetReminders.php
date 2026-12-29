<?php

namespace App\Services\Notifications;

use App\Enums\MachineStatus;
use App\Enums\NotificationCategory;
use App\Enums\PermissionName;
use App\Http\Controllers\Operator\LogsheetController;
use App\Models\Employee;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\User;
use App\Models\WorkScheduleEntry;
use App\Notifications\ReminderNotification;
use App\Services\AccessControl;
use App\Services\Operator\PresenceRecorder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Hourly Logsheet Operator reminders (user, 2026-12-11): while an operator is
 * on duty by their Jadwal Shift, every reading hour of their unit's logsheet
 * templates (each lembar at its own interval: every hour, every 2 hours, …)
 * becomes a reminder from its time until it locks (LOCK_AFTER_MINUTES), as long
 * as the reading is not filled and the machine is OPS. Shown as a panel on
 * every page (pendingFor → prop `logsheetAlert`) and pushed once per hour by
 * notifications:send-reminders (run).
 *
 * In the last minutes before an hour locks (user, 2026-12-22; how many comes
 * from {@see ReminderSettings}, like when a reading counts as late)
 * the panel and one more push warn that it is about to lock: fill it, or
 * update the status mesin when the machine is not operating (a non-OPS status
 * ends the reminder). A lembar that never locks (`always_open`) has no such
 * warning.
 */
class LogsheetReminders
{
    public function __construct(private ReminderSender $sender, private ReminderSettings $settings) {}

    /**
     * Push one reminder per reading hour to every on-duty operator who still
     * owes it. Returns how many were sent.
     */
    public function run(Carbon $now): int
    {
        if (! $this->settings->through(ReminderSettings::LOGSHEET, 'bell')) {
            return 0;
        }

        $local = $now->copy()->timezone(PresenceRecorder::TIMEZONE);

        $userIds = WorkScheduleEntry::query()
            ->whereDate('work_date', '>=', $local->copy()->startOfDay()->subDay()->toDateString())
            ->whereDate('work_date', '<=', $local->toDateString())
            ->whereHas('attendanceCode', fn ($q) => $q->where('hitung_hadir', true)->whereNotNull('jam_mulai'))
            ->whereHas('employee', fn ($q) => $q->where('is_active', true)->whereNotNull('user_id')->tap(fn ($q) => app(AccessControl::class)->withoutClosedUnits($q)))
            ->with('employee:id,user_id')
            ->get()
            ->map(fn (WorkScheduleEntry $entry): int => (int) $entry->employee->user_id)
            ->unique();

        $sent = 0;

        foreach (User::query()->whereIn('id', $userIds)->where('is_active', true)->get() as $user) {
            $pending = $this->pendingFor($user, $now);

            if ($pending === null) {
                continue;
            }

            // One push per reading hour (the newest one due), whatever lembar are in it.
            $slotAt = $pending['items'][0]['due_at'];
            if ($this->sender->send($user, $this->reminder($pending, "logsheet:{$slotAt}"))) {
                $sent++;
            }

            // One more push per hour about to lock: fill it or update the status mesin.
            $closing = $pending['closing'];
            if ($closing !== null && $this->sender->send($user, $this->reminder([...$closing, 'unit_id' => $pending['unit_id']], "logsheet-closing:{$closing['due_at']}"))) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * The push of a panel: the same words.
     *
     * @param  array{title: string, message: string, url: string, unit_id: int}  $panel
     */
    private function reminder(array $panel, string $key): ReminderNotification
    {
        return new ReminderNotification(
            NotificationCategory::Jadwal,
            'operator',
            $panel['title'],
            $panel['message'],
            $panel['url'],
            $key,
            setting: ReminderSettings::LOGSHEET,
            unitId: $panel['unit_id'],
            personal: true,
        );
    }

    /**
     * The logsheet readings the user should fill right now, newest hour first;
     * null when none is due (not on duty, no write permission, all filled).
     *
     * @return array{
     *     unit_id: int,
     *     title: string,
     *     message: string,
     *     url: string,
     *     late: bool,
     *     key: string,
     *     closing: array{title: string, message: string, url: string, slot: string, due_at: string, deadline: string}|null,
     *     items: list<array{engine_id: int, machine: string, sheet_key: string, sheet: string, interval: string|null, slot: string, log_date: string, due_at: string, deadline: string, late: bool, closing: bool, url: string}>
     * }|null
     */
    public function pendingFor(User $user, CarbonInterface $now): ?array
    {
        if (! $this->settings->active(ReminderSettings::LOGSHEET)
            || ! $user->is_active || $user->isSuperAdmin() || ! $user->hasPermissionTo(PermissionName::OperatorLogsheetWrite)) {
            return null;
        }

        $employee = Employee::query()->where('user_id', $user->id)->where('is_active', true)->with('unit:id,name')->first(['id', 'unit_id']);

        if ($employee === null || $employee->unit_id === null) {
            return null;
        }

        $local = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE);

        if (! $this->onDuty($employee, $local)) {
            return null;
        }

        $machines = Machine::query()->where('unit_id', $employee->unit_id)->where('is_active', true)->orderBy('name')
            ->get(['id', 'name', 'logsheet_template_id']);

        if ($machines->isEmpty()) {
            return null;
        }

        $today = $local->copy()->startOfDay();
        $dates = [$today->copy()->subDay()->toDateString(), $today->toDateString()];
        $logsheets = OperatorLogsheet::query()
            ->whereIn('engine_id', $machines->pluck('id'))
            ->where(fn ($q) => collect($dates)->each(fn (string $date) => $q->orWhereDate('log_date', $date)))
            ->get(['id', 'engine_id', 'log_date', 'machine_status'])
            ->keyBy(fn (OperatorLogsheet $l): string => $l->engine_id.'|'.$l->log_date->toDateString());

        // A day without a logsheet yet keeps the machine's last known status (a standby machine
        // stays RSH overnight), so it is not reminded as if it were operating (user, 2026-12-11).
        $lastDates = OperatorLogsheet::query()
            ->selectRaw('engine_id, max(log_date) as last_date')
            ->whereIn('engine_id', $machines->pluck('id'))
            ->whereDate('log_date', '<', $dates[0])
            ->groupBy('engine_id');
        $carried = OperatorLogsheet::query()
            ->joinSub($lastDates, 'last', fn ($join) => $join->on('operator_logsheets.engine_id', '=', 'last.engine_id')->on('operator_logsheets.log_date', '=', 'last.last_date'))
            ->get(['operator_logsheets.engine_id', 'operator_logsheets.machine_status'])
            ->mapWithKeys(fn (OperatorLogsheet $l): array => [(int) $l->engine_id => $l->currentMachineStatus()]);

        $templates = LogsheetTemplate::query()->get()->keyBy('id');
        $default = $templates->first(fn (LogsheetTemplate $t): bool => $t->is_default);
        $due = [];

        foreach ($machines as $machine) {
            $template = $templates->get($machine->logsheet_template_id) ?? $default;
            $sheets = $template?->sheetList()
                ?? [['key' => LogsheetTemplate::SINGLE_SHEET, 'name' => 'Logsheet', 'interval' => null, 'slots' => LogsheetTemplate::DEFAULT_SLOTS, 'summary' => false]];

            $lastStatus = $carried->get($machine->id, MachineStatus::Ops);

            foreach ($dates as $date) {
                $logsheet = $logsheets->get($machine->id.'|'.$date);

                // Only an operating machine is reminded (a logsheet not marked is OPS; a day not
                // started yet keeps the last status) — or a lembar the template keeps filling in
                // that status (fill_statuses, Super Admin: "Tetap diisi saat RSH", e.g. CCR 2 Poasia).
                $status = $logsheet?->currentMachineStatus() ?? $lastStatus;
                $lastStatus = $status;

                foreach ($sheets as $sheet) {
                    if ($sheet['summary'] || ! LogsheetTemplate::sheetAllows($sheet, $status)) {
                        continue;
                    }

                    foreach ($sheet['slots'] as $slot) {
                        $at = $this->slotAt($date, $slot);
                        $deadline = $at?->copy()->addMinutes(LogsheetController::LOCK_AFTER_MINUTES);

                        if ($at === null || $local->lessThan($at) || $local->greaterThanOrEqualTo($deadline)) {
                            continue;
                        }

                        $due[] = [
                            'machine' => $machine,
                            'template' => $template,
                            'logsheet' => $logsheet,
                            'sheet' => $sheet,
                            'slot' => $slot,
                            'log_date' => $date,
                            'at' => $at,
                            'deadline' => $deadline,
                        ];
                    }
                }
            }
        }

        $lateAfter = $this->settings->number(ReminderSettings::LOGSHEET, 'late_after_minutes');
        $closingWithin = $this->settings->number(ReminderSettings::LOGSHEET, 'closing_within_minutes');

        $items = collect($due)
            ->reject(fn (array $d): bool => $d['logsheet'] !== null && $this->filled($d['logsheet'], $d['template'], $d['sheet']['key'], $d['slot']))
            ->sortBy([fn (array $a, array $b): int => $b['at'] <=> $a['at'], fn (array $a, array $b): int => strcmp($a['machine']->name, $b['machine']->name), fn (array $a, array $b): int => strcmp($a['sheet']['key'], $b['sheet']['key'])])
            ->map(fn (array $d): array => [
                'engine_id' => (int) $d['machine']->id,
                'machine' => (string) $d['machine']->name,
                'sheet_key' => $d['sheet']['key'],
                'sheet' => $d['sheet']['name'],
                'interval' => $d['sheet']['interval'],
                'slot' => $d['slot'],
                'log_date' => $d['log_date'],
                'due_at' => $d['at']->format('Y-m-d H:i'),
                'deadline' => $d['deadline']->format('H:i'),
                'late' => $local->greaterThanOrEqualTo($d['at']->copy()->addMinutes($lateAfter)),
                'closing' => ! ($d['sheet']['always_open'] ?? false)
                    && $local->greaterThanOrEqualTo($d['deadline']->copy()->subMinutes($closingWithin)),
                'url' => route('operator.logsheet.index', [
                    'unit_id' => $employee->unit_id,
                    'engine_id' => $d['machine']->id,
                    'log_date' => $d['log_date'],
                    'lembar' => $d['sheet']['key'],
                ], false),
            ])
            ->values()
            ->all();

        if ($items === []) {
            return null;
        }

        $newest = $items[0];
        $machinesDue = collect($items)->pluck('machine')->unique()->values();
        $late = collect($items)->contains('late', true);
        $about = ['nama' => $user->name, 'unit' => $employee->unit?->name];
        $text = $this->settings->text(ReminderSettings::LOGSHEET, 'jam', [
            ...$about,
            'jam' => $newest['slot'],
            'jumlah' => count($items),
            'mesin' => $machinesDue->implode(', '),
            'batas' => $newest['deadline'],
        ]);

        return [
            'unit_id' => (int) $employee->unit_id,
            'title' => $text['title'],
            'message' => $text['body'],
            'url' => $newest['url'],
            'late' => $late,
            'key' => $newest['due_at'],
            'closing' => $this->closingWarning($items, $about),
            'items' => $items,
        ];
    }

    /**
     * The warning for the hour that locks first, when it is about to lock.
     *
     * @param  list<array{machine: string, slot: string, due_at: string, deadline: string, closing: bool, url: string}>  $items
     * @param  array{nama: string, unit: string|null}  $about
     * @return array{title: string, message: string, url: string, slot: string, due_at: string, deadline: string}|null
     */
    private function closingWarning(array $items, array $about): ?array
    {
        $closing = collect($items)->where('closing', true)->sortBy('due_at')->values();
        if ($closing->isEmpty()) {
            return null;
        }

        $first = $closing->first();
        $sameHour = $closing->where('due_at', $first['due_at']);
        $text = $this->settings->text(ReminderSettings::LOGSHEET, 'terkunci', [
            ...$about,
            'jam' => $first['slot'],
            'jumlah' => $sameHour->count(),
            'mesin' => $sameHour->pluck('machine')->unique()->implode(', '),
            'batas' => $first['deadline'],
        ]);

        return [
            'title' => $text['title'],
            'message' => $text['body'],
            'url' => $first['url'],
            'slot' => $first['slot'],
            'due_at' => $first['due_at'],
            'deadline' => $first['deadline'],
        ];
    }

    /** Whether the employee is inside a working shift of their Jadwal Shift right now. */
    private function onDuty(Employee $employee, Carbon $local): bool
    {
        $attendance = app(AttendanceReminders::class);

        return WorkScheduleEntry::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $local->copy()->startOfDay()->subDay()->toDateString())
            ->whereDate('work_date', '<=', $local->toDateString())
            ->whereHas('attendanceCode', fn ($q) => $q->where('hitung_hadir', true)->whereNotNull('jam_mulai'))
            ->with('attendanceCode')
            ->get()
            ->contains(function (WorkScheduleEntry $entry) use ($attendance, $local): bool {
                [$start, $end] = $attendance->shiftWindow($entry->work_date->toDateString(), $entry->attendanceCode);

                return $local->greaterThanOrEqualTo($start) && $local->lessThan($end);
            });
    }

    /** Whether a reading of this lembar was typed at the slot. */
    private function filled(OperatorLogsheet $logsheet, ?LogsheetTemplate $template, string $sheetKey, string $slot): bool
    {
        $parameterIds = $this->sheetParameters($template, $sheetKey);

        return $this->readingsOf($logsheet)
            ->filter(fn (OperatorLogsheetReading $r): bool => substr((string) $r->time_slot, 0, 5) === $slot)
            ->filter(fn (OperatorLogsheetReading $r): bool => $parameterIds->contains((int) $r->parameter_id))
            ->contains(fn (OperatorLogsheetReading $r): bool => $r->value !== null || ($r->value_text !== null && $r->value_text !== ''));
    }

    /** @var array<int, Collection<int, OperatorLogsheetReading>> */
    private array $readings = [];

    /** @var array<string, Collection<int, int>> */
    private array $parameters = [];

    /**
     * @return Collection<int, OperatorLogsheetReading>
     */
    private function readingsOf(OperatorLogsheet $logsheet): Collection
    {
        return $this->readings[$logsheet->id] ??= OperatorLogsheetReading::query()
            ->where('logsheet_id', $logsheet->id)
            ->get(['id', 'logsheet_id', 'time_slot', 'parameter_id', 'value', 'value_text']);
    }

    /**
     * @return Collection<int, int>
     */
    private function sheetParameters(?LogsheetTemplate $template, string $sheetKey): Collection
    {
        return $this->parameters[($template?->id ?? 0).'|'.$sheetKey] ??= LogsheetParameter::query()
            ->when($template === null, fn ($q) => $q->ofTemplate(null), fn ($q) => $q->ofSheet($template, $sheetKey))
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id);
    }

    /** The moment (WITA) of a reading hour; "24:00" is midnight after the log date. */
    private function slotAt(string $date, string $slot): ?Carbon
    {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', trim($slot), $match) !== 1) {
            return null;
        }

        return Carbon::parse($date, PresenceRecorder::TIMEZONE)->startOfDay()->addHours((int) $match[1])->addMinutes((int) $match[2]);
    }
}
