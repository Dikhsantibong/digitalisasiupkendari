<?php

namespace App\Http\Controllers\UpKendari;

use App\Enums\EducationLevel;
use App\Enums\PermissionName;
use App\Enums\ScheduleGroupType;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\Unit;
use App\Services\Operator\AbsensiDocumentBuilder;
use App\Services\Operator\PresenceRecorder;
use App\Services\UpKendari\KoordinatorWorkforce;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Menu Koordinator Project of UP Kendari (user, 2026-12-29): Absensi and
 * Rincian Tenaga Kerja over UP Kendari and every open pembangkit. Read-only:
 * the units fill in the absensi, the employees are changed in Master Pegawai.
 * The SLA of this menu is the Laporan SLA gabungan (SlaController), its report
 * is {@see KoordinatorLaporanController}.
 */
class KoordinatorController extends Controller
{
    use RendersReportPdf;

    public function __construct(private readonly KoordinatorWorkforce $workforce) {}

    public function absensi(Request $request): InertiaResponse
    {
        [$units, $selected] = $this->target($request);
        [$month, $year] = $this->period($request);
        $groups = $this->workforce->attendance($selected, $month, $year);
        $current = Carbon::now(PresenceRecorder::TIMEZONE)->year;

        return Inertia::render('up-kendari/koordinator/absensi/index', [
            'filters' => ['unit_id' => $this->unitFilter($units, $selected), 'month' => $month, 'year' => $year],
            'options' => [
                'units' => $this->unitOptions($units),
                'years' => collect(range($current - 3, $current + 1))->push($year)->unique()->sort()->values()->all(),
            ],
            'groups' => $groups,
            'totals' => $this->workforce->totals(array_merge(...array_column($groups, 'employees'))),
            ...$this->workforce->attendanceSheets($selected, $month, $year),
        ]);
    }

    public function absensiPdf(Request $request): Response
    {
        [$units, $selected] = $this->target($request);
        [$month, $year] = $this->period($request);
        $groups = $this->workforce->attendance($selected, $month, $year);

        return $this->streamReportPdf($request, 'up-kendari.koordinator.absensi-pdf', [
            'unit' => $this->paperUnit($units, $selected),
            'period' => Indonesian::monthName($month).' '.$year,
            'groups' => $groups,
            'totals' => $this->workforce->totals(array_merge(...array_column($groups, 'employees'))),
            ...JadwalPdf::logos(),
        ], $this->filename('Rekap Absensi Tenaga Kerja', $units, $selected, sprintf('%04d-%02d', $year, $month)));
    }

    /** The Jadwal Shift & Absensi of one unit, day by day, as the unit itself prints it. */
    public function absensiHarian(Request $request, AbsensiDocumentBuilder $builder): Response
    {
        [$units, $selected] = $this->target($request);
        abort_if($selected->count() !== 1, 404);
        [$month, $year] = $this->period($request);
        $unit = $selected->first();

        return $this->streamReportPdf($request, 'operator.absensi-pdf', [
            'unit' => $unit,
            'periodLabel' => Indonesian::monthName($month).' '.$year,
            'sections' => [
                $builder->build($unit, $month, $year, ScheduleGroupType::Shift),
                $builder->build($unit, $month, $year, ScheduleGroupType::NonShift),
            ],
            ...JadwalPdf::logos(),
        ], $this->filename('Absensi Harian', $units, $selected, sprintf('%04d-%02d', $year, $month)), 'landscape');
    }

    public function tenagaKerja(Request $request): InertiaResponse
    {
        [$units, $selected] = $this->target($request);
        $today = Carbon::now(PresenceRecorder::TIMEZONE)->toDateString();

        return Inertia::render('up-kendari/koordinator/tenaga-kerja/index', [
            'filters' => ['unit_id' => $this->unitFilter($units, $selected)],
            'options' => ['units' => $this->unitOptions($units)],
            'groups' => $selected->map(fn (Unit $unit): array => [
                'unit' => ['id' => $unit->id, 'name' => $unit->name],
                'employees' => $this->workforce->employees($unit)->map(fn (Employee $employee): array => $this->employee($employee, $today))->all(),
            ])->values()->all(),
        ]);
    }

    public function tenagaKerjaPdf(Request $request): Response
    {
        [$units, $selected] = $this->target($request);

        return $this->streamReportPdf($request, 'up-kendari.koordinator.tenaga-kerja-pdf', [
            'unit' => $this->paperUnit($units, $selected),
            'today' => Carbon::now(PresenceRecorder::TIMEZONE)->toDateString(),
            'period' => Indonesian::longDate(Carbon::now(PresenceRecorder::TIMEZONE)),
            'groups' => $selected->map(fn (Unit $unit): array => ['name' => $unit->name, 'employees' => $this->workforce->employees($unit)])->all(),
            ...JadwalPdf::logos(),
        ], $this->filename('Rincian Tenaga Kerja', $units, $selected), 'landscape');
    }

    /**
     * @return array<string, mixed>
     */
    private function employee(Employee $employee, string $today): array
    {
        return [
            ...$employee->only([
                'id', 'name', 'nip', 'position', 'address', 'id_card_number', 'npwp', 'personal_email', 'phone', 'notes',
                'bpjs_kpj', 'bpjs_member_code', 'bpjs_health_number', 'dplk_account_number',
            ]),
            'contract_status' => $employee->contract_status?->label(),
            'education_level' => $employee->education_level === EducationLevel::Sma ? 'SMA/SMK' : $employee->education_level?->label(),
            'certificates' => $employee->certificates->map(fn (EmployeeCertificate $certificate): array => [
                'name' => $certificate->name,
                'valid_until' => $certificate->valid_until?->toDateString(),
                'expired' => $certificate->valid_until !== null && $certificate->valid_until->toDateString() < $today,
            ])->all(),
        ];
    }

    /**
     * Every unit of the menu, and those asked for: one, or all of them.
     *
     * @return array{0: Collection<int, Unit>, 1: Collection<int, Unit>}
     */
    private function target(Request $request): array
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::UpKendariKoordinatorView), 403);

        $units = $this->workforce->units();
        $unitId = $request->input('unit_id', 'all');
        if ($unitId === 'all') {
            return [$units, $units];
        }

        $selected = $units->where('id', (int) $unitId)->values();
        abort_if($selected->isEmpty(), 403);

        return [$units, $selected];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function period(Request $request): array
    {
        $now = Carbon::now(PresenceRecorder::TIMEZONE);
        $month = $request->integer('month');
        $year = $request->integer('year');

        return [
            $month >= 1 && $month <= 12 ? $month : $now->month,
            $year >= 2000 && $year <= 2100 ? $year : $now->year,
        ];
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @param  Collection<int, Unit>  $selected
     */
    private function unitFilter(Collection $units, Collection $selected): int|string
    {
        return $selected === $units ? 'all' : $selected->first()->id;
    }

    /**
     * What the kop and the file call the units.
     *
     * @param  Collection<int, Unit>  $units
     * @param  Collection<int, Unit>  $selected
     */
    private function paperUnit(Collection $units, Collection $selected): Unit
    {
        return $selected === $units ? new Unit(['name' => 'Semua Unit']) : $selected->first();
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @return list<array{id: int, name: string}>
     */
    private function unitOptions(Collection $units): array
    {
        return $units->map(fn (Unit $unit): array => ['id' => $unit->id, 'name' => $unit->name])->all();
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @param  Collection<int, Unit>  $selected
     */
    private function filename(string $title, Collection $units, Collection $selected, string $suffix = ''): string
    {
        return Str::slug("{$title} {$this->paperUnit($units, $selected)->name} {$suffix}").'.pdf';
    }
}
