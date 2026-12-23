<?php

namespace App\Services\ProjectLeader;

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Enums\ScheduleGroupType;
use App\Enums\UnitContract;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\ReportWorkflow;
use App\Models\Unit;
use App\Services\Operator\AbsensiDocumentBuilder;
use App\Services\Operator\PresenceRecorder;
use App\Services\Reports\ReportWorkflowService;
use App\Services\Reports\ScopedHtmlFragment;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use App\Support\ProjectLeaderSheets;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * The two reports of the Project Leader (user, 2026-12-24): the Laporan
 * Koordinator Project and the Laporan Integritas Layanan Publik. Sampul, Lembar
 * Pengesahan, Daftar Isi, then one section per lembar; each lembar is the PDF
 * view of its own page, embedded as a scoped fragment like in the Laporan PdM.
 * Tenaga kerja, formasi, BPJS and DPLK come from Master Pegawai, the absensi
 * from Jadwal Shift, the penyampaian from the pengajuan of the report itself.
 *
 * @phpstan-type Part array{key: string, title: string, toc: string, orientation: string, saved: bool, view: \Closure(): array{0: string, 1: array<string, mixed>}}
 */
class ProjectLeaderDocumentBuilder
{
    public const TENAGA_KERJA = 'tenaga-kerja';

    public function __construct(
        private readonly WorkforceRoster $roster,
        private readonly SheetStore $sheets,
        private readonly AbsensiDocumentBuilder $absensi,
        private readonly ScopedHtmlFragment $fragments,
        private readonly ReportWorkflowService $workflows,
    ) {}

    public static function title(ReportModule $module): string
    {
        return $module === ReportModule::Integritas ? 'LAPORAN INTEGRITAS LAYANAN PUBLIK' : 'LAPORAN KOORDINATOR PROJECT';
    }

    /** "11 SITE" or "6 SITE", from the kontrak of the unit in Master Unit. */
    public static function site(Unit $unit): string
    {
        return ($unit->contract === UnitContract::Kit6 ? '6' : '11').' SITE';
    }

    /**
     * @return array<string, mixed>
     */
    public function build(ReportModule $module, Unit $unit, int $month, int $year): array
    {
        $parts = [];
        $styles = [];

        foreach ($this->parts($module, $unit, $month, $year) as $part) {
            [$view, $data] = ($part['view'])();
            $scope = 'pl-v-'.Str::slug(str_replace('.', '-', $view));
            $fragment = $this->fragments->extract(View::make($view, $data)->render(), $scope);
            $styles[$scope] = $fragment['css'];
            $parts[] = [...collect($part)->except('view')->all(), 'scope' => $scope, 'body' => $fragment['body']];
        }

        return [
            'document' => [
                'number' => sprintf('LAP-%s/%s/%02d/%d', $module === ReportModule::Integritas ? 'INTEGRITAS' : 'PROJECT', $unit->code, $month, $year),
                'title' => self::title($module),
                'grid_name' => $module->label(),
            ],
            'report' => [
                'module' => $module->value,
                'site' => self::site($unit),
                'unit' => ['name' => $unit->name],
                'period' => ['month' => $month, 'year' => $year, 'label' => $this->period($month, $year)],
                'pengesahan' => [
                    'tempat_tanggal' => $this->placeAndDate($unit, $month, $year),
                    'blocks' => $this->workflows->signatureBlocks($module, $unit, $month, $year),
                ],
            ],
            'parts' => $parts,
            'styles' => implode("\n", $styles),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function bodyHtml(array $data): string
    {
        return View::make('project-leader.laporan.document-body', ['data' => $data])->render();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function letterhead(array $data): string
    {
        return View::make('project-leader.laporan.letterhead', ['data' => $data])->render();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function contentStyles(array $data): string
    {
        return View::make('pdm.laporan.styles')->render()."\n".$data['styles'];
    }

    /**
     * The PDF view of one lembar, as its own page prints it.
     *
     * @return array{0: string, 1: array<string, mixed>, 2: string}
     */
    public function lembar(string $key, Unit $unit, int $month, int $year): array
    {
        $module = in_array($key, [ProjectLeaderSheets::GRATIFIKASI, ProjectLeaderSheets::RESPON_LAYANAN], true)
            ? ReportModule::Integritas
            : ReportModule::KoordinatorProject;
        $part = collect($this->parts($module, $unit, $month, $year))->firstOrFail('key', $key);

        return [...($part['view'])(), $part['orientation']];
    }

    /**
     * @return list<Part>
     */
    private function parts(ReportModule $module, Unit $unit, int $month, int $year): array
    {
        $common = [
            'unit' => $unit,
            'site' => self::site($unit),
            'month' => $month,
            'year' => $year,
            'period' => $this->period($month, $year),
            'placeAndDate' => $this->placeAndDate($unit, $month, $year),
            'signature' => $this->workflows->signatureBlocks($module, $unit, $month, $year)['laporan'],
            ...JadwalPdf::logos(),
        ];
        $saved = $this->sheets->saved($unit, $month, $year);
        $sheet = fn (string $key): array => ['heading' => ProjectLeaderSheets::SHEETS[$key]['heading'], 'rows' => $this->sheets->read($unit, $key, $month, $year)['rows']];
        $part = fn (string $key, string $title, string $toc, string $orientation, bool $isSaved, \Closure $data, ?string $view = null): array => [
            'key' => $key, 'title' => $title, 'toc' => $toc, 'orientation' => $orientation, 'saved' => $isSaved,
            'view' => fn (): array => [$view ?? "project-leader.laporan.{$key}", [...$common, ...$data()]],
        ];

        if ($module === ReportModule::Integritas) {
            return array_map(
                fn (string $key): array => $part($key, ProjectLeaderSheets::SHEETS[$key]['title'], ProjectLeaderSheets::SHEETS[$key]['title'], 'landscape', $saved[$key], fn (): array => $sheet($key)),
                [ProjectLeaderSheets::GRATIFIKASI, ProjectLeaderSheets::RESPON_LAYANAN],
            );
        }

        $formasi = $this->roster->formasi($unit);
        $employees = collect($formasi)->flatMap(fn (array $fungsi): array => $fungsi['employees'])->values();
        $filled = fn (string $column): bool => $employees->contains(fn (Employee $e): bool => filled($e->{$column}));

        return [
            $part(self::TENAGA_KERJA, 'Data Tenaga Kerja', 'Daftar Rincian Tenaga Kerja', 'landscape', $employees->isNotEmpty(), fn (): array => ['employees' => $employees, 'today' => Carbon::now(PresenceRecorder::TIMEZONE)->toDateString()]),
            $part('formasi', 'Formasi Tenaga Kerja', 'Daftar Formasi Tenaga Kerja (FTK)', 'portrait', $formasi !== [], fn (): array => ['formasi' => $formasi, 'total' => $employees->count()]),
            $part('absensi', 'Realisasi Absensi', 'Daftar Realisasi Absensi', 'landscape', true, fn (): array => [
                'periodLabel' => $this->period($month, $year),
                'sections' => [
                    $this->absensi->build($unit, $month, $year, ScheduleGroupType::Shift),
                    $this->absensi->build($unit, $month, $year, ScheduleGroupType::NonShift),
                ],
            ], 'operator.absensi-pdf'),
            $part(ProjectLeaderSheets::MEETING, 'Jadwal Meeting Konsolidasi Program & Laporan JPT Pembangkit', 'Jadwal Meeting JPT KIT', 'landscape', $saved[ProjectLeaderSheets::MEETING], fn (): array => [...$sheet(ProjectLeaderSheets::MEETING), 'days' => self::days($month, $year)]),
            $part(ProjectLeaderSheets::ADMINISTRASI, 'Jadwal Perencanaan Administrasi Program / Kegiatan KIT', 'Jadwal Perencanaan Administrasi Program', 'portrait', $saved[ProjectLeaderSheets::ADMINISTRASI], fn (): array => $sheet(ProjectLeaderSheets::ADMINISTRASI)),
            $part('penyampaian', 'Jadwal Penyampaian Laporan Project', 'Jadwal Penyampaian Laporan Project', 'landscape', true, fn (): array => ['penyampaian' => $this->penyampaian($unit, $month, $year)]),
            $part(ProjectLeaderSheets::HAK_NORMATIF, 'Pemenuhan Hak Normatif', 'Pemenuhan Hak Normatif', 'portrait', $saved[ProjectLeaderSheets::HAK_NORMATIF], fn (): array => $sheet(ProjectLeaderSheets::HAK_NORMATIF)),
            $part('bpjs', 'BPJS Karyawan', 'Daftar Kepesertaan BPJS Ketenagakerjaan & BPJS Kesehatan', 'portrait', $filled('bpjs_kpj') || $filled('bpjs_health_number'), fn (): array => ['employees' => $employees, 'withHealth' => $filled('bpjs_health_number')]),
            $part('dplk', 'DPLK Karyawan', 'Daftar Kepesertaan DPLK', 'portrait', $filled('dplk_account_number'), fn (): array => ['employees' => $employees]),
            $part('struktur', 'Struktur Organisasi', 'Struktur Organisasi', 'landscape', $formasi !== [], fn (): array => ['chart' => $this->chart($employees)]),
        ];
    }

    /**
     * The days of a month with the letters of the Jadwal Meeting sheets.
     *
     * @return list<array{day: int, dow: string, is_red: bool}>
     */
    public static function days(int $month, int $year): array
    {
        $holidays = Holiday::query()->whereYear('date', $year)->whereMonth('date', $month)->pluck('date')->map(fn ($date): int => $date->day)->all();

        return array_map(function (int $day) use ($holidays, $month, $year): array {
            $date = Carbon::create($year, $month, $day);

            return [
                'day' => $day,
                'dow' => ['MG', 'SN', 'SL', 'RB', 'KM', 'JM', 'SB'][$date->dayOfWeek],
                'is_red' => $date->isWeekend() || in_array($day, $holidays, true),
            ];
        }, range(1, Carbon::create($year, $month, 1)->daysInMonth));
    }

    /**
     * Rencana = the 1st of the month after the period; realisasi = the day the
     * Laporan Koordinator Project of a period was diajukan. Both by month.
     *
     * @return array{rencana: array<int, string>, realisasi: array<int, string>}
     */
    private function penyampaian(Unit $unit, int $month, int $year): array
    {
        $rencana = Carbon::create($year, $month, 1)->addMonth();
        $submitted = ReportWorkflow::query()
            ->where('module', ReportModule::KoordinatorProject)->where('unit_id', $unit->id)
            ->where('month', $month)->where('year', $year)
            ->value('submitted_at');

        $cell = fn (Carbon $date): array => $date->year === $year
            ? [$date->month => (string) $date->day]
            // A report of December is handed in the next year: shown with its full date.
            : [12 => $date->day.' '.Str::substr(Indonesian::monthName($date->month), 0, 3).' '.$date->year];

        return [
            'rencana' => $cell($rencana),
            'realisasi' => $submitted === null ? [] : $cell(Carbon::parse($submitted)->setTimezone(PresenceRecorder::TIMEZONE)),
        ];
    }

    /**
     * Struktur Organisasi: the Project Leader over the bagian, each with its
     * head and its people.
     *
     * @param  Collection<int, Employee>  $employees
     * @return array{leader: Employee|null, columns: list<array{title: string, head: Employee|null, members: list<array{name: string, note: string}>, regu: array<string, list<string>>}>}
     */
    private function chart(Collection $employees): array
    {
        $bagian = [
            'operasi' => 'Operasi', 'pemeliharaan' => 'Pemeliharaan', 'k3' => 'K3L', 'logistik' => 'Logistik & Gudang', 'pdm' => 'CBM, PdM & Matlev', 'fuel_facility' => 'Fuel Facility', 'lainnya' => 'Lainnya',
        ];
        $leader = $employees->first(fn (Employee $e): bool => $e->position === EmployeePosition::ProjectLeader->value);

        $divisionOf = function (Employee $employee): string {
            $position = mb_strtolower((string) $employee->position);

            return match (true) {
                $employee->regu !== null => 'operasi',
                $employee->canonicalPosition()?->division() !== null => $employee->canonicalPosition()->division(),
                str_contains($position, 'cbm') => 'pdm',
                str_contains($position, 'fuel') => 'fuel_facility',
                Employee::isHarFieldPosition($employee->position), str_contains($position, 'har') => 'pemeliharaan',
                default => 'lainnya',
            };
        };
        $groups = $employees->reject(fn (Employee $e): bool => $leader !== null && $e->is($leader))->groupBy($divisionOf);

        $columns = [];
        foreach ($bagian as $key => $title) {
            $people = $groups->get($key);
            if ($people === null) {
                continue;
            }
            $head = $people->first(fn (Employee $e): bool => str_starts_with((string) $e->position, 'Koordinator'))
                ?? $people->first(fn (Employee $e): bool => str_starts_with((string) $e->position, 'Office ') || $e->position === EmployeePosition::PicPdm->value);

            $columns[] = [
                'title' => $title,
                'head' => $head,
                'members' => $people->reject(fn (Employee $e): bool => $e->regu !== null || ($head !== null && $e->is($head)))
                    ->map(fn (Employee $e): array => ['name' => $e->name, 'note' => (string) $e->position])->values()->all(),
                'regu' => $people->whereNotNull('regu')->groupBy('regu')
                    ->map(fn (Collection $regu): array => $regu->map(fn (Employee $e): string => $e->name.($e->is_shift_leader ? ' (Leader Shift)' : ''))->all())->all(),
            ];
        }

        return ['leader' => $leader, 'columns' => $columns];
    }

    private function period(int $month, int $year): string
    {
        return Indonesian::monthName($month).' '.$year;
    }

    /** "Kendari, 30 November 2026": the last day of the period, as in the user's format. */
    private function placeAndDate(Unit $unit, int $month, int $year): string
    {
        return (trim((string) $unit->location) ?: 'Kendari').', '.Indonesian::longDate(Carbon::create($year, $month, 1)->endOfMonth());
    }
}
