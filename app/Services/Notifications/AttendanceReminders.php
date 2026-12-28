<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Enums\PermissionName;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\User;
use App\Models\WorkScheduleEntry;
use App\Notifications\ReminderNotification;
use App\Services\AccessControl;
use App\Services\Operator\PresenceRecorder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Absen reminders from Jadwal Shift (the plan) and the presensi, for the
 * account linked to each scheduled employee:
 * - before a working shift starts, when not checked in yet;
 * - a while after the start, when still not checked in;
 * - a while after the end, when checked in but not checked out;
 * - in the evening, the working shift of tomorrow.
 * The times and the switches come from {@see ReminderSettings}.
 *
 * Every reminder has a per-shift key, so running this every few minutes sends
 * each one once. Only users who may take the absen (operator.presensi) and who
 * receive absen reminders get them.
 */
class AttendanceReminders
{
    public const LATE_WINDOW_HOURS = 3;

    public const CHECKOUT_WINDOW_HOURS = 5;

    public function __construct(private ReminderSender $sender, private ReminderSettings $settings) {}

    /**
     * Returns how many reminders were sent.
     */
    public function run(Carbon $now): int
    {
        $local = $now->copy()->timezone(PresenceRecorder::TIMEZONE);
        $today = $local->copy()->startOfDay();

        $checkIn = $this->settings->active(ReminderSettings::CHECK_IN);
        $checkOut = $this->settings->active(ReminderSettings::CHECK_OUT);
        $tomorrow = $this->settings->active(ReminderSettings::TOMORROW)
            && $local->format('H:i') >= $this->settings->time(ReminderSettings::TOMORROW, 'from_time');

        if (! $checkIn && ! $checkOut && ! $tomorrow) {
            return 0;
        }

        $beforeStart = $this->settings->number(ReminderSettings::CHECK_IN, 'before_start_minutes');
        $lateAfter = $this->settings->number(ReminderSettings::CHECK_IN, 'late_after_minutes');
        $afterEnd = $this->settings->number(ReminderSettings::CHECK_OUT, 'after_end_minutes');

        $entries = WorkScheduleEntry::query()
            ->whereDate('work_date', '>=', $today->copy()->subDay()->toDateString())
            ->whereDate('work_date', '<=', $today->copy()->addDay()->toDateString())
            ->whereNotNull('attendance_code_id')
            ->whereHas('attendanceCode', fn ($q) => $q->where('hitung_hadir', true)->whereNotNull('jam_mulai'))
            ->whereHas('employee', fn ($q) => $q->where('is_active', true)->whereNotNull('user_id')->tap(fn ($q) => app(AccessControl::class)->withoutClosedUnits($q)))
            ->with(['attendanceCode', 'employee.user'])
            ->get();

        $presences = EmployeePresence::query()
            ->whereIn('employee_id', $entries->pluck('employee_id')->unique())
            ->whereDate('work_date', '>=', $today->copy()->subDay()->toDateString())
            ->whereDate('work_date', '<=', $today->copy()->addDay()->toDateString())
            ->get()
            ->keyBy(fn (EmployeePresence $p): string => $p->employee_id.'|'.$p->work_date->toDateString());

        $sent = 0;

        foreach ($entries as $entry) {
            $user = $entry->employee->user;

            if (! $user instanceof User || ! $user->hasPermissionTo(PermissionName::OperatorPresensi)) {
                continue;
            }

            $code = $entry->attendanceCode;
            $date = $entry->work_date->toDateString();
            [$start, $end] = $this->shiftWindow($date, $code);
            $midpoint = $start->copy()->addSeconds(intdiv((int) $start->diffInSeconds($end), 2));
            $lateEnd = $start->copy()->addHours(self::LATE_WINDOW_HOURS)->min($midpoint);
            $presence = $presences->get($entry->employee_id.'|'.$date);
            $shift = "Shift {$code->label} ({$start->format('H:i')}–{$end->format('H:i')})";

            $reminder = match (true) {
                $checkIn && $presence === null && $local->betweenIncluded($start->copy()->subMinutes($beforeStart), $start->copy()->subSecond()) => $this->reminder(
                    "absen-segera:{$date}",
                    "{$shift} segera dimulai",
                    'Jangan lupa absen masuk dari area kantor unit sebelum shift dimulai.',
                ),
                $checkIn && $presence === null && $local->betweenIncluded($start->copy()->addMinutes($lateAfter), $lateEnd) => $this->reminder(
                    "absen-masuk:{$date}",
                    'Anda belum absen masuk',
                    "{$shift} sudah dimulai pukul {$start->format('H:i')}. Segera absen masuk; batas absen masuk pukul {$midpoint->format('H:i')} WITA.",
                ),
                $checkOut && $presence !== null && $presence->check_out_at === null && $local->betweenIncluded($end->copy()->addMinutes($afterEnd), $end->copy()->addHours(self::CHECKOUT_WINDOW_HOURS)) => $this->reminder(
                    "absen-pulang:{$date}",
                    'Jangan lupa absen pulang',
                    "{$shift} sudah selesai pukul {$end->format('H:i')}, tetapi Anda belum absen pulang.",
                ),
                $tomorrow && $date === $today->copy()->addDay()->toDateString() => $this->reminder(
                    "shift-besok:{$date}",
                    "Besok Anda {$shift}",
                    $start->locale('id')->isoFormat('dddd, D MMMM YYYY').'. Absen masuk dibuka dari area kantor unit.',
                ),
                default => null,
            };

            if ($reminder !== null && $this->sender->send($user, $reminder)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * The absen the user still owes right now according to their Jadwal Shift
     * (user, 2026-11-26): shown as a banner on every page of their account, so
     * the notice does not depend on the reminder cron. Null when nothing is
     * due — not scheduled, OFF / cuti, already checked in (and out), or the
     * user may not take the absen (operator.presensi).
     * - "segera": shortly before a working shift, not checked in yet;
     * - "terlambat": the shift has started and there is no absen masuk;
     * - "pulang": checked in, the shift ended and no absen pulang (5 hours).
     *
     * @return array{kind: 'segera'|'terlambat'|'pulang', work_date: string, title: string, message: string, url: string}|null
     */
    public function pendingFor(User $user, CarbonInterface $now): ?array
    {
        $checkIn = $this->settings->active(ReminderSettings::CHECK_IN);
        $checkOut = $this->settings->active(ReminderSettings::CHECK_OUT);

        if ((! $checkIn && ! $checkOut) || ! $user->hasPermissionTo(PermissionName::OperatorPresensi)) {
            return null;
        }

        $employee = Employee::query()->where('user_id', $user->id)->where('is_active', true)->first(['id']);

        if ($employee === null) {
            return null;
        }

        $local = $now->copy()->timezone(PresenceRecorder::TIMEZONE);
        $from = $local->copy()->startOfDay()->subDay()->toDateString();
        $to = $local->copy()->startOfDay()->addDay()->toDateString();

        $entries = WorkScheduleEntry::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $to)
            ->whereNotNull('attendance_code_id')
            ->whereHas('attendanceCode', fn ($q) => $q->where('hitung_hadir', true)->whereNotNull('jam_mulai'))
            ->with('attendanceCode')
            ->get()
            ->sortBy(fn (WorkScheduleEntry $entry): string => $entry->work_date->toDateString());

        if ($entries->isEmpty()) {
            return null;
        }

        $presences = EmployeePresence::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $to)
            ->get()
            ->keyBy(fn (EmployeePresence $p): string => $p->work_date->toDateString());
        $url = route('operator.presensi.index', absolute: false);
        $beforeStart = $this->settings->number(ReminderSettings::CHECK_IN, 'before_start_minutes');

        foreach ($entries as $entry) {
            $code = $entry->attendanceCode;
            $date = $entry->work_date->toDateString();
            [$start, $end] = $this->shiftWindow($date, $code);
            $midpoint = $start->copy()->addSeconds(intdiv((int) $start->diffInSeconds($end), 2));
            $presence = $presences->get($date);
            $shift = "Shift {$code->label} ({$start->format('H:i')}–{$end->format('H:i')})";
            $day = $start->copy()->locale('id')->isoFormat('dddd, D MMMM YYYY');

            if ($checkIn && $presence === null && $local->betweenIncluded($start->copy()->subMinutes($beforeStart), $start->copy()->subSecond())) {
                return ['kind' => 'segera', 'work_date' => $date, 'title' => "{$shift} segera dimulai", 'message' => "Jadwal Anda {$day}. Silakan absen masuk dari area kantor unit.", 'url' => $url];
            }

            if ($checkIn && $presence === null && $local->betweenIncluded($start, $midpoint)) {
                return ['kind' => 'terlambat', 'work_date' => $date, 'title' => 'Anda belum absen masuk', 'message' => "{$shift} sudah dimulai pukul {$start->format('H:i')} ({$day}). Segera absen masuk sebelum batas pukul {$midpoint->format('H:i')} WITA.", 'url' => $url];
            }

            if ($checkOut && $presence !== null && $presence->check_out_at === null && $local->betweenIncluded($end, $end->copy()->addHours(self::CHECKOUT_WINDOW_HOURS))) {
                return ['kind' => 'pulang', 'work_date' => $date, 'title' => 'Anda belum absen pulang', 'message' => "{$shift} sudah selesai pukul {$end->format('H:i')}. Jangan lupa absen pulang.", 'url' => $url];
            }
        }

        return null;
    }

    /**
     * Start and end (WITA) of a shift on a work date; an end at or before the
     * start (Sore until 24:00) falls on the next day.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function shiftWindow(string $date, AttendanceCode $code): array
    {
        $at = function (?string $time) use ($date): Carbon {
            [$hour, $minute] = array_map('intval', array_pad(explode(':', (string) $time), 2, '0'));

            return Carbon::parse($date, PresenceRecorder::TIMEZONE)->startOfDay()->addHours($hour)->addMinutes($minute);
        };

        $start = $at($code->jam_mulai);
        $end = $code->jam_selesai === null ? $start->copy()->addHours(8) : $at($code->jam_selesai);

        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    private function reminder(string $key, string $title, string $body): ReminderNotification
    {
        return new ReminderNotification(
            NotificationCategory::Absensi,
            'operator',
            $title,
            $body,
            route('operator.presensi.index', absolute: false),
            $key,
        );
    }
}
