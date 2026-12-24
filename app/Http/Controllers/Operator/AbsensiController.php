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
use App\Models\ShiftPattern;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Services\ActivityLogger;
use App\Services\Operator\AbsensiDocumentBuilder;
use App\Services\Operator\AttendanceCalculator;
use App\Services\Operator\AttendanceRoster;
use App\Services\Operator\PresenceRecorder;
use App\Services\Operator\ShiftSchedulePlanner;
use App\Services\Operator\WorkHours;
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
        private readonly ShiftSchedulePlanner $planner,
        private readonly PresenceRecorder $recorder,
        private readonly WorkHours $workHours,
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
     * Fill the empty days of the month. Operators carry on the schedule the
     * user started — one day is enough — as worked out by
     * {@see ShiftSchedulePlanner}; the cells typed on screen are sent along and
     * saved first. Non Shift staff get office hours. Cells already filled stay
     * (typing date 1 again on a complete row starts it over), as do absence
     * codes (Cuti, Sakit, Izin, Alpha) and the cells set by an approved
     * Pengajuan Absensi. Last month is only read; no other month is written.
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
        $before = $this->monthCodes($unit, $year, $month, $codeById)['codes'];
        $lastMonth = Carbon::create($year, $month, 1)->subMonth();
        $previous = $this->monthCodes($unit, $lastMonth->year, $lastMonth->month, $codeById, withoutRequests: true);
        $patternChangedAt = ShiftPattern::query()->where('unit_id', $unit->id)->where('is_active', true)->max('updated_at');
        $masterFirst = $patternChangedAt !== null && $previous['updated_at'] !== null && Carbon::parse($patternChangedAt)->gt($previous['updated_at']);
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

        DB::transaction(function () use ($unit, $year, $month, $user, $validated, $typed, $codeIds, $codeById, $absenceIds, $daysInMonth, $sequences, $before, $previous, $lastMonth, $masterFirst, $officeHours): void {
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
                $fixed = [];

                foreach ($entries as $entry) {
                    if ($entry->attendance_request_id !== null) {
                        $fixed[$entry->employee_id][$entry->work_date->day] = true;
                    }

                    if ($entry->attendance_code_id !== null && $codeById->has($entry->attendance_code_id)) {
                        $saved[$entry->employee_id][$entry->work_date->day] = $codeById->get($entry->attendance_code_id);
                    }
                }

                $employees = $this->roster->employees($unit, $group);
                $plans = [];

                if ($group === ScheduleGroupType::Shift) {
                    ['plans' => $plans, 'keep' => $keep] = $this->planner->plan(
                        $employees, $sequences, $before, $saved, $typed, $fixed,
                        $previous['codes'], $lastMonth->daysInMonth, $daysInMonth, $masterFirst,
                    );

                    foreach ($keep as $employeeId => $keptDays) {
                        foreach ($keptDays as $day) {
                            $kept->put($employeeId.':'.$day, true);
                        }
                    }
                } else {
                    foreach ($employees as $employee) {
                        $plans[$employee->id] = $officeHours;

                        foreach (array_keys($saved[$employee->id] ?? []) as $day) {
                            $kept->put($employee->id.':'.$day, true);
                        }
                    }
                }

                $rows = [];

                foreach ($employees as $employee) {
                    foreach ($plans[$employee->id] ?? [] as $index => $code) {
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

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hari yang kosong terisi mengikuti jadwal yang sudah Anda isi. Isian yang sudah ada dan bulan lain tidak diubah.']);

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
        ], [
            'check_in.date_format' => 'Jam masuk harus berupa jam dan menit, misalnya 08:00.',
            'check_out.date_format' => 'Jam pulang harus berupa jam dan menit, misalnya 16:00.',
            'late_minutes.*' => 'Menit terlambat harus antara 1 dan 720.',
            'note.max' => 'Catatan paling banyak 255 huruf.',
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

        if ($validated['status'] === AttendanceCalculator::TIDAK_HADIR) {
            $this->writePresence($unit, $employee, $workDate, $validated);

            $this->activityLogger->log(
                ActivityEvent::Updated,
                "Mengubah status kehadiran {$employee->name} ({$workDate}) menjadi Tidak Hadir di {$unit->name}",
                unit: $unit->id,
            );

            Inertia::flash('toast', ['type' => 'success', 'message' => "Status kehadiran {$employee->name} ({$workDate}) diubah menjadi Tidak Hadir."]);

            return back();
        }

        $this->writePresence($unit, $employee, $workDate, $validated);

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
     * Super Admin: marks many cells at once (click or drag in "Ubah Kehadiran")
     * as Hadir, Tepat Waktu, Terlambat or Tidak Hadir. Hadir only fills cells
     * without an absen (times from the scheduled shift), so an existing absen and
     * its late minutes stay; Tepat Waktu takes the late mark off an existing absen;
     * Terlambat sets the late minutes (user, 2026-12-23) — both keep the recorded
     * times; Tidak Hadir removes the absen. Single cells with times go through updatePresence.
     */
    public function updatePresenceBatch(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat mengubah status kehadiran.');

        [$unit, $year, $month] = $this->resolveTarget($request);

        $validated = $request->validate([
            'status' => ['required', 'in:hadir,tepat_waktu,terlambat,tidak_hadir'],
            'late_minutes' => ['nullable', 'required_if:status,terlambat', 'integer', 'min:1', 'max:720'],
            'entries' => ['required', 'array', 'min:1', 'max:1000'],
            'entries.*.employee_id' => ['required', 'integer'],
            'entries.*.day' => ['required', 'integer', 'min:1', 'max:'.Carbon::create($year, $month, 1)->daysInMonth],
        ]);

        $employees = Employee::query()
            ->where('unit_id', $unit->id)
            ->whereIn('id', collect($validated['entries'])->pluck('employee_id')->unique())
            ->get()
            ->keyBy('id');

        $status = $validated['status'];
        $lateMinutes = $status === AttendanceCalculator::TERLAMBAT ? (int) $validated['late_minutes'] : 0;

        $changed = DB::transaction(function () use ($validated, $status, $lateMinutes, $employees, $unit, $year, $month): int {
            $changed = 0;

            foreach (collect($validated['entries'])->unique(fn (array $entry): string => $entry['employee_id'].'-'.$entry['day']) as $entry) {
                $employee = $employees->get((int) $entry['employee_id']);
                if ($employee === null) {
                    continue;
                }

                $workDate = Carbon::create($year, $month, (int) $entry['day'], 0, 0, 0, PresenceRecorder::TIMEZONE)->toDateString();
                $presence = EmployeePresence::query()
                    ->where('employee_id', $employee->id)
                    ->whereDate('work_date', $workDate)
                    ->first(['id', 'late_minutes']);

                $applies = match ($status) {
                    AttendanceCalculator::HADIR => $presence === null,
                    'tepat_waktu' => ($presence?->late_minutes ?? 0) > 0,
                    AttendanceCalculator::TERLAMBAT => $presence === null || (int) $presence->late_minutes !== $lateMinutes,
                    default => $presence !== null,
                };
                if (! $applies) {
                    continue;
                }

                $this->writePresence($unit, $employee, $workDate, [
                    'status' => $status === 'tepat_waktu' ? AttendanceCalculator::HADIR : $status,
                    'late_minutes' => $lateMinutes ?: null,
                ]);
                $changed++;
            }

            return $changed;
        });

        $label = match ($status) {
            AttendanceCalculator::HADIR => 'Hadir',
            'tepat_waktu' => 'Tepat Waktu',
            AttendanceCalculator::TERLAMBAT => "Terlambat {$lateMinutes} menit",
            default => 'Tidak Hadir',
        };

        if ($changed > 0) {
            $this->activityLogger->log(
                ActivityEvent::Updated,
                "Mengubah status kehadiran {$changed} sel menjadi {$label} di {$unit->name} ({$month}/{$year})",
                unit: $unit->id,
            );
        }

        Inertia::flash('toast', $changed > 0
            ? ['type' => 'success', 'message' => "{$changed} sel kehadiran diubah menjadi {$label}."]
            : ['type' => 'info', 'message' => "Tidak ada sel yang berubah: semuanya sudah {$label}."]);

        return back();
    }

    /**
     * Writes one day's absen for the Super Admin override: Tidak Hadir deletes it,
     * Hadir / Terlambat creates or updates it (missing times come from the existing
     * absen, else from the scheduled shift). With only a status, an existing absen
     * keeps everything it recorded and just gets its late minutes changed. The
     * dates follow {@see WorkHours}: an evening time of a Malam shift is the day before.
     *
     * @param  array{status: string, check_in?: ?string, check_out?: ?string, late_minutes?: ?int, note?: ?string}  $validated
     */
    private function writePresence(Unit $unit, Employee $employee, string $workDate, array $validated): void
    {
        $existing = EmployeePresence::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $workDate)
            ->first();

        if ($validated['status'] === AttendanceCalculator::TIDAK_HADIR) {
            $existing?->delete();

            return;
        }

        $lateMinutes = $validated['status'] === AttendanceCalculator::TERLAMBAT
            ? (int) ($validated['late_minutes'] ?? 1)
            : 0;

        if ($existing !== null && array_intersect_key($validated, ['check_in' => true, 'check_out' => true, 'note' => true]) === []) {
            $existing->update(['late_minutes' => $lateMinutes]);

            return;
        }

        $scheduledCode = $this->workHours->shiftOf($employee, $workDate, $existing);

        $checkInHm = ($validated['check_in'] ?? null)
            ?? $existing?->check_in_at?->timezone(PresenceRecorder::TIMEZONE)->format('H:i')
            ?? substr((string) ($scheduledCode?->jam_mulai ?? '08:00'), 0, 5);

        $checkInAt = $this->workHours->checkInAt($workDate, $checkInHm, $this->recorder->shiftWindows($workDate, $scheduledCode));
        // Marked late without a time: the shift start plus the late minutes.
        if ($existing === null && ($validated['check_in'] ?? null) === null) {
            $checkInAt = $checkInAt->addMinutes($lateMinutes);
        }

        $checkOutHm = array_key_exists('check_out', $validated)
            ? $validated['check_out']
            : ($existing?->check_out_at?->timezone(PresenceRecorder::TIMEZONE)->format('H:i')
                ?? ($scheduledCode?->jam_selesai !== null ? substr($scheduledCode->jam_selesai, 0, 5) : null));

        $checkOutAt = null;
        if ($checkOutHm !== null && $checkOutHm !== '') {
            $checkOutAt = $this->workHours->checkOutAt($checkInAt, $checkOutHm)->timezone(config('app.timezone'));
        }
        $checkInAt = $checkInAt->timezone(config('app.timezone'));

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
     * The shift codes of a month per employee and day (read only); `$withoutRequests`
     * leaves out the days an approved pengajuan (tukar shift …) changed.
     *
     * @param  Collection<int, string>  $codeById
     * @return array{codes: array<int, array<int, string>>, updated_at: Carbon|null}
     */
    private function monthCodes(Unit $unit, int $year, int $month, Collection $codeById, bool $withoutRequests = false): array
    {
        $entries = WorkSchedule::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->where('group_type', ScheduleGroupType::Shift->value)
            ->first()?->entries()->whereNotNull('attendance_code_id')
            ->when($withoutRequests, fn ($query) => $query->whereNull('attendance_request_id'))->get() ?? collect();
        $codes = [];

        foreach ($entries as $entry) {
            if ($codeById->has($entry->attendance_code_id)) {
                $codes[$entry->employee_id][$entry->work_date->day] = $codeById->get($entry->attendance_code_id);
            }
        }

        $updatedAt = $entries->max('updated_at');

        return ['codes' => $codes, 'updated_at' => $updatedAt === null ? null : Carbon::parse($updatedAt)];
    }
}
