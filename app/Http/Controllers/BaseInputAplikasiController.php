<?php

namespace App\Http\Controllers;

use App\Casts\DayList;
use App\Enums\ActivityEvent;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Models\InputAplikasi;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use App\Support\LogistikJadwal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Laporan Input Data Aplikasi" of a module (Operasi, Pemeliharaan, PdM; user,
 * 2027-01-02): per aplikasi the days its data was input, the target and the
 * kinerja. The page is the grid of the same sheet of Logistik & Gudang
 * (resources/js/components/logistik/jadwal-sheet-page.tsx, layout `aplikasi`);
 * the PDF view also prints inside the module's Laporan Project.
 */
abstract class BaseInputAplikasiController extends Controller
{
    use RendersReportPdf;

    /** The aplikasi of the sheet before the first save, then empty lines up to ROWS. */
    private const DEFAULT_APLIKASI = ['NAVITAS', 'MAXIMO', 'OMAMO', 'DATA KOMPAK'];

    private const ROWS = 6;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /** The `module` of the rows: operasi | har | pdm. */
    abstract protected function module(): string;

    abstract protected function title(): string;

    abstract protected function page(): string;

    abstract protected function canView(User $user): bool;

    abstract protected function canWrite(User $user): bool;

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', $request->integer('unit_id')) ?? $units->first();
        [$month, $year] = $this->period($request);
        $now = Carbon::now();
        $columns = LogistikJadwal::columns('input-aplikasi', $month, $year);

        return Inertia::render($this->page(), [
            'sheet' => [
                'key' => $this->module().'-input-aplikasi',
                'title' => $this->title(),
                'kop' => strtoupper($this->title()),
                'layout' => 'aplikasi',
                'row_label' => 'APLIKASI',
                'menu' => 'input',
                'description' => 'Tanggal setiap aplikasi sudah diisi datanya, dibanding target sebulan',
                'yearly' => false,
                'evidence' => 0,
                'default_target' => count($columns),
            ],
            'sections' => [],
            'codes' => ['D' => 'Data diinput'],
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year, 'day' => 1],
            'options' => ['units' => $units->all(), 'years' => range($now->year - 3, $now->year + 1)],
            'columns' => $columns,
            'rows' => array_map(fn (array $row): array => [
                'section' => null,
                'nama' => $row['nama'],
                'pic' => '',
                'days' => (object) array_fill_keys($row['days'], 'D'),
                'target' => $row['target'],
                'keterangan' => '',
                'evidence' => [],
                'evidence_urls' => [],
            ], $this->rows($unit, $month, $year)),
            'has_saved' => $this->hasSaved($unit, $month, $year),
            'can_write' => $this->canWrite($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['present', 'array', 'max:50'],
            'rows.*.nama' => ['nullable', 'string', 'max:255'],
            'rows.*.days' => ['nullable', 'array'],
            'rows.*.target' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $unit = Unit::query()->findOrFail($validated['unit_id']);
        abort_unless($user->canAccessUnit($unit), 403);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        $rows = [];
        foreach ($validated['rows'] as $index => $row) {
            $nama = trim((string) ($row['nama'] ?? ''));
            $days = array_values(array_filter(
                DayList::normalize(array_filter((array) ($row['days'] ?? []))),
                fn (int $day): bool => $day <= $daysInMonth,
            ));

            if ($nama === '' && $days !== []) {
                throw ValidationException::withMessages(["rows.{$index}.nama" => 'Isi nama aplikasi pada baris '.($index + 1).' yang sudah ditandai.']);
            }
            if ($nama !== '') {
                $rows[] = ['nama' => $nama, 'days' => $days, 'target' => $row['target'] ?? null];
            }
        }

        DB::transaction(function () use ($rows, $unit, $month, $year, $user): void {
            InputAplikasi::period($this->module(), $unit->id, $year, $month)->delete();
            foreach ($rows as $order => $row) {
                InputAplikasi::query()->create([
                    ...$row,
                    'unit_id' => $unit->id,
                    'module' => $this->module(),
                    'year' => $year,
                    'month' => $month,
                    'sort_order' => $order,
                    'input_by' => $user->id,
                ]);
            }
        });

        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan {$this->title()} {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$this->title()} berhasil disimpan."]);

        return back();
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        [$month, $year] = $this->period($request);
        [$view, $data] = $this->pdfView($unit, $month, $year);
        $filename = sprintf('%s_%s_%02d_%d.pdf', str_replace(' ', '_', $this->title()), str_replace(' ', '_', $unit->name), $month, $year);

        return $this->streamReportPdf($request, $view, $data, $filename, 'landscape');
    }

    /**
     * The PDF view and its data, also printed by the module's Laporan Project.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(Unit $unit, int $month, int $year): array
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        return ['reports.input-aplikasi-pdf', [
            'title' => $this->title(),
            'kop' => strtoupper($this->title()),
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'monthName' => Indonesian::monthName($month),
            'daysInMonth' => $daysInMonth,
            'rows' => array_map(function (array $row) use ($daysInMonth): array {
                $target = $row['target'] ?? $daysInMonth;
                $realisasi = count($row['days']);

                return [
                    ...$row,
                    'target' => $target,
                    'realisasi' => $realisasi,
                    'kinerja' => $target > 0 ? round($realisasi / $target * 100).'%' : '-',
                ];
            }, $this->rows($unit, $month, $year)),
            'has_saved' => $this->hasSaved($unit, $month, $year),
            ...JadwalPdf::logos(),
        ]];
    }

    /**
     * The sheet of a month: the saved aplikasi, or the default ones, with empty
     * lines up to ROWS.
     *
     * @return list<array{nama: string, days: list<int>, target: int|null}>
     */
    private function rows(Unit $unit, int $month, int $year): array
    {
        $rows = InputAplikasi::period($this->module(), $unit->id, $year, $month)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (InputAplikasi $row): array => ['nama' => $row->nama, 'days' => $row->days, 'target' => $row->target])
            ->values()
            ->all();

        $blank = fn (string $nama = ''): array => ['nama' => $nama, 'days' => [], 'target' => null];

        return array_pad($rows !== [] ? $rows : array_map($blank, self::DEFAULT_APLIKASI), self::ROWS, $blank());
    }

    private function hasSaved(Unit $unit, int $month, int $year): bool
    {
        return InputAplikasi::period($this->module(), $unit->id, $year, $month)->exists();
    }

    /**
     * @return array{0: int, 1: int} month & year
     */
    private function period(Request $request): array
    {
        $now = Carbon::now();

        return [
            max(1, min(12, $request->integer('month') ?: $now->month)),
            $request->integer('year') ?: $now->year,
        ];
    }
}
