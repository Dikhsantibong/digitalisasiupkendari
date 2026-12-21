<?php

namespace App\Http\Controllers\Operator;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Unit;
use App\Models\User;
use App\Services\Monitoring\ModuleAccess;
use App\Services\Operator\OperatorResume;
use App\Services\Operator\PresenceRecorder;
use App\Services\Operator\ResumeCompliance;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use Barryvdh\DomPDF\Facade\Pdf;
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
 */
class ResumeController extends Controller
{
    public function __construct(
        private readonly OperatorResume $resume,
        private readonly PresenceRecorder $presence,
        private readonly ResumeCompliance $compliance,
        private readonly ModuleAccess $monitoringAccess,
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

        return Inertia::render('operator/resume/index', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year, 'employee_id' => $detail?->id],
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
