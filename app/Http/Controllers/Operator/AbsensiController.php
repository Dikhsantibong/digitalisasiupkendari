<?php

namespace App\Http\Controllers\Operator;

use App\Enums\ActivityEvent;
use App\Enums\AttendanceCodeType;
use App\Enums\PermissionName;
use App\Enums\ScheduleGroupType;
use App\Http\Controllers\Controller;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\Holiday;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\ActivityLogger;
use App\Services\Operator\AbsensiDocumentBuilder;
use App\Services\Operator\AttendanceCalculator;
use App\Services\Operator\AttendanceRoster;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Absensi & Jadwal Kerja — part of the standalone OPERATOR module (not
 * OPERASI). One monthly sheet per unit showing both rosters from
 * {@see AttendanceRoster}: Kerja Shift (operators by regu) on top, Non Shift
 * (Project Leader & Koordinator) below. Rows are employees, columns the days of
 * the month, each cell an attendance code. Cells are stored per roster in the
 * matching {@see WorkSchedule} (group_type shift / non_shift) so the absensi
 * report keeps reading one group at a time. The recap (counts & % hadir) is
 * computed live on the page from the codes' `hitung_hadir` flag, matching
 * {@see AttendanceCalculator}.
 *
 * Guarded by operator.absensi.view (read) / .write (edit) plus a unit-scope
 * check. The project leader (a senior operator) and TL Operasi hold write.
 */
class AbsensiController extends Controller
{
    private const DAY_NAMES = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly AttendanceRoster $roster,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorAbsensiView), 403);

        $units = Unit::query()->visibleTo($user)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();

        $now = Carbon::now();
        $year = (int) ($request->integer('year') ?: $now->year);
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));

        $codes = AttendanceCode::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $codeById = $codes->keyBy('id');

        $entries = WorkSchedule::query()->with('entries')
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->get()->flatMap->entries;

        $cells = [];
        $notes = [];
        foreach ($entries as $entry) {
            $code = $codeById->get($entry->attendance_code_id)?->code;
            if ($code !== null) {
                $cells[$entry->employee_id][(int) $entry->work_date->day] = $code;
            }
            // Cells set by an approved Pengajuan Absensi (izin / sakit / cuti / tukar shift).
            if ($entry->attendance_request_id !== null && $entry->note !== null) {
                $notes[$entry->employee_id][(int) $entry->work_date->day] = $entry->note;
            }
        }

        $holidays = Holiday::query()->whereYear('date', $year)->whereMonth('date', $month)->get(['date', 'description']);

        // The presensi (absen masuk / pulang) of the month: the real attendance
        // behind each schedule cell, per employee and day.
        $presence = [];
        foreach (EmployeePresence::query()->where('unit_id', $unit->id)->whereYear('work_date', $year)->whereMonth('work_date', $month)->get() as $p) {
            $presence[$p->employee_id][(int) $p->work_date->day] = [
                'in' => $p->check_in_at->timezone(PresenceRecorder::TIMEZONE)->format('H:i'),
                'out' => $p->check_out_at?->timezone(PresenceRecorder::TIMEZONE)->format('H:i'),
                'late' => $p->late_minutes,
                'shift' => $p->shift_code,
                'note' => $p->check_in_note,
            ];
        }

        $days = collect(range(1, Carbon::create($year, $month, 1)->daysInMonth))
            ->map(function (int $day) use ($year, $month, $holidays): array {
                $date = Carbon::create($year, $month, $day);
                $holiday = $holidays->first(fn (Holiday $h): bool => $h->date->day === $day);

                return [
                    'day' => $day,
                    'name' => self::DAY_NAMES[$date->dayOfWeek],
                    'is_weekend' => $date->isWeekend(),
                    'is_holiday' => $holiday !== null,
                    'holiday' => $holiday?->description,
                ];
            })->all();

        $section = fn (ScheduleGroupType $group): array => [
            'key' => $group->value,
            'label' => $group === ScheduleGroupType::Shift ? 'Kerja Shift' : 'Non Shift',
            'employees' => $this->roster->employees($unit, $group)->map(fn (Employee $e): array => [
                'id' => $e->id,
                'name' => $e->name,
                'nip' => $e->nip,
                'position' => $e->position,
                'regu' => $e->regu,
                'is_shift_leader' => $e->is_shift_leader,
                'cells' => $cells[$e->id] ?? (object) [],
                'notes' => $notes[$e->id] ?? (object) [],
                'presence' => $presence[$e->id] ?? (object) [],
            ])->all(),
        ];

        return Inertia::render('operator/absensi/index', [
            'filters' => ['unit_id' => $unit->id, 'year' => $year, 'month' => $month],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'options' => [
                'units' => $units->all(),
                'years' => range($now->year - 1, $now->year + 1),
            ],
            'days' => $days,
            'sections' => [$section(ScheduleGroupType::Shift), $section(ScheduleGroupType::NonShift)],
            'codes' => $codes->map(fn (AttendanceCode $c): array => [
                'code' => $c->code,
                'label' => $c->label,
                'type' => $c->type->value,
                'hitung_hadir' => $c->hitung_hadir,
                'jam_mulai' => $c->jam_mulai,
                'jam_selesai' => $c->jam_selesai,
            ])->all(),
            'patterns' => $this->roster->shiftSequences($unit)
                ->map(fn (array $codes, string $regu): array => ['regu' => $regu, 'sequence' => implode(', ', $codes)])
                ->values()->all(),
            'today' => Carbon::now(PresenceRecorder::TIMEZONE)->toDateString(),
            'can_write' => $user->hasPermissionTo(PermissionName::OperatorAbsensiWrite),
            'is_super_admin' => $user->isSuperAdmin(),
        ]);
    }

    /**
     * PDF (A4 landscape) of the month's sheet: Kerja Shift then Non Shift, with
     * the per-employee recap and attendance percentage.
     */
    public function pdf(Request $request, AbsensiDocumentBuilder $builder): HttpResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorAbsensiView), 403);

        [$unit, $year, $month] = $this->resolveTarget($request);

        $pdf = Pdf::loadView('operator.absensi-pdf', [
            'unit' => $unit,
            'periodLabel' => Indonesian::monthName($month).' '.$year,
            'sections' => [
                $builder->build($unit, $month, $year, ScheduleGroupType::Shift),
                $builder->build($unit, $month, $year, ScheduleGroupType::NonShift),
            ],
            ...JadwalPdf::logos(),
        ])->setPaper('a4', 'landscape');

        $filename = sprintf('Jadwal_Shift_%s_%04d_%02d.pdf', str_replace(' ', '_', $unit->name), $year, $month);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$filename.'"',
        ]);
    }

    /**
     * Bulk upsert the month's cells. Each posted cell is an {employee_id, day,
     * code} triple routed to the employee's roster; a blank/unknown code clears
     * the cell and employees outside both rosters are ignored.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorAbsensiWrite), 403);

        [$unit, $year, $month] = $this->resolveTarget($request);

        $validated = $request->validate($this->cellRules());

        DB::transaction(fn () => $this->saveCells($unit, $year, $month, $validated['cells'] ?? [], $user->id));

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan absensi {$unit->name} {$month}/{$year}",
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Absensi disimpan.']);

        return back();
    }

    /**
     * Fill the whole month. Operators carry on the schedule the user started
     * (user, 2026-11-26): the cells typed on screen (sent along and saved
     * first) or, in a month only partly filled, the saved cells are the seed,
     * and the rotation that fits them fills the rest
     * ({@see AttendanceRoster::planFromSeed}). A regu mate without a seed
     * follows the seeded one, so a regu of any size moves together. Without
     * any seed an operator follows the regu pattern, continuing from last
     * month where possible. Non Shift staff get office hours. Seeded and typed
     * cells, absence codes already entered (Cuti, Sakit, Izin, Alpha) and the
     * cells set by an approved Pengajuan Absensi (izin / sakit / cuti / tukar
     * shift) are kept; everything stays editable afterwards.
     */
    public function generate(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorAbsensiWrite), 403);

        [$unit, $year, $month] = $this->resolveTarget($request);
        $validated = $request->validate($this->cellRules());

        $codes = AttendanceCode::query()->where('is_active', true)->get(['id', 'code', 'type']);
        $codeIds = $codes->pluck('id', 'code');
        $codeById = $codes->pluck('code', 'id');
        $absenceIds = $codes->where('type', AttendanceCodeType::Absence)->pluck('id')->all();

        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $sequences = $this->roster->shiftSequences($unit);
        $tails = $this->previousMonthTails($unit, $year, $month, $codeById);
        $holidayDays = Holiday::query()->whereYear('date', $year)->whereMonth('date', $month)->get(['date'])
            ->map(fn (Holiday $h): int => $h->date->day)->all();
        $officeHours = $this->roster->planNonShift($year, $month, $holidayDays);

        // The cells typed on screen: the start of the schedule, kept as typed.
        $typed = [];

        foreach ($validated['cells'] ?? [] as $cell) {
            if ((string) ($cell['code'] ?? '') !== '' && $cell['day'] <= $daysInMonth) {
                $typed[(int) $cell['employee_id']][(int) $cell['day']] = (string) $cell['code'];
            }
        }

        DB::transaction(function () use ($unit, $year, $month, $user, $validated, $typed, $codeIds, $codeById, $absenceIds, $daysInMonth, $sequences, $tails, $officeHours): void {
            $this->saveCells($unit, $year, $month, $validated['cells'] ?? [], $user->id);

            foreach (ScheduleGroupType::cases() as $group) {
                $schedule = $this->schedule($unit, $year, $month, $group, $user->id);
                $schedule->generated_at = now();
                $schedule->save();

                $entries = $schedule->entries()->get();
                $kept = $entries
                    ->filter(fn ($entry): bool => in_array($entry->attendance_code_id, $absenceIds, true) || $entry->attendance_request_id !== null)
                    ->map(fn ($entry): string => $entry->employee_id.':'.$entry->work_date->day)
                    ->flip();
                $saved = [];

                foreach ($entries as $entry) {
                    if ($entry->attendance_code_id !== null && $codeById->has($entry->attendance_code_id)) {
                        $saved[$entry->employee_id][$entry->work_date->day] = $codeById->get($entry->attendance_code_id);
                    }
                }

                $employees = $this->roster->employees($unit, $group);
                $plans = [];

                if ($group === ScheduleGroupType::Shift) {
                    $seeded = [];
                    $reguPlans = [];

                    foreach ($employees as $employee) {
                        $savedRow = $saved[$employee->id] ?? [];
                        $seed = $typed[$employee->id] ?? (count($savedRow) < $daysInMonth ? $savedRow : []);

                        if ($seed === []) {
                            continue;
                        }

                        foreach (array_keys($seed) as $day) {
                            $kept->put($employee->id.':'.$day, true);
                        }

                        $plan = $this->roster->planFromSeed($sequences->get($employee->regu, []), $seed, $daysInMonth);

                        if ($plan !== null) {
                            $seeded[$employee->id] = $plan;
                            $reguPlans[$employee->regu] ??= $plan;
                        }
                    }

                    foreach ($employees as $employee) {
                        $plans[$employee->id] = $seeded[$employee->id]
                            ?? $reguPlans[$employee->regu]
                            ?? ($sequences->has($employee->regu) ? $this->roster->planShift($sequences->get($employee->regu), $tails[$employee->id] ?? [], $daysInMonth) : []);
                    }
                } else {
                    foreach ($employees as $employee) {
                        $plans[$employee->id] = $officeHours;

                        foreach (array_keys($typed[$employee->id] ?? []) as $day) {
                            $kept->put($employee->id.':'.$day, true);
                        }
                    }
                }

                $rows = [];

                foreach ($employees as $employee) {
                    foreach ($plans[$employee->id] as $index => $code) {
                        $day = $index + 1;
                        if ($kept->has($employee->id.':'.$day)) {
                            continue;
                        }

                        $rows[] = ['employee_id' => $employee->id, 'day' => $day, 'attendance_code_id' => $codeIds[$code] ?? null, 'regu' => $employee->regu];
                    }
                }

                $this->putEntries($schedule, $year, $month, $rows);
            }
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Isi otomatis absensi {$unit->name} {$month}/{$year}",
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Jadwal terisi otomatis mengikuti pola awal. Cuti/Sakit/Izin/Alpha dan hasil pengajuan (tukar shift) tetap dipertahankan.']);

        return back();
    }

    /**
     * Empty the month's sheet (both rosters) to start over. Cells set by an
     * approved Pengajuan Absensi stay: cancelling the pengajuan reverts them.
     */
    public function reset(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorAbsensiWrite), 403);

        [$unit, $year, $month] = $this->resolveTarget($request);

        DB::transaction(function () use ($unit, $year, $month): void {
            $schedules = WorkSchedule::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->get();

            foreach ($schedules as $schedule) {
                $schedule->entries()->whereNull('attendance_request_id')->delete();
                $schedule->generated_at = null;
                $schedule->save();
            }
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Reset jadwal shift {$unit->name} {$month}/{$year}",
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Jadwal dikosongkan. Hasil pengajuan yang disetujui tetap dipertahankan.']);

        return back();
    }

    /**
     * Super Admin override of an employee's attendance status on a specific date
     * (e.g. changing Tidak Hadir → Hadir / Terlambat or back to Tidak Hadir).
     * Restricted strictly to the Super Admin role.
     */
    public function updatePresence(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat mengubah status kehadiran.');

        [$unit, $year, $month] = $this->resolveTarget($request);

        $validated = $request->validate([
            'employee_id' => ['required', 'integer'],
            'day' => ['required', 'integer', 'min:1', 'max:31'],
            'status' => ['required', 'in:hadir,terlambat,tidak_hadir'],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i'],
            'late_minutes' => ['nullable', 'integer', 'min:1', 'max:720'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $day = (int) $validated['day'];
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        if ($day > $daysInMonth) {
            throw ValidationException::withMessages(['day' => 'Tanggal tidak valid untuk bulan yang dipilih.']);
        }

        $employee = Employee::query()
            ->where('id', (int) $validated['employee_id'])
            ->where('unit_id', $unit->id)
            ->firstOrFail();

        $workDate = Carbon::create($year, $month, $day, 0, 0, 0, PresenceRecorder::TIMEZONE)->toDateString();
        $existing = EmployeePresence::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $workDate)
            ->first();

        if ($validated['status'] === AttendanceCalculator::TIDAK_HADIR) {
            $existing?->delete();

            $this->activityLogger->log(
                ActivityEvent::Updated,
                "Mengubah status kehadiran {$employee->name} ({$workDate}) menjadi Tidak Hadir di {$unit->name}",
                unit: $unit->id,
            );

            Inertia::flash('toast', ['type' => 'success', 'message' => "Status kehadiran {$employee->name} ({$workDate}) diubah menjadi Tidak Hadir."]);

            return back();
        }

        $scheduledCode = WorkScheduleEntry::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $workDate)
            ->whereNotNull('attendance_code_id')
            ->with('attendanceCode')
            ->first()?->attendanceCode;

        $checkInHm = $validated['check_in']
            ?? $existing?->check_in_at?->timezone(PresenceRecorder::TIMEZONE)->format('H:i')
            ?? substr((string) ($scheduledCode?->jam_mulai ?? '08:00'), 0, 5);

        $checkInAt = Carbon::createFromFormat('Y-m-d H:i', "{$workDate} {$checkInHm}", PresenceRecorder::TIMEZONE);

        $checkOutHm = array_key_exists('check_out', $validated)
            ? $validated['check_out']
            : ($existing?->check_out_at?->timezone(PresenceRecorder::TIMEZONE)->format('H:i')
                ?? ($scheduledCode?->jam_selesai !== null ? substr($scheduledCode->jam_selesai, 0, 5) : null));

        $checkOutAt = null;
        if ($checkOutHm !== null && $checkOutHm !== '') {
            $checkOutAt = Carbon::createFromFormat('Y-m-d H:i', "{$workDate} {$checkOutHm}", PresenceRecorder::TIMEZONE);
            if ($checkOutAt->lessThanOrEqualTo($checkInAt)) {
                $checkOutAt = $checkOutAt->addDay();
            }
            $checkOutAt = $checkOutAt->timezone(config('app.timezone'));
        }
        $checkInAt = $checkInAt->timezone(config('app.timezone'));

        $lateMinutes = $validated['status'] === AttendanceCalculator::TERLAMBAT
            ? (int) ($validated['late_minutes'] ?? 1)
            : 0;

        $note = trim((string) ($validated['note'] ?? ''));
        if ($note === '') {
            $note = $existing?->check_in_note ?: 'Diubah manual oleh Super Admin';
        }

        $lat = $existing?->check_in_latitude ?? $unit->latitude ?? '0.0000000';
        $lng = $existing?->check_in_longitude ?? $unit->longitude ?? '0.0000000';
        $distance = $existing?->check_in_distance_m ?? 0;

        $attributes = [
            'unit_id' => $unit->id,
            'employee_id' => $employee->id,
            'user_id' => $employee->user_id,
            'work_date' => $workDate,
            'shift_code' => $scheduledCode?->code,
            'check_in_at' => $checkInAt,
            'check_in_latitude' => $lat,
            'check_in_longitude' => $lng,
            'check_in_distance_m' => $distance,
            'late_minutes' => $lateMinutes,
            'check_in_note' => $note,
            'check_out_at' => $checkOutAt,
            'check_out_latitude' => $checkOutAt !== null ? ($existing?->check_out_latitude ?? $lat) : null,
            'check_out_longitude' => $checkOutAt !== null ? ($existing?->check_out_longitude ?? $lng) : null,
            'check_out_distance_m' => $checkOutAt !== null ? ($existing?->check_out_distance_m ?? $distance) : null,
        ];

        if ($existing !== null) {
            $existing->update($attributes);
        } else {
            EmployeePresence::query()->create($attributes);
        }

        $statusLabel = $validated['status'] === AttendanceCalculator::TERLAMBAT ? 'Hadir (Terlambat)' : 'Hadir';

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Mengubah status kehadiran {$employee->name} ({$workDate}) menjadi {$statusLabel} di {$unit->name}",
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Status kehadiran {$employee->name} ({$workDate}) diubah menjadi {$statusLabel}."]);

        return back();
    }

    /**
     * @return array<string, list<string>>
     */
    private function cellRules(): array
    {
        return [
            'cells' => ['array'],
            'cells.*.employee_id' => ['required', 'integer'],
            'cells.*.day' => ['required', 'integer', 'min:1', 'max:31'],
            'cells.*.code' => ['nullable', 'string'],
        ];
    }

    /**
     * Save edited cells, each to the roster (shift / non shift) of its employee.
     *
     * @param  list<array{employee_id: int, day: int, code?: string|null}>  $cells
     */
    private function saveCells(Unit $unit, int $year, int $month, array $cells, int $userId): void
    {
        $codes = AttendanceCode::query()->where('is_active', true)->pluck('id', 'code');
        $groups = $this->rosterGroups($unit);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $rows = [];

        foreach ($cells as $cell) {
            $member = $groups->get($cell['employee_id']);
            if ($member === null || $cell['day'] > $daysInMonth) {
                continue;
            }

            $code = (string) ($cell['code'] ?? '');
            $rows[$member['group']->value][] = [
                'employee_id' => $cell['employee_id'],
                'day' => $cell['day'],
                'attendance_code_id' => $code === '' ? null : ($codes[$code] ?? null),
                'regu' => $member['regu'],
            ];
        }

        foreach ($rows as $group => $groupRows) {
            $this->putEntries($this->schedule($unit, $year, $month, ScheduleGroupType::from($group), $userId), $year, $month, $groupRows);
        }
    }

    /**
     * @return array{0: Unit, 1: int, 2: int}
     */
    private function resolveTarget(Request $request): array
    {
        $request->validate([
            'unit_id' => ['required', 'integer'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($request->user()->canAccessUnit($unit), 403);

        return [$unit, (int) $request->integer('year'), (int) $request->integer('month')];
    }

    private function schedule(Unit $unit, int $year, int $month, ScheduleGroupType $group, int $userId): WorkSchedule
    {
        $schedule = WorkSchedule::query()->firstOrNew([
            'unit_id' => $unit->id,
            'year' => $year,
            'month' => $month,
            'group_type' => $group->value,
        ]);
        $schedule->input_by = $userId;
        $schedule->save();

        return $schedule;
    }

    /**
     * Update or create the schedule's cells. Existing entries are matched in PHP
     * by employee + day: `work_date` is a date column, and an equality match on
     * it misses under SQLite (stored with a time), which would duplicate rows.
     *
     * @param  list<array{employee_id: int, day: int, attendance_code_id: int|null, regu: string|null}>  $rows
     */
    private function putEntries(WorkSchedule $schedule, int $year, int $month, array $rows): void
    {
        $existing = $schedule->entries()->get()->keyBy(fn ($entry): string => $entry->employee_id.':'.$entry->work_date->day);

        foreach ($rows as $row) {
            $attributes = ['attendance_code_id' => $row['attendance_code_id'], 'regu' => $row['regu']];
            $entry = $existing->get($row['employee_id'].':'.$row['day']);

            if ($entry !== null) {
                // Editing a cell set by an approved pengajuan by hand releases it from that pengajuan.
                if ($entry->attendance_request_id !== null && $entry->attendance_code_id !== $row['attendance_code_id']) {
                    $attributes += ['note' => null, 'attendance_request_id' => null];
                }

                $entry->update($attributes);

                continue;
            }

            $schedule->entries()->create([
                'employee_id' => $row['employee_id'],
                'work_date' => Carbon::create($year, $month, $row['day'])->toDateString(),
                ...$attributes,
            ]);
        }
    }

    /**
     * Roster membership keyed by employee id.
     *
     * @return Collection<int, array{group: ScheduleGroupType, regu: string|null}>
     */
    private function rosterGroups(Unit $unit): Collection
    {
        $groups = collect();

        foreach (ScheduleGroupType::cases() as $group) {
            foreach ($this->roster->employees($unit, $group) as $employee) {
                $groups->put($employee->id, ['group' => $group, 'regu' => $employee->regu]);
            }
        }

        return $groups;
    }

    /**
     * The last two codes each shift employee worked in the previous month.
     *
     * @param  Collection<int, string>  $codeById
     * @return array<int, list<string>>
     */
    private function previousMonthTails(Unit $unit, int $year, int $month, Collection $codeById): array
    {
        $previous = Carbon::create($year, $month, 1)->subMonth();

        $schedule = WorkSchedule::query()
            ->where('unit_id', $unit->id)->where('year', $previous->year)->where('month', $previous->month)
            ->where('group_type', ScheduleGroupType::Shift->value)->first();

        if ($schedule === null) {
            return [];
        }

        $tails = [];
        $fromDay = $previous->daysInMonth - 1;

        foreach ($schedule->entries()->whereNotNull('attendance_code_id')->orderBy('work_date')->get() as $entry) {
            if ($entry->work_date->day >= $fromDay && $codeById->has($entry->attendance_code_id)) {
                $tails[$entry->employee_id][] = $codeById->get($entry->attendance_code_id);
            }
        }

        return array_filter($tails, fn (array $tail): bool => count($tail) === 2);
    }
}
