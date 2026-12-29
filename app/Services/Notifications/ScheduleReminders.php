<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Models\Employee;
use App\Models\HarDailyMeeting;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkScheduleEntry;
use App\Notifications\ReminderNotification;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Scheduled reminders for each module's jadwal:
 * - a morning digest per module & unit of today's jadwal, once per day from each
 *   user's digest time until the end of the daily reminders, to accounts
 *   with {module}.input.write at a unit they can access;
 * - personal & regu duty reminders (employee_id, regu A–D cells, or row shift):
 *   standby duties (on call / piket on call) remind once per day, while tasks
 *   requiring field input (5S5R, FLM, Patrol Check, etc.) remind at shift start
 *   (or digest_time) and repeat until the input is recorded.
 * The hours, the repeat and the switches come from {@see ReminderSettings}.
 */
class ScheduleReminders
{
    public function __construct(
        private ScheduleCatalog $catalog,
        private ReminderSender $sender,
        private ScheduleTaskTracker $tracker,
        private AttendanceReminders $attendance,
        private ReminderSettings $settings,
    ) {}

    /**
     * Returns how many reminders were sent.
     */
    public function run(Carbon $now): int
    {
        $local = $now->copy()->timezone(PresenceRecorder::TIMEZONE);
        $date = $local->copy()->startOfDay();
        $clock = $local->format('H:i');
        // No daily reminder after this time, e.g. when the server was down in the morning.
        $digestUntil = $this->settings->time(ReminderSettings::GENERAL, 'digest_until');

        $eligibleUsers = User::query()
            ->where('is_active', true)
            ->withOpenAccess()
            ->get()
            ->filter(fn (User $user): bool => ! $user->isSuperAdmin() && $user->wantsNotification(NotificationCategory::Jadwal))
            ->values();

        if ($eligibleUsers->isEmpty()) {
            return 0;
        }

        $sent = 0;

        // 1. Morning module digest.
        if ($this->settings->through(ReminderSettings::DIGEST, 'bell') && $clock < $digestUntil) {
            $dueDigestUsers = $eligibleUsers
                ->filter(fn (User $user): bool => $clock >= $user->digestTime())
                ->values();
            // A tembusan does not wait for somebody of the unit to be due.
            $copiesDue = $clock >= $this->settings->time(ReminderSettings::GENERAL, 'digest_time');

            if ($dueDigestUsers->isNotEmpty() || $copiesDue) {
                ['units' => $byUnit] = $this->plan($date);
                $unitNames = Unit::query()
                    ->whereIn('id', collect($byUnit)->flatMap(fn (array $units) => array_keys($units))->unique())
                    ->pluck('name', 'id');

                foreach ($byUnit as $module => $units) {
                    [$moduleLabel, $writePermission, , $hubRoute] = ScheduleCatalog::module($module);

                    foreach ($units as $unitId => $items) {
                        $recipients = $dueDigestUsers->filter(
                            fn (User $user): bool => $user->hasPermissionTo($writePermission) && $user->canAccessUnit($unitId),
                        );

                        if ($recipients->isEmpty() && ! $copiesDue) {
                            continue;
                        }

                        $urls = collect($items)->pluck('url')->unique();
                        $reminder = $this->settings->compose(
                            ReminderSettings::DIGEST, 'ringkasan',
                            [
                                'bidang' => $moduleLabel,
                                'unit' => $unitNames[$unitId] ?? 'Unit',
                                'tanggal' => $date->locale('id')->isoFormat('D MMMM YYYY'),
                                'jumlah' => count($items),
                                'daftar' => $this->digestList($items),
                            ],
                            NotificationCategory::Jadwal,
                            $module,
                            $urls->count() === 1 ? $urls->first() : route($hubRoute, ['unit_id' => $unitId, 'month' => $date->month, 'year' => $date->year], false),
                            "jadwal:{$module}:{$unitId}:{$date->toDateString()}",
                            (int) $unitId,
                        );

                        $sent += $this->sender->sendToAll($recipients, $reminder, fn (User $user): bool => $user->hasPermissionTo($writePermission) && $user->canAccessUnit($unitId));
                    }
                }
            }
        }

        if (! $this->settings->through(ReminderSettings::DUTY, 'bell')) {
            return $sent;
        }

        // 2. Personal & regu duty reminders (shift-aware + periodic repeat until completed).
        $repeatMinutes = $this->settings->number(ReminderSettings::DUTY, 'repeat_minutes');
        $dutyUntil = $this->settings->time(ReminderSettings::DUTY, 'until_time');
        $eligibleById = $eligibleUsers->keyBy('id');
        $shiftWindows = $this->shiftWindowsFor($eligibleUsers, $date);

        foreach ($this->catalog->tables() as $table) {
            $duties = $this->tracker->dutiesForTableOnDate($table, $date);

            foreach ($duties as [$recipient, $task]) {
                $user = $eligibleById->get($recipient->id);
                if (! $user instanceof User) {
                    continue;
                }

                // Standby duties (Piket On Call, On Call K3L): one daily reminder.
                if (! $task['requires_input']) {
                    if ($clock >= $digestUntil || $clock < $user->digestTime()) {
                        continue;
                    }

                    $sent += $this->sender->send($user, $this->dutyReminder('siaga', $task,
                        'jadwal-pribadi:'.$task['module'].':'.Str::slug($task['label']).':'.$date->toDateString(),
                    )) ? 1 : 0;

                    continue;
                }

                // Input-required duties stop immediately once field input / realisation is recorded.
                if ($task['completed']) {
                    continue;
                }

                [$windowStart, $windowEnd] = $shiftWindows[$user->id] ?? [
                    Carbon::parse($date->toDateString().' '.$user->digestTime(), PresenceRecorder::TIMEZONE),
                    Carbon::parse($date->toDateString().' '.$dutyUntil, PresenceRecorder::TIMEZONE),
                ];

                if (! $local->betweenIncluded($windowStart, $windowEnd)) {
                    continue;
                }

                $slot = intdiv((int) $windowStart->diffInMinutes($local), $repeatMinutes);
                $baseKey = 'jadwal-pribadi:'.$task['module'].':'.Str::slug($task['label']).':'.$date->toDateString();
                $key = $slot === 0 ? $baseKey : "{$baseKey}:r{$slot}";

                $sent += $this->sender->send($user, $this->dutyReminder($slot === 0 ? 'mulai' : 'ulang', $task, $key)) ? 1 : 0;
            }
        }

        return $sent;
    }

    /**
     * @param  array<string, mixed>  $task  of {@see ScheduleTaskTracker}
     */
    private function dutyReminder(string $message, array $task, string $key): ReminderNotification
    {
        return $this->settings->compose(ReminderSettings::DUTY, $message, self::aboutDuties([$task]),
            NotificationCategory::Jadwal, $task['module'], $task['url'], $key, (int) $task['unit_id']);
    }

    /**
     * The panel "belum diinput" on every page but the Beranda, for the tasks of
     * today still without input (null = none, or switched off).
     *
     * @param  list<array<string, mixed>>  $tasks  {@see ScheduleTaskTracker::forUser()}
     * @return array{title: string, message: string}|null
     */
    public function panelFor(User $user, array $tasks): ?array
    {
        $open = array_values(array_filter($tasks, fn (array $task): bool => $task['requires_input'] && ! $task['completed']));

        if ($open === [] || ! $this->settings->shows(ReminderSettings::DUTY, $user)) {
            return null;
        }

        $text = $this->settings->text(ReminderSettings::DUTY, count($open) === 1 ? 'panel_satu' : 'panel_banyak', ['nama' => $user->name, ...self::aboutDuties($open)]);

        return ['title' => $text['title'], 'message' => $text['body']];
    }

    /**
     * The codes of the texts about duties; most of them are of the first one.
     *
     * @param  non-empty-list<array<string, mixed>>  $tasks
     * @return array<string, string|int|null>
     */
    private static function aboutDuties(array $tasks): array
    {
        $first = $tasks[0];
        $names = array_map(fn (array $task): string => $task['label'].($task['regu'] ? " (Regu {$task['regu']})" : ''), array_slice($tasks, 0, 3));

        return [
            'tugas' => $first['label'],
            'bidang' => $first['module_label'],
            'unit' => $first['unit_name'],
            'rincian' => $first['title'],
            'pelaksana' => $first['assignment_type'] === 'regu' ? "Regu {$first['regu']}" : 'Anda',
            'leader_shift' => $first['leader_name'],
            'jumlah' => count($tasks),
            'daftar' => implode(', ', $names).(count($tasks) > 3 ? ' +'.(count($tasks) - 3).' lainnya' : ''),
        ];
    }

    /**
     * Everything planned on a date: per module & unit, and per employee for
     * personal duties.
     *
     * @return array{
     *     units: array<string, array<int, list<array{label: string, title: string, url: string}>>>,
     *     personal: array<int, list<array{module: string, label: string, title: string, url: string, unit_id: int}>>
     * }
     */
    public function plan(Carbon $date): array
    {
        $units = [];
        $personal = [];

        foreach ($this->catalog->tables() as $table) {
            $key = $this->cellKey($table['period'], $table['match'] ?? 'day', $date);

            if ($key === null) {
                continue;
            }

            ['year' => $year, 'month' => $month] = ScheduleTaskTracker::periodFor($table, $date);
            $query = $table['model']::query()->where('year', $year);

            if ($table['period'] === 'month') {
                $query->where('month', $month);
            }

            if (isset($table['where'])) {
                ($table['where'])($query);
            }

            if (isset($table['with'])) {
                $query->with($table['with']);
            }

            foreach ($query->get() as $row) {
                $details = [];

                foreach ($table['cells'] as $column) {
                    $value = self::cellValue(data_get($row, $column), $key, $table['codes'] ?? [], $table['exclude_codes'] ?? []);

                    if ($value !== null) {
                        $details[] = str_starts_with($column, 'beban_') ? 'beban '.substr($column, 6).'%' : $value;
                    }
                }

                if ($details === []) {
                    continue;
                }

                $title = trim(($table['title'])($row)) ?: $table['label'];
                $shown = array_values(array_filter($details, fn (string $d): bool => $d !== '' && ! in_array(strtoupper($d), ['1', 'R', 'D', 'TRUE', 'X', 'V'], true)));
                $item = [
                    'label' => $table['label'],
                    'title' => $shown === [] ? $title : $title.' ('.implode(', ', $shown).')',
                    'url' => route($table['route'], [...($table['route_params'] ?? []), 'unit_id' => $row->unit_id, 'month' => $month, 'year' => $year], false),
                ];
                $units[$table['module']][$row->unit_id][] = $item;

                if (isset($table['person']) && $row->{$table['person']} !== null) {
                    $personal[(int) $row->{$table['person']}][] = [...$item, 'module' => $table['module'], 'unit_id' => (int) $row->unit_id];
                }
            }
        }

        // Daily Meeting Pemeliharaan (one dated record per meeting).
        HarDailyMeeting::query()->whereDate('tanggal', $date->toDateString())->get()->each(function (HarDailyMeeting $meeting) use (&$units, $date): void {
            $units['har'][$meeting->unit_id][] = [
                'label' => 'Daily Meeting',
                'title' => trim(implode(' · ', array_filter([$meeting->acara, $meeting->waktu, $meeting->tempat]))) ?: 'Daily Meeting',
                'url' => route('har.formulir.daily-meeting.index', ['unit_id' => $meeting->unit_id, 'month' => $date->month, 'year' => $date->year, 'meeting_id' => $meeting->id], false),
            ];
        });

        return ['units' => $units, 'personal' => $personal];
    }

    /**
     * The cell a date is planned in: the day of the month, the calendar date
     * (YYYY-MM-DD), the month of a yearly plan (on the 1st), or "{month}-{week}"
     * of a week plan (on the 1st, 8th, 15th and 22nd). Null when this date is
     * not a reminder date.
     */
    public function cellKey(string $period, string $match, Carbon $date): int|string|null
    {
        return ScheduleTaskTracker::cellKey($period, $match, $date);
    }

    /**
     * The value planned in a cell, '' for a plain tick, or null when the
     * cell is empty / excluded.
     *
     * @param  list<string>  $codes
     * @param  list<string>  $excludeCodes
     */
    public static function cellValue(mixed $cells, int|string $key, array $codes = [], array $excludeCodes = []): ?string
    {
        return ScheduleTaskTracker::cellValue($cells, $key, $codes, $excludeCodes);
    }

    /**
     * Active shift reminder windows [start - 30 min, end] for users with a
     * working shift on $date.
     *
     * @param  Collection<int, User>  $users
     * @return array<int, array{0: Carbon, 1: Carbon}>
     */
    private function shiftWindowsFor(Collection $users, Carbon $date): array
    {
        $employeesByUser = Employee::query()
            ->whereIn('user_id', $users->pluck('id')->all())
            ->where('is_active', true)
            ->pluck('user_id', 'id');

        if ($employeesByUser->isEmpty()) {
            return [];
        }

        $entries = WorkScheduleEntry::query()
            ->whereIn('employee_id', $employeesByUser->keys()->all())
            ->whereDate('work_date', $date->toDateString())
            ->whereNotNull('attendance_code_id')
            ->whereHas('attendanceCode', fn ($q) => $q->where('hitung_hadir', true)->whereNotNull('jam_mulai'))
            ->with('attendanceCode')
            ->get();

        $beforeShift = $this->settings->number(ReminderSettings::DUTY, 'before_shift_minutes');
        $windows = [];
        foreach ($entries as $entry) {
            $userId = $employeesByUser->get($entry->employee_id);
            if ($userId === null || $entry->attendanceCode === null) {
                continue;
            }

            [$shiftStart, $shiftEnd] = $this->attendance->shiftWindow($date->toDateString(), $entry->attendanceCode);
            $windows[(int) $userId] = [
                $shiftStart->copy()->subMinutes($beforeShift),
                $shiftEnd,
            ];
        }

        return $windows;
    }

    /**
     * "FLM: Shift A (A) · 5S 5R: Budi, Andi +2".
     *
     * @param  list<array{label: string, title: string, url: string}>  $items
     */
    private function digestList(array $items): string
    {
        $parts = collect($items)->groupBy('label')->map(function (Collection $group, string $label): string {
            $titles = $group->pluck('title')->unique()->values();
            $shown = $titles->take(3)->implode(', ');

            return $label.': '.$shown.($titles->count() > 3 ? ' +'.($titles->count() - 3) : '');
        });

        return $parts->implode(' · ');
    }
}
