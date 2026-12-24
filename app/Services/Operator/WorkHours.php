<?php

namespace App\Services\Operator;

use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Support\Indonesian;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Jam kerja: the jam datang & jam pulang of the employees and the hours between
 * them, shown on Monitoring User (ex Resume Statistik) and corrected there by
 * the Super Admin only (user, 2026-12-24).
 *
 * There is no table of its own. It reads and writes `employee_presences`, the
 * absen masuk / pulang the employees make themselves ({@see PresenceRecorder}),
 * so Jadwal Shift, Kehadiran, the reports and the reminders follow a correction
 * at once. Times are WITA.
 */
class WorkHours
{
    /** The note of an absen without a note of its own, as in the Jadwal Shift correction. */
    private const MANUAL_NOTE = 'Diubah manual oleh Super Admin';

    public function __construct(
        private readonly AttendanceCalculator $calculator,
        private readonly PresenceRecorder $recorder,
    ) {}

    /**
     * The last work date that can hold an absen: today, or tomorrow once
     * tonight's absen already belongs to tomorrow's Malam shift.
     */
    public static function lastDate(): string
    {
        $now = CarbonImmutable::now(PresenceRecorder::TIMEZONE);

        return ($now->hour >= PresenceRecorder::NIGHT_SHIFT_FROM_HOUR ? $now->addDay() : $now)->toDateString();
    }

    /**
     * The jam kerja of one work date per employee of the unit, with the
     * attendance status of that day.
     *
     * @param  list<int>  $employeeIds
     * @return array<int, array<string, mixed>> keyed by employee id
     */
    public function forDate(Unit $unit, array $employeeIds, string $date): array
    {
        $day = CarbonImmutable::parse($date);
        $presences = EmployeePresence::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', $date)
            ->get()
            ->keyBy('employee_id');
        $entries = WorkScheduleEntry::query()
            ->whereIn('work_schedule_id', WorkSchedule::query()->where('unit_id', $unit->id)->where('year', $day->year)->where('month', $day->month)->select('id'))
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', $date)
            ->with('attendanceCode')
            ->get()
            ->keyBy('employee_id');

        $today = CarbonImmutable::now(PresenceRecorder::TIMEZONE)->toDateString();
        $rows = [];

        foreach ($employeeIds as $employeeId) {
            $code = $entries->get($employeeId)?->attendanceCode;
            $presence = $presences->get($employeeId);

            $rows[$employeeId] = [
                ...$this->day($code, $presence, $date),
                'status' => $this->calculator->status($this->recorder->isWorkingShift($code), $presence, $date, $today),
            ];
        }

        return $rows;
    }

    /**
     * One employee's jam kerja on one work date, as the page shows and edits it.
     *
     * @return array{
     *     shift: array{code: string, label: string, start: string|null, end: string|null, opens_evening_before: bool}|null,
     *     check_in: array{time: string, other_day: string|null}|null,
     *     check_out: array{time: string, other_day: string|null}|null,
     *     minutes: int|null,
     *     late_minutes: int,
     *     note: string|null
     * }
     */
    public function day(?AttendanceCode $code, ?EmployeePresence $presence, string $date): array
    {
        $windows = $this->recorder->shiftWindows($date, $code);

        return [
            'shift' => $code === null ? null : [
                'code' => $code->code,
                'label' => $code->label,
                'start' => $windows === null ? null : $windows['start']->format('H:i'),
                'end' => $windows === null ? null : $windows['end']->format('H:i'),
                'opens_evening_before' => $this->opensEveningBefore($windows, $date),
            ],
            'check_in' => $this->stamp($presence?->check_in_at, $date),
            'check_out' => $this->stamp($presence?->check_out_at, $date),
            'minutes' => $this->minutes($presence),
            'late_minutes' => (int) $presence?->late_minutes,
            'note' => $presence?->check_in_note,
        ];
    }

    /** Minutes from jam datang to jam pulang; null while either is missing or they cannot be right. */
    public function minutes(?EmployeePresence $presence): ?int
    {
        return $presence?->check_out_at === null || $this->isReversed($presence)
            ? null
            : (int) floor($presence->check_in_at->diffInMinutes($presence->check_out_at));
    }

    /**
     * Saves the corrected jam masuk & jam pulang ("H:i", WITA) of one work date;
     * an employee who never tapped absen gets a new record. A time left as it
     * was keeps its recorded seconds, the late minutes only follow a changed jam
     * masuk, and the GPS facts of the employee's own absen are never touched.
     *
     * @return array{presence: EmployeePresence, created: bool, before: array{check_in: string|null, check_out: string|null}}|null null when nothing changed
     *
     * @throws ValidationException
     */
    public function save(Employee $employee, string $date, string $checkIn, ?string $checkOut): ?array
    {
        return DB::transaction(function () use ($employee, $date, $checkIn, $checkOut): ?array {
            $presence = EmployeePresence::query()
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', $date)
                ->lockForUpdate()
                ->first();

            $before = ['check_in' => $this->clock($presence?->check_in_at), 'check_out' => $this->clock($presence?->check_out_at)];
            if ($presence !== null && $before === ['check_in' => $checkIn, 'check_out' => $checkOut] && ! $this->isReversed($presence)) {
                return null;
            }

            $code = $this->shiftOf($employee, $date, $presence);
            $windows = $this->recorder->shiftWindows($date, $code);

            $checkInChanged = $before['check_in'] !== $checkIn;
            $in = $checkInChanged ? $this->checkInAt($date, $checkIn, $windows) : $presence->check_in_at->toImmutable();
            $out = $checkOut === null ? null : $this->checkOutAt($in, $checkOut, $before['check_out'] === $checkOut ? $presence?->check_out_at : null);

            $this->assertPossible($in, $out);

            $attributes = [
                'check_in_at' => $in->setTimezone(config('app.timezone')),
                'check_out_at' => $out?->setTimezone(config('app.timezone')),
                'check_in_note' => $presence?->check_in_note ?: self::MANUAL_NOTE,
            ];

            if ($checkInChanged) {
                $attributes['shift_code'] = $code?->code;
                $attributes['late_minutes'] = $windows === null
                    ? null
                    : max(0, (int) floor(($in->getTimestamp() - $windows['start']->getTimestamp()) / 60));
            }

            if ($presence === null) {
                $presence = $this->create($employee, $date, $attributes);

                return ['presence' => $presence, 'created' => true, 'before' => $before];
            }

            if ($out === null) {
                $attributes += ['check_out_latitude' => null, 'check_out_longitude' => null, 'check_out_distance_m' => null, 'check_out_accuracy_m' => null];
            }

            $presence->update($attributes);

            return ['presence' => $presence, 'created' => false, 'before' => $before];
        });
    }

    /** The shift of a work date: the scheduled one, else the one its absen was recorded for. */
    public function shiftOf(Employee $employee, string $date, ?EmployeePresence $presence): ?AttendanceCode
    {
        return $this->recorder->scheduledCode($employee, $date)
            ?? ($presence?->shift_code === null ? null : AttendanceCode::query()->where('code', $presence->shift_code)->first());
    }

    /** "07:52" (WITA), or null. */
    public function clock(?CarbonInterface $at): ?string
    {
        return $at?->toImmutable()->setTimezone(PresenceRecorder::TIMEZONE)->format('H:i');
    }

    /**
     * A recorded time, with its date only when that is not the work date (the
     * evening before a Malam shift, after midnight for a Sore shift).
     *
     * @return array{time: string, other_day: string|null}|null
     */
    private function stamp(?CarbonInterface $at, string $date): ?array
    {
        if ($at === null) {
            return null;
        }

        $local = $at->toImmutable()->setTimezone(PresenceRecorder::TIMEZONE);

        return [
            'time' => $local->format('H:i'),
            'other_day' => $local->toDateString() === $date ? null : $local->day.' '.mb_substr(Indonesian::monthName($local->month), 0, 3),
        ];
    }

    /** Jam pulang not after jam masuk: a record that can only be wrong. */
    private function isReversed(EmployeePresence $presence): bool
    {
        return $presence->check_out_at !== null && $presence->check_out_at->lessThanOrEqualTo($presence->check_in_at);
    }

    /**
     * A jam masuk is on the work date itself, except for the Malam shift: its
     * absen opens the evening before, so an afternoon or evening time is then
     * the day before.
     *
     * @param  array{check_in_open: CarbonInterface}|null  $windows
     */
    public function checkInAt(string $date, string $time, ?array $windows): CarbonImmutable
    {
        $at = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$date} {$time}", PresenceRecorder::TIMEZONE);

        return $this->opensEveningBefore($windows, $date) && $at->hour >= 12 ? $at->subDay() : $at;
    }

    /**
     * @param  array{check_in_open: CarbonInterface}|null  $windows
     */
    private function opensEveningBefore(?array $windows, string $date): bool
    {
        return $windows !== null && $windows['check_in_open']->toDateString() < $date;
    }

    /** The first time the clock shows this jam pulang after the jam masuk (a recorded one that still fits stays as it is). */
    public function checkOutAt(CarbonImmutable $in, string $time, ?CarbonInterface $recorded = null): CarbonImmutable
    {
        if ($recorded !== null && $recorded->greaterThan($in) && $in->diffInHours($recorded) <= PresenceRecorder::OPEN_HOURS) {
            return $recorded->toImmutable();
        }

        $at = $in->setTimezone(PresenceRecorder::TIMEZONE)->setTimeFromTimeString($time);

        return $at->lessThanOrEqualTo($in) ? $at->addDay() : $at;
    }

    /**
     * @throws ValidationException
     */
    private function assertPossible(CarbonImmutable $in, ?CarbonImmutable $out): void
    {
        if ($in->isFuture()) {
            throw ValidationException::withMessages(['check_in' => 'Jam datang ini belum terjadi. Periksa lagi jam dan tanggalnya.']);
        }

        if ($out === null) {
            return;
        }

        if ($in->diffInHours($out) > PresenceRecorder::OPEN_HOURS) {
            throw ValidationException::withMessages(['check_out' => 'Jam pulang lebih dari '.PresenceRecorder::OPEN_HOURS.' jam setelah jam datang. Periksa lagi jamnya.']);
        }

        if ($out->isFuture()) {
            throw ValidationException::withMessages(['check_out' => 'Jam pulang ini belum terjadi. Kosongkan bila pegawai belum pulang.']);
        }
    }

    /**
     * An absen the employee never made: placed at the unit's own point, as the
     * Jadwal Shift correction does.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    private function create(Employee $employee, string $date, array $attributes): EmployeePresence
    {
        if (! $employee->is_active || $employee->unit === null) {
            throw ValidationException::withMessages(['check_in' => 'Pegawai ini tidak aktif atau belum punya unit, jadi absennya tidak bisa dibuat.']);
        }

        $latitude = $employee->unit->latitude ?? '0.0000000';
        $longitude = $employee->unit->longitude ?? '0.0000000';

        return EmployeePresence::query()->create([
            ...$attributes,
            'unit_id' => $employee->unit_id,
            'employee_id' => $employee->id,
            'user_id' => $employee->user_id,
            'work_date' => $date,
            'check_in_latitude' => $latitude,
            'check_in_longitude' => $longitude,
            'check_in_distance_m' => 0,
        ]);
    }
}
