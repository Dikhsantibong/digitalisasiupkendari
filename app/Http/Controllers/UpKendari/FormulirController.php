<?php

namespace App\Http\Controllers\UpKendari;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicMediaController;
use App\Http\Requests\UpKendari\FormulirRequest;
use App\Models\Machine;
use App\Models\Unit;
use App\Models\UpKendariFormulirRecord;
use App\Services\ActivityLogger;
use App\Services\Operator\PresenceRecorder;
use App\Services\UpKendari\JadwalSheet;
use App\Support\Indonesian;
use App\Support\PdfPhoto;
use App\Support\PrintLogo;
use App\Support\UpKendariFormulir;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu Formulir of UP Kendari (user, 2026-12-24): the hub and, per formulir
 * ({@see UpKendariFormulir}), the list of a year and the sheet itself. One page
 * component per formulir shows the list, or the sheet when `record` is given.
 */
class FormulirController extends Controller
{
    private const PHOTO_DIR = 'up-kendari/formulir';

    public function __construct(
        private readonly JadwalSheet $sheet,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeView($request);

        return Inertia::render('up-kendari/formulir/index');
    }

    public function list(Request $request, string $formulir): Response
    {
        $this->authorizeView($request);

        $currentYear = Carbon::now(PresenceRecorder::TIMEZONE)->year;
        $year = $request->integer('year');
        $year = $year >= 2000 && $year <= 2100 ? $year : $currentYear;
        $siteId = $request->integer('unit_id') ?: null;

        $years = UpKendariFormulirRecord::query()->where('formulir', $formulir)->pluck('measured_at')
            ->map(fn (CarbonInterface $date): int => $date->year)
            ->merge([$currentYear, $year])->unique()->sortDesc()->values()->all();

        $records = UpKendariFormulirRecord::query()
            ->ofOpenSites()
            ->where('formulir', $formulir)
            ->whereYear('measured_at', $year)
            ->when($siteId, fn ($query) => $query->where('site_unit_id', $siteId))
            ->with(['site:id,name', 'inputBy:id,name'])
            ->orderByDesc('measured_at')->orderByDesc('id')
            ->get();

        return $this->page($request, $formulir, [
            'records' => $records->map(fn (UpKendariFormulirRecord $record): array => [
                'id' => $record->id,
                'site' => $record->site->name,
                'measured_at' => $record->measured_at->format('Y-m-d'),
                'date_label' => Indonesian::longDate(Carbon::instance($record->measured_at)),
                'engine' => $record->engine ?? '',
                'titik_ambil_data' => $record->titik_ambil_data ?? '',
                'keterangan' => $record->keterangan ?? '',
                'photos_count' => count($record->photos ?? []),
                'input_by' => $record->inputBy->name ?? '',
            ])->all(),
            'record' => null,
            'filters' => ['year' => $year, 'unit_id' => $siteId],
            'options' => ['years' => $years, 'sites' => $this->sites()],
        ]);
    }

    public function create(Request $request, string $formulir): Response
    {
        $this->authorizeWrite($request);

        return $this->page($request, $formulir, [
            'record' => $this->payload(new UpKendariFormulirRecord([
                'formulir' => $formulir,
                'measured_at' => Carbon::now(PresenceRecorder::TIMEZONE)->toDateString(),
                'values' => UpKendariFormulir::values($formulir),
            ])),
            'options' => ['sites' => $this->sites(), 'machines' => $this->machines()],
        ]);
    }

    public function edit(Request $request, string $formulir, UpKendariFormulirRecord $record): Response
    {
        $this->authorizeView($request);
        $this->ensureBelongs($record, $formulir);

        return $this->page($request, $formulir, [
            'record' => $this->payload($record),
            'options' => ['sites' => $this->sites($record->site_unit_id), 'machines' => $this->machines()],
        ]);
    }

    public function store(FormulirRequest $request, string $formulir): RedirectResponse
    {
        $record = new UpKendariFormulirRecord([
            'formulir' => $formulir,
            'unit_id' => Unit::query()->where('code', 'UP-KENDARI')->firstOrFail()->id,
        ]);

        return $this->save($request, $record, ActivityEvent::Created);
    }

    public function update(FormulirRequest $request, string $formulir, UpKendariFormulirRecord $record): RedirectResponse
    {
        $this->ensureBelongs($record, $formulir);

        return $this->save($request, $record, ActivityEvent::Updated);
    }

    public function destroy(Request $request, string $formulir, UpKendariFormulirRecord $record): RedirectResponse
    {
        $this->authorizeWrite($request);
        $this->ensureBelongs($record, $formulir);

        $record->load('site:id,name');
        $label = $this->label($record);
        $record->delete();
        Storage::disk('public')->delete($record->photos ?? []);
        $this->activityLogger->log(ActivityEvent::Deleted, "Menghapus {$label}", unit: $record->unit_id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Formulir berhasil dihapus.']);

        return to_route('up-kendari.formulir.sheet.index', ['formulir' => $formulir, 'year' => $record->measured_at->year]);
    }

    public function pdf(Request $request, string $formulir, UpKendariFormulirRecord $record): HttpResponse
    {
        $this->authorizeView($request);
        $this->ensureBelongs($record, $formulir);

        [$view, $data] = $this->pdfView($record);
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', 'landscape');
        $name = preg_replace('/[^A-Za-z0-9-]+/', '_', UpKendariFormulir::FORMS[$formulir]['title'].' '.$record->site->name);
        $filename = "{$name}_{$record->measured_at->format('Y-m-d')}.pdf";

        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }

    /**
     * @param  bool  $embedPhotos  false = the caller fills in the photos itself (the semester report)
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(UpKendariFormulirRecord $record, bool $embedPhotos = true): array
    {
        return ['up-kendari.formulir.sheet-pdf', [
            'definition' => UpKendariFormulir::FORMS[$record->formulir],
            'record' => $record,
            'values' => UpKendariFormulir::values($record->formulir, $record->values),
            'dateLabel' => Indonesian::dayName(Carbon::instance($record->measured_at)).', '.Indonesian::longDate(Carbon::instance($record->measured_at)),
            'photos' => $embedPhotos ? array_values(array_filter(array_map(fn (string $path): ?string => PdfPhoto::dataUri($path), $record->photos ?? []))) : [],
            'logoLeft' => 'data:image/png;base64,'.base64_encode(PrintLogo::png(public_path('logo/sidebar-logo.png'))),
            'logoRight' => 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents(public_path('logo/mkp.jpg'))),
        ]];
    }

    private function save(FormulirRequest $request, UpKendariFormulirRecord $record, ActivityEvent $event): RedirectResponse
    {
        $before = $record->photos ?? [];
        $kept = $request->keptPhotos();
        $added = [];

        try {
            foreach ($request->file('new_photos') ?? [] as $file) {
                $added[] = $file->store(self::PHOTO_DIR, 'public');
            }

            $record->fill([...$request->record(), 'photos' => [...$kept, ...$added], 'input_by' => $request->user()->id])->save();
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($added);

            throw $e;
        }

        Storage::disk('public')->delete(array_values(array_diff($before, $kept)));
        $record->load('site:id,name');
        $this->activityLogger->log($event, "Menyimpan {$this->label($record)}", $record, unit: $record->unit_id);

        Inertia::flash('toast', ['type' => 'success', 'message' => UpKendariFormulir::FORMS[$record->formulir]['title'].' berhasil disimpan.']);

        return to_route('up-kendari.formulir.sheet.edit', ['formulir' => $record->formulir, 'record' => $record->id]);
    }

    private function label(UpKendariFormulirRecord $record): string
    {
        return UpKendariFormulir::FORMS[$record->formulir]['title']." {$record->site->name} tanggal {$record->measured_at->format('d/m/Y')}";
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function page(Request $request, string $formulir, array $props): Response
    {
        $definition = UpKendariFormulir::FORMS[$formulir];

        return Inertia::render("up-kendari/formulir/{$formulir}/index", [
            'formulir' => [
                'key' => $formulir,
                'heading' => UpKendariFormulir::HEADING,
                ...$definition,
                'identity' => array_map(fn (string $field): array => ['key' => $field, 'label' => UpKendariFormulir::IDENTITY_LABELS[$field]], $definition['identity']),
            ],
            'can_write' => $request->user()->hasPermissionTo(PermissionName::UpKendariFormulirWrite),
            ...$props,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(UpKendariFormulirRecord $record): array
    {
        return [
            'id' => $record->id,
            'site_unit_id' => $record->site_unit_id,
            'measured_at' => $record->measured_at->format('Y-m-d'),
            'engine' => $record->engine ?? '',
            'nomor_seri' => $record->nomor_seri ?? '',
            'titik_ambil_data' => $record->titik_ambil_data ?? '',
            'merk_tipe_oli' => $record->merk_tipe_oli ?? '',
            'values' => UpKendariFormulir::values($record->formulir, $record->values),
            'analisa' => $record->analisa ?? '',
            'rekomendasi' => $record->rekomendasi ?? '',
            'keterangan' => $record->keterangan ?? '',
            'photos' => array_map(fn (string $path): array => ['path' => $path, 'url' => PublicMediaController::url($path)], $record->photos ?? []),
        ];
    }

    /**
     * The pembangkit of the Master Unit, in the order of the jadwal.
     *
     * @return list<array{id: int, name: string}>
     */
    private function sites(?int $savedId = null): array
    {
        return $this->sheet->sites($savedId === null ? [] : [$savedId])
            ->map(fn (Unit $unit): array => ['id' => $unit->id, 'name' => $unit->name])
            ->all();
    }

    /**
     * Master Mesin to pick the engine from; the name and serial number stay free text.
     *
     * @return array<int, list<array{name: string, serial_number: string}>>
     */
    private function machines(): array
    {
        return Machine::query()->where('is_active', true)->orderBy('name')
            ->get(['unit_id', 'name', 'serial_number'])
            ->groupBy('unit_id')
            ->map(fn ($machines): array => $machines->map(fn (Machine $machine): array => [
                'name' => $machine->name,
                'serial_number' => (string) $machine->serial_number,
            ])->values()->all())
            ->all();
    }

    private function ensureBelongs(UpKendariFormulirRecord $record, string $formulir): void
    {
        abort_unless($record->formulir === $formulir, 404);
    }

    private function authorizeView(Request $request): void
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::UpKendariFormulirView), 403);
    }

    private function authorizeWrite(Request $request): void
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::UpKendariFormulirWrite), 403);
    }
}
