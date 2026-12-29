<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Enums\TugJenis;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\OperasiTug;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operasi\TugDocument;
use App\Services\Reports\SignatureQrService;
use App\Services\Reports\UlReportScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Operasi — TUG 9 (Rekap Bon Pemakaian Energi Primer) per mesin,
 * shared by TUG Pelumas and TUG BBM. The amounts come from the month's sheet
 * (see {@see TugDocument}); the page edits each machine's TUG header and
 * prints it (one machine, or every machine of the unit at once).
 */
abstract class TugController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(protected readonly ActivityLogger $activityLogger) {}

    abstract protected function document(): TugDocument;

    /** The Inertia page, e.g. pengusahaan/operasi/tug-pelumas/index. */
    abstract protected function page(): string;

    /** The title used in file names and the activity log, e.g. "TUG 9 Pelumas". */
    abstract protected function title(): string;

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);

        ['machines' => $machines, 'machine' => $machine, 'documents' => $documents] = UlReportScope::run(
            $induk,
            function () use ($induk, $request, $month, $year): array {
                $machines = $this->machines($induk);
                $machine = $machines->firstWhere('id', (int) $request->integer('machine_id')) ?? $machines->first();
                $documents = $machines->mapWithKeys(fn (Machine $m): array => [$m->id => $this->document()->build($induk, $m, $month, $year)]);

                return ['machines' => $machines, 'machine' => $machine, 'documents' => $documents];
            },
        );

        return Inertia::render($this->page(), [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year, 'machine_id' => $machine?->id],
            'machines' => $machines->map(fn (Machine $m): array => [
                'id' => $m->id,
                'name' => $m->name,
                'serial_number' => $m->serial_number,
                'total' => $documents[$m->id]['grand_total'],
                'has_tug' => $documents[$m->id]['header_saved'],
            ])->values(),
            'tug' => $machine ? $documents[$machine->id] : null,
            'can_write' => $this->canWrite($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        [$induk, , $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user, requireParam: true);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'machine_id' => ['required', 'integer', Rule::exists('machines', 'id')->whereIn('unit_id', $ulUnitIds)],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'nomor' => ['nullable', 'string', 'max:100'],
            'pekerjaan' => ['required', 'string', 'max:100'],
            'no_spk' => ['nullable', 'string', 'max:100'],
            'cost_center' => ['nullable', 'string', 'max:50'],
            'kode_perkiraan' => ['nullable', 'string', 'max:50'],
            'tanggal_dokumen' => ['nullable', 'date'],
        ]);

        $machine = Machine::query()->whereIn('unit_id', $ulUnitIds)->findOrFail((int) $validated['machine_id']);

        $tug = OperasiTug::query()->updateOrCreate(
            [
                'unit_id' => $machine->unit_id,
                'machine_id' => $machine->id,
                'jenis' => $this->document()->jenis(),
                'month' => (int) $validated['month'],
                'year' => (int) $validated['year'],
            ],
            [
                'nomor' => $validated['nomor'] ?? null,
                'pekerjaan' => $validated['pekerjaan'],
                'no_spk' => $validated['no_spk'] ?? null,
                'cost_center' => $validated['cost_center'] ?? null,
                'kode_perkiraan' => $validated['kode_perkiraan'] ?? null,
                'tanggal_dokumen' => $validated['tanggal_dokumen'] ?? null,
                'input_by' => $user->id,
            ],
        );

        $this->activityLogger->log(
            $tug->wasRecentlyCreated ? ActivityEvent::Created : ActivityEvent::Updated,
            "{$this->title()} {$tug->machine->name} {$tug->month}/{$tug->year} disimpan untuk {$ulLabel}",
            $tug,
            unit: $machine->unit_id,
        );

        return back()->with('success', "Kepala {$this->title()} berhasil disimpan.");
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);

        ['machines' => $machines, 'documents' => $documents] = UlReportScope::run(
            $induk,
            function () use ($induk, $request, $month, $year): array {
                $machines = $this->machines($induk);
                if (! $request->boolean('all')) {
                    $machines = $machines->where('id', (int) $request->integer('machine_id'))->values();
                    abort_if($machines->isEmpty(), 404);
                }

                return [
                    'machines' => $machines,
                    'documents' => $machines->map(fn (Machine $machine): array => $this->document()->build($induk, $machine, $month, $year))->all(),
                ];
            },
        );

        $pdfUnit = $this->displayUnitForPdf($induk, $ulLabel);
        if ($request->attributes->getBoolean('embedded_in_report')) {
            $machineList = $machines->values();
            $documents = $machineList->map(fn (Machine $machine, int $index): array => $this->document()->forReport($documents[$index], $machine))->all();
            if ($request->boolean('all')) {
                $shared = UlReportScope::run($induk, fn (): array => $this->document()->sharedDocuments($induk, $month, $year));
                if ($shared !== []) {
                    $coveredUnits = array_unique(array_map(fn (array $doc): int => (int) ($doc['machine']['unit_id'] ?? 0), $shared));
                    $kept = [];
                    foreach ($documents as $index => $doc) {
                        if ($doc['grand_total'] > 0 || ! in_array((int) $machineList[$index]->unit_id, $coveredUnits, true)) {
                            $kept[] = $doc;
                        }
                    }
                    $documents = [...$shared, ...$kept];
                }
            }
        } else {
            $qr = app(SignatureQrService::class);
            $docKey = $this->document()->jenis() === TugJenis::Bbm ? 'tugbbm' : 'tugpelumas';
            $documents = array_map(function (array $doc) use ($qr, $docKey, $induk, $pdfUnit, $year, $month): array {
                $signatories = $doc['signatories'] ?? [];
                $managerPos = 'Manager '.$pdfUnit->name;
                $tlPos = (string) ($signatories['tl_operasi_jabatan'] ?? 'Team Leader Operasi');

                $doc['signature_marks'] = [
                    'manager' => $qr->beritaAcaraMark('manager', $docKey, $induk->id, $year, $month, $managerPos, $signatories['manager'] ?? null),
                    'tl' => $qr->beritaAcaraMark('tl', $docKey, $induk->id, $year, $month, $tlPos, $signatories['tl_operasi'] ?? null),
                ];

                return $doc;
            }, $documents);
        }

        $pdf = Pdf::loadView('operasi.tug.pdf', [
            'unit' => $pdfUnit,
            'jenis' => $this->document()->jenis(),
            'documents' => $documents,
        ])->setPaper('a4', 'portrait');

        $name = $request->boolean('all') ? 'Semua_Mesin' : str_replace(['#', ' '], ['', '_'], $machines->first()->name);
        $file = str_replace(' ', '_', $this->title());
        $disposition = $request->boolean('download') ? 'download' : 'stream';

        return $pdf->{$disposition}("{$file}_{$pdfUnit->name}_{$name}_{$month}_{$year}.pdf");
    }

    protected function canView(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanView)
            || $user->hasPermissionTo(PermissionName::OperasiLaporanView);
    }

    protected function canWrite(User $user): bool
    {
        // A Berita Acara: not part of the koordinator's inputs (operasi.pengusahaan.input_all).
        return $user->hasPermissionTo(PermissionName::OperasiPengusahaanWrite)
            || $user->hasPermissionTo(PermissionName::OperasiPengusahaanInput);
    }

    /**
     * @return Collection<int, Machine>
     */
    private function machines(Unit $unit): Collection
    {
        return Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->get(['id', 'unit_id', 'name', 'serial_number']);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function period(Request $request): array
    {
        $now = Carbon::now();

        return [
            max(1, min(12, (int) ($request->integer('month') ?: $now->month))),
            max(2020, min(2100, (int) ($request->integer('year') ?: $now->year))),
        ];
    }
}
