<?php

namespace App\Http\Controllers\Operator;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Monitoring\ModuleAccess;
use App\Services\Operator\OperatorResume;
use App\Services\Operator\PresenceRecorder;
use App\Services\Operator\ResumeCompliance;
use App\Services\Operator\WorkHours;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Resume Statistik — every employee's own summary; the pekerjaan follow their
 * bagian (Operasi, Pemeliharaan, K3, PdM, Logistik, Fuel Facility; user,
 * 2026-12-10). For Operasi: realisasi shift harian per operator:
 * kehadiran against the Jadwal Shift, tukar shift and the work saved, plus the
 * day-by-day detail of one employee ({@see OperatorResume}).
 *
 * The approvers (operator.absensi.write) and the read-only supervisors
 * (operator.absensi.view without presensi, e.g. TL Operasi, Manager UL) see
 * every employee of the unit; an operator sees only their own resume.
 *
 * Kepatuhan input (user, 2026-12-16): what each employee was scheduled to
 * input and did or did not — jadwal tasks, logsheet hours of their shifts and
 * status mesin ({@see ResumeCompliance}); deferred props, and a plain
 * black-and-white PDF per employee (pdf()).
 *
 * Monitoring User (user, 2026-12-24): on the desktop, whoever sees every
 * employee reads them in one table with the jam datang, jam pulang and jam
 * kerja of a date; only the Super Admin corrects them (updateHours(),
 * {@see WorkHours}).
 */
class ResumeController extends Controller
{
    public function __construct(
        private readonly OperatorResume $resume,
        private readonly PresenceRecorder $presence,
        private readonly ResumeCompliance $compliance,
        private readonly ModuleAccess $monitoringAccess,
        private readonly WorkHours $workHours,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        [$unit, $units, $month, $year, $now, $employees, $selected, $detail, $seesAll, $me] = $this->resolve($request);

        // Computed once for both deferred props (the jadwal of every table × day of the month).
        $compliance = null;
        $kepatuhan = function () use (&$compliance, $unit, $employees, $month, $year): array {
            return $compliance ??= $this->compliance->forEmployees($unit, array_column($employees, 'id'), $month, $year);
        };

        $canMonitoring = $user->hasPermissionTo(PermissionName::MonitoringView);
        $date = $this->workDate($request, $month, $year, $now);
        $day = Carbon::parse($date);

        return Inertia::render('operator/resume/index', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year, 'employee_id' => $detail?->id, 'date' => $date],
            // The desktop table opens one employee only when asked for.
            'detail_open' => $seesAll && $detail !== null && $request->integer('employee_id') === $detail->id,
            'period_label' => Indonesian::monthName($month).' '.$year,
            'can_monitoring' => $canMonitoring,
            'capabilities' => $canMonitoring ? $this->monitoringAccess->capabilities($user) : null,
            'options' => [
                'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->all(),
                'years' => range($now->year - 1, $now->year + 1),
                'pekerjaan' => OperatorResume::PEKERJAAN,
                // Each employee's pekerjaan follow their bagian (row.bagian).
                'pekerjaan_bagian' => OperatorResume::pekerjaanLabels(),
                'absen' => OperatorResume::ABSENCE_CODES,
            ],
            'employees' => $employees,
            'selected' => $selected,
            'days' => $detail !== null ? $this->resume->days($unit, $detail, $month, $year) : [],
            'sees_all' => $seesAll,
            'me_id' => $me?->id,
            // Jam datang, jam pulang & jam kerja of one date, per employee.
            'hours' => $seesAll ? (object) $this->workHours->forDate($unit, array_column($employees, 'id'), $date) : null,
            'date_label' => Indonesian::dayName($day).', '.Indonesian::longDate($day),
            'last_date' => WorkHours::lastDate(),
            'can_edit_hours' => $user->isSuperAdmin(),
            // Per employee: the counts only; the lists for the selected one.
            'kepatuhan_ringkas' => Inertia::defer(fn (): array => collect($kepatuhan())->map(fn (array $row): array => [
                'jadwal' => collect($row['jadwal'])->only(['total', 'diinput', 'tidak', 'berjalan'])->all(),
                'logsheet' => $row['logsheet'] === null ? null : collect($row['logsheet'])->only(['shifts', 'jam_wajib', 'jam_diisi', 'jam_kosong', 'status_wajib', 'status_kosong'])->all(),
                'mutasi' => $row['mutasi'] === null ? null : collect($row['mutasi'])->only(['wajib', 'kosong'])->all(),
                'penjadwalan' => count($row['penjadwalan']),
            ])->all(), 'kepatuhan'),
            'kepatuhan' => Inertia::defer(fn (): ?array => $detail !== null ? ($kepatuhan()[$detail->id] ?? null) : null, 'kepatuhan'),
        ]);
    }

    /**
     * The resume of one employee as a plain A4 PDF: kehadiran, kegiatan,
     * kepatuhan input (jadwal, logsheet, status mesin) and the day-by-day list.
     */
    public function pdf(Request $request): HttpResponse
    {
        [$unit, , $month, $year, , , $selected, $detail] = $this->resolve($request);
        abort_if($detail === null || $selected === null, 404);

        $kepatuhan = $this->compliance->forEmployees($unit, [$detail->id], $month, $year)[$detail->id];
        $period = Indonesian::monthName($month).' '.$year;

        $pdf = Pdf::loadView('operator.resume-pdf', [
            'unit' => $unit,
            'periodLabel' => $period,
            'employee' => $selected,
            'pekerjaan' => OperatorResume::pekerjaanLabels()[$selected['bagian']] ?? OperatorResume::PEKERJAAN,
            'absen' => OperatorResume::ABSENCE_CODES,
            'days' => $this->resume->days($unit, $detail, $month, $year),
            'kepatuhan' => $kepatuhan,
            'printedAt' => Carbon::now(PresenceRecorder::TIMEZONE)->format('d/m/Y H:i'),
            ...JadwalPdf::logos(),
        ])->setPaper('a4', 'portrait');

        $filename = sprintf('Resume_%s_%04d_%02d.pdf', preg_replace('/[^A-Za-z0-9]+/', '_', $selected['name']), $year, $month);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Corrects the jam datang & jam pulang of one employee on one work date.
     */
    public function updateHours(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat mengubah jam kerja.');

        $validated = $request->validate([
            'employee_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.WorkHours::lastDate()],
            'check_in' => ['required', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i'],
        ], [
            'check_in.required' => 'Jam datang wajib diisi.',
            'check_in.date_format' => 'Jam datang harus berupa jam dan menit, misalnya 08:00.',
            'check_out.date_format' => 'Jam pulang harus berupa jam dan menit, misalnya 16:00.',
            'date.*' => 'Tanggal kerja tidak valid atau belum terjadi.',
        ]);

        $employee = Employee::query()->with('unit')->findOrFail($validated['employee_id']);
        $result = $this->workHours->save($employee, $validated['date'], $validated['check_in'], $validated['check_out'] ?? null);

        if ($result === null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Tidak ada jam yang berubah.']);

            return back();
        }

        $presence = $result['presence'];
        $after = ['check_in' => $this->workHours->clock($presence->check_in_at), 'check_out' => $this->workHours->clock($presence->check_out_at)];
        $dateLabel = Indonesian::longDate(Carbon::parse($validated['date']));
        $change = fn (string $key): string => $result['before'][$key] === $after[$key]
            ? ($after[$key] ?? 'kosong')
            : ($result['before'][$key] ?? 'kosong').' → '.($after[$key] ?? 'kosong');

        $this->activityLogger->log(
            $result['created'] ? ActivityEvent::Created : ActivityEvent::Updated,
            ($result['created'] ? 'Mengisi' : 'Mengubah')." jam kerja {$employee->name} ({$dateLabel}): datang {$change('check_in')}, pulang {$change('check_out')}",
            $presence,
            ['before' => $result['before'], 'after' => $after],
            unit: $presence->unit_id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Jam kerja {$employee->name} ({$dateLabel}) disimpan."]);

        return back();
    }

    /**
     * The date whose jam kerja is shown: the asked one when it lies in the
     * month and has come, else today, else the month's last day (its first for
     * a month still to come).
     */
    private function workDate(Request $request, int $month, int $year, Carbon $now): string
    {
        $first = Carbon::create($year, $month, 1)->toDateString();
        $end = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
        $asked = $request->input('date');

        if (is_string($asked) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $asked) === 1 && $asked >= $first && $asked <= min($end, WorkHours::lastDate())) {
            return $asked;
        }

        $today = $now->toDateString();

        return match (true) {
            $today < $first => $first,
            $today > $end => $end,
            default => $today,
        };
    }

    /**
     * The unit, period and employees the viewer may see, and the selected one.
     *
     * @return array{0: Unit, 1: Collection<int, Unit>, 2: int, 3: int, 4: Carbon, 5: list<array<string, mixed>>, 6: array<string, mixed>|null, 7: Employee|null, 8: bool, 9: Employee|null}
     */
    private function resolve(Request $request): array
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorPresensi) || $user->hasPermissionTo(PermissionName::OperatorAbsensiView), 403);

        $me = $this->presence->employeeOf($user);
        $seesAll = $this->seesAll($user);
        abort_if(! $seesAll && $me === null, 403, 'Akun Anda belum terhubung ke data pegawai.');

        $units = $seesAll
            ? Unit::query()->visibleTo($user)->orderBy('name')->get(['id', 'name'])
            : Unit::query()->whereKey($me->unit_id)->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', (int) $request->integer('unit_id'))
            ?? ($me !== null ? $units->firstWhere('id', $me->unit_id) : null)
            ?? $units->first();
        abort_unless($user->canAccessUnit($unit), 403);

        $now = Carbon::now(PresenceRecorder::TIMEZONE);
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = max(2000, min(2100, (int) ($request->integer('year') ?: $now->year)));

        $employees = $this->resume->employees($unit, $month, $year, $seesAll ? null : $me);

        // The day-by-day detail: the chosen employee, the viewer's own row, or the first one.
        $selectedId = $seesAll ? (int) $request->integer('employee_id') : $me->id;
        $selected = collect($employees)->firstWhere('id', $selectedId)
            ?? collect($employees)->firstWhere('id', $me?->id)
            ?? ($employees[0] ?? null);
        $detail = $selected !== null ? Employee::query()->find($selected['id']) : null;

        return [$unit, $units, $month, $year, $now, $employees, $selected, $detail, $seesAll, $me];
    }

    private function seesAll(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::OperatorAbsensiWrite)
            || ($user->hasPermissionTo(PermissionName::OperatorAbsensiView) && ! $user->hasPermissionTo(PermissionName::OperatorPresensi));
    }
}
