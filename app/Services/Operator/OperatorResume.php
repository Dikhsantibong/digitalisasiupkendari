<?php

namespace App\Services\Operator;

use App\Enums\AttendanceRequestStatus;
use App\Enums\AttendanceRequestType;
use App\Enums\ScheduleGroupType;
use App\Models\ActivityLog;
use App\Models\AttendanceCode;
use App\Models\AttendanceRequest;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\K3KondisiK3;
use App\Models\KondisiAbnormal;
use App\Models\OperasiFlmMonitoring;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperasiProgram5s5rItem;
use App\Models\OperatorLogsheet;
use App\Models\OperatorMutasi;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Resume Statistik — every employee's own summary for a unit & month (user,
 * 2026-12-10: not only operators). Kehadiran is the same for everyone; the
 * "pekerjaan" counted follow the employee's bagian ({@see self::BAGIAN}):
 * Operasi keeps the operator work below, Pemeliharaan / K3 / PdM / Logistik /
 * Fuel Facility count their own inputs ({@see self::BAGIAN_PEKERJAAN}).
 *
 * Operasi: realisasi shift harian per operator for a unit & month:
 * the Jadwal Shift against the presensi ({@see AttendanceCalculator}: hadir,
 * terlambat, tidak hadir, % hadir, izin / sakit / cuti), the tukar shift
 * done, and the work each one saved under their own account (logsheet, lembar
 * mutasi, patrol check, kondisi abnormal, unsafe, FLM, 5S5R and every other
 * save in the activity log). Per day for one employee: the planned shift, the
 * absen masuk / pulang and what they saved that day.
 *
 * Nothing is stored: it is read from the source tables every time.
 */
class OperatorResume
{
    /** Pekerjaan columns => label, in display order. */
    public const PEKERJAAN = [
        'logsheet' => 'Logsheet',
        'mutasi' => 'Lembar Mutasi',
        'patrol_check' => 'Patrol Check Mesin',
        'kondisi_abnormal' => 'Kondisi Abnormal',
        'unsafe' => 'Unsafe Action/Condition',
        'flm' => 'Monitoring FLM',
        'program_5s5r' => 'Program 5S5R',
        'aktivitas' => 'Total Aktivitas',
    ];

    /** Bagian (employees.division) => label. */
    public const BAGIAN = [
        'operasi' => 'Operasi',
        'pemeliharaan' => 'Pemeliharaan',
        'k3' => 'K3 & Keamanan',
        'pdm' => 'PdM',
        'logistik' => 'Logistik',
        'fuel_facility' => 'Fuel Facility',
        'umum' => 'Umum',
    ];

    /**
     * The inputs counted per bagian (Operasi uses {@see self::PEKERJAAN}): key
     * => [label, table, how]. "ym" = rows of the month (year / month columns)
     * saved by the account (input_by), "created" = rows created in the month
     * by the account, "checked" = days the account checked the list.
     *
     * @var array<string, array<string, array{0: string, 1: string, 2: string}>>
     */
    public const BAGIAN_PEKERJAAN = [
        'pemeliharaan' => [
            'patrol_check' => ['Patrol Check Pemeliharaan', 'har_patrol_check_readings', 'ym'],
            'cek_material' => ['Cek Material & Peralatan (hari)', 'har_material_peralatans', 'checked'],
            'laporan_kegiatan' => ['Laporan Kegiatan', 'har_laporan_kegiatans', 'ym'],
            'laporan_gangguan' => ['Laporan Gangguan', 'har_laporan_gangguans', 'created'],
            'logbook_mutasi' => ['Logbook Mutasi', 'har_logbook_mutasis', 'ym'],
            'daily_meeting' => ['Daily Meeting', 'har_daily_meetings', 'ym'],
            'unsafe' => ['Unsafe Condition', 'har_unsafe_conditions', 'ym'],
            'program_5s5r' => ['Program 5S5R', 'har_program_5s5r_items', 'ym'],
            'work_order' => ['Work Order', 'work_orders', 'created'],
        ],
        'k3' => [
            'inspeksi' => ['Inspeksi Checklist', 'inspections', 'ym'],
            'apar' => ['Inspeksi APAR/APAB', 'fire_extinguisher_checks', 'ym'],
            'hydrant' => ['Inspeksi Hydrant', 'k3_hydrant_inspections', 'ym'],
            'fire_alarm' => ['Inspeksi Fire Alarm', 'k3_fire_alarm_inspections', 'ym'],
            'rambu' => ['Inspeksi Rambu', 'k3_rambu_inspections', 'ym'],
            'kesiapan_apd' => ['Kesiapan APD', 'k3_kesiapan_apds', 'ym'],
            'air_limbah' => ['Pemantauan Air Limbah', 'k3_air_limbahs', 'ym'],
            'unsafe' => ['Unsafe Action/Condition', 'k3_kondisi_k3s', 'ym'],
            'kecelakaan' => ['Laporan Kecelakaan', 'accident_reports', 'ym'],
            'program_5s5r' => ['Program 5S5R', 'k3_program_5s5r_items', 'ym'],
        ],
        'pdm' => [
            'realisasi_prediktif' => ['Realisasi Prediktif', 'pdm_realisasi_prediktifs', 'ym'],
            'sample_monitoring' => ['Sample Monitoring', 'pdm_sample_monitorings', 'ym'],
            'formulir' => ['Formulir PdM', 'pdm_form_documents', 'ym'],
            'kesiapan_apd' => ['Kesiapan APD', 'pdm_kesiapan_apds', 'ym'],
            'permit_to_work' => ['Permit to Work', 'pdm_permit_to_works', 'ym'],
        ],
        'logistik' => [
            'formulir' => ['Formulir Logistik', 'logistik_form_rows', 'ym'],
            'rekomendasi' => ['Rekomendasi', 'logistik_rekomendasis', 'ym'],
            'penerimaan_bbm' => ['Penerimaan BBM', 'fuel_receipts', 'created'],
            'penerimaan_pelumas' => ['Penerimaan Pelumas', 'lubricant_receipts', 'created'],
            'stock_opname' => ['Stock Opname', 'physical_stock_takes', 'created'],
        ],
        'fuel_facility' => [
            'penerimaan_bbm' => ['Penerimaan BBM', 'fuel_facility_bbm_receipts', 'created'],
            'analisa_air_pendingin' => ['Analisa Air Pendingin', 'fuel_facility_cooling_water_analyses', 'ym'],
        ],
        'umum' => [],
    ];

    /** The absence codes counted apart. */
    public const ABSENCE_CODES = ['I' => 'Izin', 'SKT' => 'Sakit', 'C' => 'Cuti', 'A' => 'Alpha'];

    private const DAY_NAMES = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    public function __construct(
        private readonly AttendanceRoster $roster,
        private readonly AttendanceCalculator $calculator,
        private readonly WorkHours $workHours,
    ) {}

    /**
     * One row per employee on the unit's absensi sheet (Kerja Shift, then Non
     * Shift), or only the given one.
     *
     * @return list<array<string, mixed>>
     */
    public function employees(Unit $unit, int $month, int $year, ?Employee $only = null): array
    {
        [$from, $to] = $this->period($month, $year);
        $codes = AttendanceCode::query()->get()->keyBy('id');
        $rows = [];

        foreach ([ScheduleGroupType::Shift, ScheduleGroupType::NonShift] as $group) {
            $employees = $this->roster->employees($unit, $group);
            if ($only !== null) {
                $employees = $employees->where('id', $only->id)->values();
            }
            if ($employees->isEmpty()) {
                continue;
            }

            $ids = $employees->pluck('id')->all();
            // The roster reads a few columns only; the account links what each one saved, the divisi their bagian.
            $accounts = Employee::query()->whereIn('id', $ids)->get(['id', 'user_id', 'division'])->keyBy('id');
            $employees->each(fn (Employee $employee) => $employee->setAttribute('user_id', $accounts[$employee->id]->user_id ?? null)
                ->setAttribute('division', $accounts[$employee->id]->division ?? null));
            $presences = EmployeePresence::query()->whereIn('employee_id', $ids)
                ->whereDate('work_date', '>=', $from->toDateString())->whereDate('work_date', '<=', $to->toDateString())->get();
            $summary = $this->calculator->summarise($this->entries($unit, $month, $year, $ids), $codes, $presences)['per_employee'];
            // Jam kerja: only the days with both a jam datang and a jam pulang.
            $workMinutes = $presences->groupBy('employee_id')
                ->map(fn (Collection $own): Collection => $own->map(fn (EmployeePresence $presence): ?int => $this->workHours->minutes($presence))->whereNotNull());
            $tukar = $this->tukarShift($unit, $ids, $from, $to);

            foreach ($employees as $employee) {
                $attendance = $summary[$employee->id] ?? null;
                $bagian = self::bagianOf($employee);
                $counts = $attendance['counts'] ?? [];

                $rows[] = [
                    'id' => $employee->id,
                    'name' => $employee->name,
                    'position' => $employee->position,
                    'regu' => $employee->regu,
                    'is_shift_leader' => (bool) $employee->is_shift_leader,
                    'group' => $group->value,
                    'bagian' => $bagian,
                    'bagian_label' => self::BAGIAN[$bagian],
                    'has_account' => $employee->user_id !== null,
                    'kehadiran' => [
                        'jadwal_kerja' => (int) ($attendance['jadwal_kerja'] ?? 0),
                        'shift' => ['P' => $counts['P'] ?? 0, 'S' => $counts['S'] ?? 0, 'M' => $counts['M'] ?? 0, 'OFF' => $counts['OFF'] ?? 0],
                        'hadir' => (int) ($attendance['hadir'] ?? 0),
                        'terlambat' => (int) ($attendance['terlambat'] ?? 0),
                        'tidak_hadir' => (int) ($attendance['tidak_hadir'] ?? 0),
                        'di_luar_jadwal' => (int) ($attendance['di_luar_jadwal'] ?? 0),
                        'percent' => $attendance['percent'] ?? null,
                        'absen' => collect(self::ABSENCE_CODES)->keys()->mapWithKeys(fn (string $code): array => [$code => $counts[$code] ?? 0])->all(),
                    ],
                    'jam_kerja' => [
                        'minutes' => (int) $workMinutes->get($employee->id)?->sum(),
                        'days' => (int) $workMinutes->get($employee->id)?->count(),
                    ],
                    'tukar_shift' => $tukar[$employee->id] ?? ['menggantikan' => 0, 'digantikan' => 0],
                    'pekerjaan' => $bagian === 'operasi'
                        ? $this->pekerjaan($unit, $employee, $month, $year, $from, $to)
                        : $this->bagianPekerjaan($bagian, $unit, $employee, $month, $year, $from, $to),
                ];
            }
        }

        return $rows;
    }

    /**
     * Every day of the month for one employee: the planned code, the absen
     * masuk / pulang, the attendance status, the pengajuan note and what was
     * saved under their account that day.
     *
     * @return list<array<string, mixed>>
     */
    public function days(Unit $unit, Employee $employee, int $month, int $year): array
    {
        [$from, $to] = $this->period($month, $year);
        $codes = AttendanceCode::query()->get()->keyBy('id');
        $today = Carbon::now(PresenceRecorder::TIMEZONE)->toDateString();

        $entries = $this->entries($unit, $month, $year, [$employee->id])->keyBy(fn (WorkScheduleEntry $e): string => $e->work_date->toDateString());
        $presences = EmployeePresence::query()->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $from->toDateString())->whereDate('work_date', '<=', $to->toDateString())->get()
            ->keyBy(fn (EmployeePresence $p): string => $p->work_date->toDateString());

        $activities = $employee->user_id === null ? collect() : ActivityLog::query()
            ->where('user_id', $employee->user_id)
            ->where('created_at', '>=', $from->copy()->shiftTimezone(PresenceRecorder::TIMEZONE)->utc())
            ->where('created_at', '<=', $to->copy()->endOfDay()->shiftTimezone(PresenceRecorder::TIMEZONE)->utc())
            ->orderBy('created_at')
            ->get(['id', 'description', 'created_at'])
            ->groupBy(fn (ActivityLog $log): string => $log->created_at->timezone(PresenceRecorder::TIMEZONE)->toDateString());

        $logsheets = $this->logsheetQuery($unit, $employee, $from, $to)->get(['log_date'])
            ->countBy(fn (OperatorLogsheet $sheet): string => $sheet->log_date->toDateString());

        $days = [];
        for ($date = $from->copy(); $date->lte($to); $date = $date->addDay()) {
            $key = $date->toDateString();
            $entry = $entries->get($key);
            $code = $entry?->attendance_code_id !== null ? $codes->get($entry->attendance_code_id) : null;
            $presence = $presences->get($key);
            $working = $code !== null && $code->hitung_hadir;

            $days[] = [
                'day' => $date->day,
                'date' => $key,
                'name' => self::DAY_NAMES[$date->dayOfWeek],
                'code' => $code?->code,
                'code_label' => $code?->label,
                'working' => $working,
                'note' => $entry?->attendance_request_id !== null ? $entry->note : null,
                'check_in' => $presence?->check_in_at->timezone(PresenceRecorder::TIMEZONE)->format('H:i'),
                'check_out' => $presence?->check_out_at?->timezone(PresenceRecorder::TIMEZONE)->format('H:i'),
                'late_minutes' => $presence?->late_minutes,
                'status' => $this->calculator->status($working, $presence, $key, $today),
                'hours' => $this->workHours->day($code, $presence, $key),
                'logsheet' => (int) ($logsheets[$key] ?? 0),
                'aktivitas' => ($activities->get($key) ?? collect())->map(fn (ActivityLog $log): array => [
                    'time' => $log->created_at->timezone(PresenceRecorder::TIMEZONE)->format('H:i'),
                    'description' => $log->description,
                ])->values()->all(),
            ];
        }

        return $days;
    }

    /**
     * @param  list<int>  $employeeIds
     * @return Collection<int, WorkScheduleEntry>
     */
    private function entries(Unit $unit, int $month, int $year, array $employeeIds): Collection
    {
        $schedules = WorkSchedule::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->pluck('id');

        return WorkScheduleEntry::query()->whereIn('work_schedule_id', $schedules)->whereIn('employee_id', $employeeIds)->get();
    }

    /**
     * Approved tukar shift of the month per employee: shifts worked for a
     * colleague (menggantikan) and shifts handed over (digantikan).
     *
     * @param  list<int>  $employeeIds
     * @return array<int, array{menggantikan: int, digantikan: int}>
     */
    private function tukarShift(Unit $unit, array $employeeIds, Carbon $from, Carbon $to): array
    {
        $result = [];
        $requests = AttendanceRequest::query()->where('unit_id', $unit->id)
            ->where('type', AttendanceRequestType::TukarShift->value)
            ->where('status', AttendanceRequestStatus::Disetujui->value)
            ->get(['id', 'employee_id', 'substitute_employee_id', 'applied']);

        foreach ($requests as $request) {
            foreach ((array) $request->applied as $cell) {
                if (! in_array($cell['employee_id'], $employeeIds, true) || $cell['date'] < $from->toDateString() || $cell['date'] > $to->toDateString()) {
                    continue;
                }

                $result[$cell['employee_id']] ??= ['menggantikan' => 0, 'digantikan' => 0];
                $result[$cell['employee_id']][$cell['to'] === 'OFF' ? 'digantikan' : 'menggantikan']++;
            }
        }

        return $result;
    }

    /**
     * What the employee saved under their account in the month.
     *
     * @return array<string, int>
     */
    private function pekerjaan(Unit $unit, Employee $employee, int $month, int $year, Carbon $from, Carbon $to): array
    {
        $userId = $employee->user_id;
        $monthly = fn (string $model): int => $userId === null ? 0
            : $model::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->where('input_by', $userId)->count();

        return [
            'logsheet' => $this->logsheetQuery($unit, $employee, $from, $to)->count(),
            'mutasi' => $userId === null ? 0 : OperatorMutasi::query()->where('unit_id', $unit->id)->where('input_by', $userId)
                ->whereDate('tanggal', '>=', $from->toDateString())->whereDate('tanggal', '<=', $to->toDateString())->count(),
            'patrol_check' => $monthly(OperasiPatrolCheckMesin::class),
            'kondisi_abnormal' => $monthly(KondisiAbnormal::class),
            'unsafe' => $monthly(K3KondisiK3::class),
            'flm' => $monthly(OperasiFlmMonitoring::class),
            'program_5s5r' => $monthly(OperasiProgram5s5rItem::class),
            'aktivitas' => $userId === null ? 0 : ActivityLog::query()->where('user_id', $userId)
                ->where('created_at', '>=', $from->copy()->shiftTimezone(PresenceRecorder::TIMEZONE)->utc())
                ->where('created_at', '<=', $to->copy()->endOfDay()->shiftTimezone(PresenceRecorder::TIMEZONE)->utc())
                ->count(),
        ];
    }

    /**
     * The bagian of an employee: the divisi (shift operators and HAR field
     * staff get theirs from the regu / jabatan), else Umum.
     */
    public static function bagianOf(Employee $employee): string
    {
        $division = $employee->division ?: Employee::fieldDivision($employee->position, $employee->regu);

        return isset(self::BAGIAN[(string) $division]) ? (string) $division : 'umum';
    }

    /**
     * The pekerjaan labels per bagian, Total Aktivitas last.
     *
     * @return array<string, array<string, string>>
     */
    public static function pekerjaanLabels(): array
    {
        $labels = ['operasi' => self::PEKERJAAN];

        foreach (self::BAGIAN_PEKERJAAN as $bagian => $items) {
            $labels[$bagian] = [...array_map(fn (array $item): string => $item[0], $items), 'aktivitas' => 'Total Aktivitas'];
        }

        return $labels;
    }

    /**
     * What a non-Operasi employee saved under their account in the month.
     *
     * @return array<string, int>
     */
    private function bagianPekerjaan(string $bagian, Unit $unit, Employee $employee, int $month, int $year, Carbon $from, Carbon $to): array
    {
        $userId = $employee->user_id;
        $fromUtc = $from->copy()->shiftTimezone(PresenceRecorder::TIMEZONE)->utc();
        $toUtc = $to->copy()->endOfDay()->shiftTimezone(PresenceRecorder::TIMEZONE)->utc();
        $counts = [];

        foreach (self::BAGIAN_PEKERJAAN[$bagian] as $key => [, $table, $how]) {
            if ($userId === null) {
                $counts[$key] = 0;

                continue;
            }

            $query = DB::table($table)->where('unit_id', $unit->id);
            $counts[$key] = match ($how) {
                'ym' => $query->where('year', $year)->where('month', $month)->where('input_by', $userId)->count(),
                'checked' => $query->where('checked_by', $userId)->whereBetween('checked_at', [$fromUtc, $toUtc])
                    ->pluck('checked_at')
                    ->map(fn ($at): string => Carbon::parse($at, 'UTC')->timezone(PresenceRecorder::TIMEZONE)->toDateString())
                    ->unique()->count(),
                default => $query->where('input_by', $userId)->whereBetween('created_at', [$fromUtc, $toUtc])->count(),
            };
        }

        $counts['aktivitas'] = $userId === null ? 0 : ActivityLog::query()->where('user_id', $userId)
            ->whereBetween('created_at', [$fromUtc, $toUtc])->count();

        return $counts;
    }

    /**
     * The logsheets of the month the employee filled: named as the operator or saved under their account.
     *
     * @return Builder<OperatorLogsheet>
     */
    private function logsheetQuery(Unit $unit, Employee $employee, Carbon $from, Carbon $to): Builder
    {
        return OperatorLogsheet::query()->where('unit_id', $unit->id)
            ->whereDate('log_date', '>=', $from->toDateString())->whereDate('log_date', '<=', $to->toDateString())
            ->where(fn (Builder $query) => $query->where('operator_employee_id', $employee->id)
                ->when($employee->user_id !== null, fn (Builder $q) => $q->orWhere('input_by', $employee->user_id)));
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function period(int $month, int $year): array
    {
        $from = Carbon::create($year, $month, 1)->startOfDay();

        return [$from, $from->copy()->endOfMonth()->startOfDay()];
    }
}
