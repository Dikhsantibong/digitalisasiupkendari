<?php

namespace App\Services\Operator;

use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkScheduleEntry;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Absen masuk / absen pulang for the signed-in user's employee record. Each tap
 * must come from within the unit's office radius (set by Super Admin in menu
 * Lokasi Absensi); the distance is measured here, on the server, from the
 * position the phone reports.
 *
 * One absen masuk per work date. Absen pulang closes the latest absen masuk
 * that is still open — up to {@see self::OPEN_HOURS} hours later, so a Sore
 * shift that ends after midnight still closes the right day.
 *
 * Each absen masuk records the account's scheduled shift from Jadwal Shift
 * (P/S/M/OFF…) and the minutes late against its start. For a scheduled working
 * shift (`hitung_hadir = true` with `jam_mulai`), absen masuk opens 1 hour
 * before `jam_mulai` until half the shift duration, and absen pulang opens from
 * half the shift duration until 5 hours after `jam_selesai`. Outside a working
 * shift (OFF, cuti, or not scheduled) the absen is still allowed anytime with
 * a mandatory note, e.g. "ganti shift".
 */
class PresenceRecorder
{
    /** Work dates follow local time at the units (WITA). */
    public const TIMEZONE = 'Asia/Makassar';

    public const OPEN_HOURS = 20;

    /** Minutes before `jam_mulai` when check-in opens for a working shift. */
    public const CHECK_IN_BEFORE_MINUTES = 60;

    /** Minutes after `jam_selesai` when check-out closes for a working shift (5 hours). */
    public const CHECK_OUT_AFTER_MINUTES = 300;

    /** From this hour (WITA) an absen belongs to tomorrow's Malam shift, which starts at 00:00. */
    public const NIGHT_SHIFT_FROM_HOUR = 20;

    /** Absen masuk of the Malam shift opens at this hour (WITA) the evening before (user, 2026-12-01). */
    public const NIGHT_CHECK_IN_OPEN_HOUR = 21;

    private const EARTH_RADIUS_M = 6_371_000;

    /**
     * The active employee record linked to the user, or null.
     */
    public function employeeOf(User $user): ?Employee
    {
        return Employee::query()->where('user_id', $user->id)->where('is_active', true)->with('unit')->first();
    }

    /**
     * Scheduled check-in and check-out windows (WITA) for a working shift:
     * check-in `[start - 1h, midpoint]`, check-out `[midpoint, end + 5h]`.
     * Returns null when the code is not a working shift or lacks `jam_mulai`.
     *
     * @return array{start: Carbon, end: Carbon, midpoint: Carbon, check_in_open: Carbon, check_in_close: Carbon, check_out_open: Carbon, check_out_close: Carbon}|null
     */
    public function shiftWindows(string $workDate, ?AttendanceCode $code): ?array
    {
        if (! $this->isWorkingShift($code) || $code?->jam_mulai === null) {
            return null;
        }

        $at = function (?string $time) use ($workDate): Carbon {
            [$hour, $minute] = array_map('intval', array_pad(explode(':', (string) $time), 2, '0'));

            return Carbon::parse($workDate, self::TIMEZONE)->startOfDay()->addHours($hour)->addMinutes($minute);
        };

        $start = $at($code->jam_mulai);
        $end = $code->jam_selesai === null ? $start->copy()->addHours(8) : $at($code->jam_selesai);

        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        $halfSeconds = intdiv((int) $start->diffInSeconds($end), 2);
        $midpoint = $start->copy()->addSeconds($halfSeconds);
        $checkInOpen = $start->copy()->subMinutes(self::CHECK_IN_BEFORE_MINUTES);

        // Malam: absen masuk opens at 21:00 WITA (the evening before a 00:00 start), not 1 hour before.
        if ($code->code === 'M') {
            $nightOpen = $start->copy()->setTime(self::NIGHT_CHECK_IN_OPEN_HOUR, 0);

            if ($nightOpen->greaterThan($start)) {
                $nightOpen->subDay();
            }

            $checkInOpen = $checkInOpen->min($nightOpen);
        }

        return [
            'start' => $start,
            'end' => $end,
            'midpoint' => $midpoint,
            'check_in_open' => $checkInOpen,
            'check_in_close' => $midpoint,
            'check_out_open' => $midpoint->copy(),
            'check_out_close' => $end->copy()->addMinutes(self::CHECK_OUT_AFTER_MINUTES),
        ];
    }

    /**
     * Scheduled windows for an existing presence record (null if unscheduled / OFF).
     *
     * @return array{start: Carbon, end: Carbon, midpoint: Carbon, check_in_open: Carbon, check_in_close: Carbon, check_out_open: Carbon, check_out_close: Carbon}|null
     */
    public function checkOutWindowFor(EmployeePresence $presence): ?array
    {
        if ($presence->shift_code === null) {
            return null;
        }

        $code = AttendanceCode::query()->where('code', $presence->shift_code)->first();

        return $this->shiftWindows($presence->work_date->toDateString(), $code);
    }

    /**
     * The work date and scheduled shift an absen masuk made now belongs to:
     * today's, or tomorrow's when it is evening and tomorrow is a Malam shift.
     *
     * @return array{work_date: string, code: AttendanceCode|null}
     */
    public function currentShift(Employee $employee): array
    {
        $now = Carbon::now(self::TIMEZONE);
        $today = $now->toDateString();

        if ($now->hour >= self::NIGHT_SHIFT_FROM_HOUR) {
            $tomorrow = $now->copy()->addDay()->toDateString();
            $next = $this->scheduledCode($employee, $tomorrow);

            if ($next?->code === 'M') {
                return ['work_date' => $tomorrow, 'code' => $next];
            }
        }

        return ['work_date' => $today, 'code' => $this->scheduledCode($employee, $today)];
    }

    /**
     * The Jadwal Shift code for the employee on a date, or null when unscheduled.
     */
    public function scheduledCode(Employee $employee, string $date): ?AttendanceCode
    {
        return WorkScheduleEntry::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $date)
            ->whereNotNull('attendance_code_id')
            ->with('attendanceCode')
            ->first()?->attendanceCode;
    }

    /** Whether the code is a working shift (Pagi/Sore/Malam), as opposed to OFF, cuti, or absence. */
    public function isWorkingShift(?AttendanceCode $code): bool
    {
        return $code !== null && $code->hitung_hadir;
    }

    public function openPresence(Employee $employee): ?EmployeePresence
    {
        $presence = $this->latestOpenPresence($employee);
        if ($presence === null) {
            return null;
        }

        $windows = $this->checkOutWindowFor($presence);
        if ($windows !== null && Carbon::now(self::TIMEZONE)->greaterThan($windows['check_out_close'])) {
            return null;
        }

        return $presence;
    }

    private function latestOpenPresence(Employee $employee): ?EmployeePresence
    {
        return EmployeePresence::query()
            ->where('employee_id', $employee->id)
            ->whereNull('check_out_at')
            ->where('check_in_at', '>=', now()->subHours(self::OPEN_HOURS))
            ->latest('check_in_at')
            ->first();
    }

    public function presenceOn(Employee $employee, string $workDate): ?EmployeePresence
    {
        return EmployeePresence::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $workDate)
            ->first();
    }

    public function checkIn(User $user, float $latitude, float $longitude, ?int $accuracy, ?string $note = null): EmployeePresence
    {
        [$employee, $unit] = $this->resolve($user);

        if ($this->openPresence($employee) !== null) {
            throw ValidationException::withMessages(['presence' => 'Anda belum absen pulang dari absen masuk sebelumnya.']);
        }

        ['work_date' => $workDate, 'code' => $code] = $this->currentShift($employee);

        if ($this->presenceOn($employee, $workDate) !== null) {
            throw ValidationException::withMessages(['presence' => 'Anda sudah absen masuk untuk shift ini.']);
        }

        $windows = $this->shiftWindows($workDate, $code);
        if ($windows !== null) {
            $nowLocal = Carbon::now(self::TIMEZONE);
            if ($nowLocal->lessThan($windows['check_in_open'])) {
                throw ValidationException::withMessages([
                    'presence' => "Absen masuk belum dibuka. Dibuka pukul {$windows['check_in_open']->format('H:i')}–{$windows['check_in_close']->format('H:i')} WITA.",
                ]);
            }
            if ($nowLocal->greaterThan($windows['check_in_close'])) {
                throw ValidationException::withMessages([
                    'presence' => "Waktu absen masuk sudah ditutup (batas pukul {$windows['check_in_close']->format('H:i')} WITA).",
                ]);
            }
        }

        $note = trim((string) $note);
        $working = $this->isWorkingShift($code);

        if (! $working && $note === '') {
            $reason = $code === null ? 'belum dijadwalkan' : $code->label;
            throw ValidationException::withMessages(['note' => "Jadwal Anda hari ini {$reason}. Isi catatan alasan absen, misalnya ganti shift."]);
        }

        $distance = $this->assertWithinRadius($unit, $latitude, $longitude);

        return EmployeePresence::query()->create([
            'unit_id' => $unit->id,
            'employee_id' => $employee->id,
            'user_id' => $user->id,
            'work_date' => $workDate,
            'shift_code' => $code?->code,
            'late_minutes' => $working ? $this->lateMinutes($workDate, $code) : null,
            'check_in_note' => $note === '' ? null : $note,
            'check_in_at' => now(),
            'check_in_latitude' => $latitude,
            'check_in_longitude' => $longitude,
            'check_in_distance_m' => $distance,
            'check_in_accuracy_m' => $accuracy,
        ]);
    }

    public function checkOut(User $user, float $latitude, float $longitude, ?int $accuracy): EmployeePresence
    {
        [$employee, $unit] = $this->resolve($user);

        $presence = $this->openPresence($employee);
        if ($presence === null) {
            $expired = $this->latestOpenPresence($employee);
            $expiredWindows = $expired !== null ? $this->checkOutWindowFor($expired) : null;
            if ($expiredWindows !== null) {
                throw ValidationException::withMessages([
                    'presence' => "Waktu absen pulang sudah ditutup (batas pukul {$expiredWindows['check_out_close']->format('H:i')} WITA).",
                ]);
            }

            throw ValidationException::withMessages(['presence' => 'Belum ada absen masuk yang bisa ditutup. Lakukan absen masuk terlebih dahulu.']);
        }

        $windows = $this->checkOutWindowFor($presence);
        if ($windows !== null) {
            $nowLocal = Carbon::now(self::TIMEZONE);
            if ($nowLocal->lessThan($windows['check_out_open'])) {
                throw ValidationException::withMessages([
                    'presence' => "Absen pulang belum dibuka. Dibuka pukul {$windows['check_out_open']->format('H:i')}–{$windows['check_out_close']->format('H:i')} WITA.",
                ]);
            }
            if ($nowLocal->greaterThan($windows['check_out_close'])) {
                throw ValidationException::withMessages([
                    'presence' => "Waktu absen pulang sudah ditutup (batas pukul {$windows['check_out_close']->format('H:i')} WITA).",
                ]);
            }
        }

        $distance = $this->assertWithinRadius($unit, $latitude, $longitude);

        $presence->update([
            'check_out_at' => now(),
            'check_out_latitude' => $latitude,
            'check_out_longitude' => $longitude,
            'check_out_distance_m' => $distance,
            'check_out_accuracy_m' => $accuracy,
        ]);

        return $presence;
    }

    /**
     * Great-circle (haversine) distance in metres.
     */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return self::EARTH_RADIUS_M * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Minutes after the shift's start on the work date (0 when on time).
     */
    private function lateMinutes(string $workDate, ?AttendanceCode $code): ?int
    {
        if ($code?->jam_mulai === null) {
            return null;
        }

        $start = Carbon::parse($workDate.' '.$code->jam_mulai, self::TIMEZONE);
        $now = Carbon::now(self::TIMEZONE);

        return $now->greaterThan($start) ? (int) $start->diffInMinutes($now) : 0;
    }

    /**
     * @return array{0: Employee, 1: Unit}
     */
    private function resolve(User $user): array
    {
        $employee = $this->employeeOf($user);

        if ($employee === null || $employee->unit === null) {
            throw ValidationException::withMessages(['presence' => 'Akun Anda belum terhubung ke data pegawai aktif. Hubungi admin.']);
        }

        if (! $employee->unit->hasAttendanceLocation()) {
            throw ValidationException::withMessages(['presence' => 'Lokasi kantor unit Anda belum diatur. Hubungi Super Admin.']);
        }

        return [$employee, $employee->unit];
    }

    private function assertWithinRadius(Unit $unit, float $latitude, float $longitude): int
    {
        $distance = (int) round(self::distanceMeters((float) $unit->latitude, (float) $unit->longitude, $latitude, $longitude));

        if ($distance > $unit->attendance_radius_m) {
            throw ValidationException::withMessages([
                'location' => "Anda berada {$distance} m dari kantor {$unit->name}. Absen hanya bisa dalam radius {$unit->attendance_radius_m} m.",
            ]);
        }

        return $distance;
    }
}
