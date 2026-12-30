<?php

namespace App\Http\Controllers\Pdm;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\HandlesPdmInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicMediaController;
use App\Models\PdmPermitToWork;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use App\Support\PdfPhoto;
use App\Support\RequiredEvidence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Input PdM "Laporan Permit to Work (PTW) Pembangkit": numbered permits per
 * unit & month (uraian, tanggal, status Open/Close, foto eviden) with the
 * Open/Close totals. The page is the one of Permit to Work Operasi and shows at
 * least 30 numbered rows, like the paper form.
 */
class PermitToWorkController extends Controller
{
    use HandlesPdmInput;
    use RendersReportPdf;

    public const MIN_ROWS = 30;

    /** @var array<string, string> */
    private const EVIDEN_MESSAGES = [
        'rows.*.eviden_file.image' => 'Eviden PTW harus berupa foto.',
        'rows.*.eviden_file.max' => 'Ukuran foto eviden PTW paling besar 10 MB.',
    ];

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        [$units, $unit, $month, $year] = $this->pdmReadTarget($request);

        return Inertia::render('pdm/input/permit-to-work/index', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'options' => $this->pdmFilterOptions($units),
            'rows' => $this->rows($unit, $month, $year),
            'can_write' => $request->user()->hasPermissionTo(PermissionName::PdmInputWrite),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$unit, $month, $year] = $this->pdmWriteTarget($request);

        $validated = $request->validate([
            'rows' => ['present', 'array'],
            // The saved permit this row shows; a row without it is new.
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.uraian' => ['nullable', 'string', 'max:255'],
            'rows.*.tanggal' => ['nullable', 'date'],
            'rows.*.status' => ['required', 'string', 'in:open,close'],
            // Keep the saved photo via its path; upload a new one via eviden_file.
            'rows.*.eviden' => ['nullable', 'string', 'max:255'],
            'rows.*.eviden_file' => ['nullable', 'image', 'max:10240'],
        ], self::EVIDEN_MESSAGES);

        $permits = PdmPermitToWork::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month);
        $saved = (clone $permits)->get()->keyBy('id');
        $savedPhotos = $saved->pluck('eviden')->filter()->values()->all();

        // Every PTW needs its foto eviden (user, 2026-12-28).
        $evidence = new RequiredEvidence;
        $entries = [];
        foreach ($validated['rows'] as $index => $row) {
            /** @var PdmPermitToWork|null $old */
            $old = $saved->get((int) ($row['id'] ?? 0));
            $upload = $request->file("rows.{$index}.eviden_file");
            $kept = $this->keptPhoto($row, $old, $savedPhotos);
            $written = trim((string) ($row['uraian'] ?? '')) !== '' || ! empty($row['tanggal']);

            if (! $written && $kept === null && ! $upload instanceof UploadedFile) {
                continue;
            }

            $entries[] = ['row' => $row, 'upload' => $upload, 'kept' => $kept];
            $evidence->photo(
                "rows.{$index}.eviden",
                'PTW no. '.($index + 1),
                $kept !== null || $upload instanceof UploadedFile,
                $old !== null && $old->eviden === null,
            );
        }
        $evidence->validate();

        $photos = DB::transaction(function () use ($permits, $entries, $unit, $month, $year, $request): array {
            $permits->delete();

            $photos = [];
            foreach ($entries as $index => ['row' => $row, 'upload' => $upload, 'kept' => $kept]) {
                $eviden = $upload instanceof UploadedFile ? $upload->store("pdm/permit-to-work/{$unit->id}", 'public') : $kept;
                $photos[] = $eviden;

                PdmPermitToWork::query()->create([
                    'unit_id' => $unit->id,
                    'year' => $year,
                    'month' => $month,
                    'no_urut' => $index + 1,
                    'uraian' => $row['uraian'] ?? null,
                    'tanggal' => $row['tanggal'] ?? null,
                    'status' => $row['status'],
                    'eviden' => $eviden,
                    'input_by' => $request->user()->id,
                ]);
            }

            return $photos;
        });

        // Photos of removed permits and replaced photos.
        Storage::disk('public')->delete(array_values(array_diff($savedPhotos, $photos)));

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Laporan PTW PdM {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Laporan Permit to Work PdM berhasil disimpan.']);

        return back();
    }

    public function pdf(Request $request): HttpResponse
    {
        [, $unit, $month, $year] = $this->pdmReadTarget($request);

        return response($this->renderPdf($unit, $month, $year), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.sprintf('Laporan_PTW_PdM_%s_%02d_%d.pdf', str_replace(' ', '_', $unit->name), $month, $year).'"',
        ]);
    }

    /**
     * The PDF bytes (portrait).
     */
    private function renderPdf(Unit $unit, int $month, int $year): string
    {
        [$view, $data] = $this->pdfView($unit, $month, $year);

        return $this->renderReportPdf($view, $data, 'portrait');
    }

    /**
     * The PDF view and its data — shared by the PDF and the editable Laporan PdM
     * document, which keeps the photos as links (`embedImages: false`) until it is printed.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(Unit $unit, int $month, int $year, bool $embedImages = true): array
    {
        $rows = $this->rows($unit, $month, $year, $embedImages);

        return ['pdm.input.permit-to-work-pdf', [
            'unit' => $unit,
            'periodLabel' => Indonesian::monthName($month).' '.$year,
            'rows' => $rows,
            'totalOpen' => collect($rows)->where('id', '!==', null)->where('status', 'open')->count(),
            'totalClose' => collect($rows)->where('id', '!==', null)->where('status', 'close')->count(),
            'totalEviden' => collect($rows)->whereNotNull('eviden_url')->count(),
            ...JadwalPdf::logos(),
        ]];
    }

    /**
     * Saved permits followed by blank numbered rows up to {@see self::MIN_ROWS}.
     *
     * @return list<array{id: int|null, no_urut: int, uraian: string, tanggal: string, status: string, eviden: string|null, eviden_url: string|null}>
     */
    private function rows(Unit $unit, int $month, int $year, bool $embedImages = false): array
    {
        $rows = PdmPermitToWork::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('no_urut')->get()
            ->values()
            ->map(fn (PdmPermitToWork $p, int $i): array => [
                'id' => $p->id,
                'no_urut' => $i + 1,
                'uraian' => (string) ($p->uraian ?? ''),
                'tanggal' => $p->tanggal?->format('Y-m-d') ?? '',
                'status' => $p->status,
                'eviden' => $p->eviden,
                'eviden_url' => $this->evidenUrl($p->eviden, $embedImages),
            ])->all();

        for ($n = count($rows) + 1; $n <= self::MIN_ROWS; $n++) {
            $rows[] = ['id' => null, 'no_urut' => $n, 'uraian' => '', 'tanggal' => '', 'status' => 'open', 'eviden' => null, 'eviden_url' => null];
        }

        return $rows;
    }

    /**
     * The saved photo a posted row keeps: one of this month's own photos, or
     * the permit's photo when the request leaves the field out.
     *
     * @param  array<string, mixed>  $row
     * @param  list<string>  $savedPhotos
     */
    private function keptPhoto(array $row, ?PdmPermitToWork $old, array $savedPhotos): ?string
    {
        if (! array_key_exists('eviden', $row)) {
            return $old?->eviden;
        }

        return in_array($row['eviden'], $savedPhotos, true) ? $row['eviden'] : null;
    }

    /**
     * Public media URL for the page, or a resized data URI for dompdf.
     */
    private function evidenUrl(?string $path, bool $embed): ?string
    {
        if ($path === null || $path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return $embed ? PdfPhoto::dataUri($path, maxSide: 280) : PublicMediaController::url($path);
    }
}
