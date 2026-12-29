<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Enums\PermissionName;
use App\Models\Employee;
use App\Models\OperatorMutasi;
use App\Models\User;
use App\Models\WorkScheduleEntry;
use App\Notifications\ReminderNotification;
use App\Services\AccessControl;
use App\Services\Operator\MutasiShiftWindow;
use App\Services\Operator\PresenceRecorder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Lembar Mutasi handover reminder for every operator on the shift (Leader Shift
 * since 2026-12-11; all operators since 2026-12-21 — a non-leader's text says
 * the handover is recorded as standing in for the Leader Shift):
 * from shortly before their Jadwal Shift ends — until the sheet of that shift
 * is handed over ("Serahkan"), at most a few hours after the end (both from
 * {@see ReminderSettings}). Shown as a panel on every page (pendingFor → prop
 * `mutasiAlert`) and pushed once per shift by notifications:send-reminders (run).
 */
class MutasiHandoverReminders
{
    public function __construct(private ReminderSender $sender, private ReminderSettings $settings) {}

    /**
     * Push the reminder once per shift to every operator on it who still owes it.
     */
    public function run(Carbon $now): int
    {
        if (! $this->settings->through(ReminderSettings::MUTASI, 'bell')) {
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

            if ($pending !== null && $this->sender->send($user, new ReminderNotification(
                NotificationCategory::Jadwal,
                'operator',
                $pending['title'],
                $pending['message'],
                $pending['url'],
                "mutasi-serah:{$pending['unit_id']}:{$pending['tanggal']}:{$pending['shift']}",
                setting: ReminderSettings::MUTASI,
                unitId: $pending['unit_id'],
                personal: true,
            ))) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * The Lembar Mutasi the operator should hand over now, or null.
     *
     * @return array{unit_id: int, tanggal: string, shift: string, shift_label: string, ends_at: string, late: bool, saved: bool, title: string, message: string, url: string}|null
     */
    public function pendingFor(User $user, CarbonInterface $now): ?array
    {
        if (! $this->settings->active(ReminderSettings::MUTASI)
            || ! $user->is_active || $user->isSuperAdmin() || ! $user->hasPermissionTo(PermissionName::OperatorMutasiWrite)) {
            return null;
        }

        $employee = Employee::query()->where('user_id', $user->id)->where('is_active', true)
            ->orderByDesc('is_shift_leader')->orderBy('id')->with('unit:id,name')->first(['id', 'unit_id', 'regu', 'is_shift_leader']);

        if ($employee === null || $employee->unit_id === null) {
            return null;
        }

        $local = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE);
        $attendance = app(AttendanceReminders::class);
        $beforeEnd = $this->settings->number(ReminderSettings::MUTASI, 'before_end_minutes');
        $hoursAfterEnd = $this->settings->number(ReminderSettings::MUTASI, 'hours_after_end');

        $entries = WorkScheduleEntry::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $local->copy()->startOfDay()->subDay()->toDateString())
            ->whereDate('work_date', '<=', $local->toDateString())
            ->whereHas('attendanceCode', fn ($q) => $q->where('hitung_hadir', true)->whereNotNull('jam_mulai'))
            ->with('attendanceCode')
            ->get();

        foreach ($entries as $entry) {
            [, $end] = $attendance->shiftWindow($entry->work_date->toDateString(), $entry->attendanceCode);

            if ($local->lessThan($end->copy()->subMinutes($beforeEnd)) || $local->greaterThanOrEqualTo($end->copy()->addHours($hoursAfterEnd))) {
                continue;
            }

            // The Lembar Mutasi shift the last minute of the work shift falls in (malam before 08:00 = yesterday's).
            $last = $end->copy()->subMinute();
            $shift = MutasiShiftWindow::shiftForHour($last->hour);
            $tanggal = ($shift === 'malam' && $last->hour < 8 ? $last->copy()->subDay() : $last)->toDateString();

            $mutasi = OperatorMutasi::query()->where('unit_id', $employee->unit_id)->whereDate('tanggal', $tanggal)->where('shift', $shift)
                ->first(['id', 'diserahkan_at']);

            if ($mutasi?->diserahkan_at !== null) {
                continue;
            }

            $late = $local->greaterThanOrEqualTo($end);
            $shiftLabel = ucfirst($shift);
            $text = $this->settings->text(ReminderSettings::MUTASI, $late ? 'terlambat' : 'siap', [
                'nama' => $user->name,
                'unit' => $employee->unit?->name,
                'shift' => $shiftLabel,
                'jam_selesai' => $end->format('H:i'),
                'mewakili' => $employee->is_shift_leader ? null : 'Anda bukan Leader Shift: serah terima tercatat mewakili Leader Shift'.($employee->regu ? " Regu {$employee->regu}" : '').'.',
            ]);

            return [
                'unit_id' => (int) $employee->unit_id,
                'tanggal' => $tanggal,
                'shift' => $shift,
                'shift_label' => $shiftLabel,
                'ends_at' => $end->format('H:i'),
                'late' => $late,
                'saved' => $mutasi !== null,
                'title' => $text['title'],
                'message' => $text['body'],
                'url' => route('operator.mutasi.index', ['unit_id' => $employee->unit_id, 'tanggal' => $tanggal, 'shift' => $shift, 'form' => 1], false),
            ];
        }

        return null;
    }
}
