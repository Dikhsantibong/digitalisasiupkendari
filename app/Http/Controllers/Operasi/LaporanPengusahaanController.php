<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\ReportModule;
use App\Http\Controllers\Concerns\DefersReportDocument;
use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Http\Controllers\Concerns\InteractsWithReportWorkflow;
use App\Http\Controllers\Concerns\ResolvesUlReport;
use App\Http\Controllers\Controller;
use App\Models\OperasiReportDocument;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Operasi\DocumentGridBuilder;
use App\Services\Operasi\OperasiPengusahaanDocument;
use App\Services\Reports\BackgroundReportPdf;
use App\Services\Reports\OrientationPdfMerger;
use App\Services\Reports\ReportAttachmentMerger;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Laporan Operasi — Akses 2: the document built from
 * every Operasi input (see {@see OperasiPengusahaanDocument}),
 * viewed by TL / Staf Operasi & Manager UL (operasi.pengusahaan.view), edited
 * and saved by TL / Staf (operasi.pengusahaan.write), completed and submitted
 * by the Koordinator (operasi.pengusahaan.submit). Saved as an
 * operasi_report_documents row with report_code "pengusahaan".
 *
 * Per UL (user, 2026-12-04): one report combines every unit of the UL,
 * stored and approved on its induk unit ({@see ResolvesUlReport}).
 */
class LaporanPengusahaanController extends Controller
{
    use DefersReportDocument;
    use EmbedsReportLogo;
    use InteractsWithReportWorkflow;
    use ResolvesUlReport;

    public const REPORT_CODE = 'pengusahaan';

    private const BODY_VERSION = 6;

    private const FOOTER = 'PT PLN NUSANTARA POWER UP KENDARI - LAPORAN OPERASI';

    public function __construct(
        private readonly OperasiPengusahaanDocument $document,
        private readonly DocumentGridBuilder $grids,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function edit(Request $request): InertiaResponse
    {
        $user = $request->user();
        abort_unless($this->reportWorkflows()->canOpen($user, ReportModule::OperasiPengusahaan), 403);

        [$unit, $ul, $month, $year] = $this->ulTarget($request);
        $record = $this->currentRecord($unit->id, $month, $year);

        // Laporan Pengusahaan approval: Koordinator mengajukan → Team Leader menyetujui → Manager UL mengesahkan.
        $workflow = $this->reportWorkflows()->present($user, ReportModule::OperasiPengusahaan, $unit, $month, $year);

        return Inertia::render('operasi/laporan/pengusahaan', [
            'filters' => $this->ulFilters($unit, $ul, $month, $year),
            // The document body is built from every input of the month: loaded right after the page opens.
            ...$this->deferredDocument(fn (): array => UlReportScope::run($unit, function () use ($month, $record, $request, $unit, $year): array {
                $data = $this->document->build($unit, $month, $year, $request->user(), includeGridSections: $record?->content_grid === null);

                return [
                    'document_number' => $data['document']['number'],
                    'content' => $record?->content_html !== null
                        ? self::withCurrentCover($this->document->refreshSignatureBlock($record->content_html, $unit, $month, $year))
                        : $this->document->bodyHtml($data),
                    'content_styles' => $this->document->styles($data),
                    'letterhead' => $this->document->letterhead($data),
                    'grid' => $record?->content_grid ?? $this->document->grid($data),
                ];
            })),
            'format' => $record?->format ?? 'html',
            'has_saved' => $record !== null,
            'pdf_url' => route('operasi.laporan.pengusahaan.pdf', $ul !== null ? ['service_unit_id' => $ul->id, 'month' => $month, 'year' => $year] : ['unit_id' => $unit->id, 'month' => $month, 'year' => $year]),
            'can_write' => $this->reportWorkflows()->canEdit($user, ReportModule::OperasiPengusahaan) && $workflow['editable'],
            'workflow' => $workflow,
        ]);
    }

    public function pdf(Request $request, OrientationPdfMerger $merger): Response
    {
        $user = $request->user();
        abort_unless($this->reportWorkflows()->canOpen($user, ReportModule::OperasiPengusahaan), 403);

        [$unit, , $month, $year] = $this->ulTarget($request);

        return UlReportScope::run($unit, fn (): Response => $this->renderPdf($request, $merger, $unit, $month, $year));
    }

    private function renderPdf(Request $request, OrientationPdfMerger $merger, Unit $unit, int $month, int $year): Response
    {
        $record = $this->currentRecord($unit->id, $month, $year);
        $isGrid = $record !== null && $record->format === 'grid' && ! empty($record->content_grid);
        $data = $this->document->build($unit, $month, $year, $request->user(), includeGridSections: $isGrid);
        $styles = $this->document->styles($data);
        $body = $isGrid
            ? $this->embedAssets($this->document->letterhead($data).$this->grids->gridToHtml($record->content_grid))
            // Every chapter prints in its own orientation; portrait and landscape pages are merged in order.
            : $this->embedAssets($record?->content_html !== null
                ? $this->document->refreshSignatureBlock($record->content_html, $unit, $month, $year)
                : $this->document->bodyHtml($data));

        // Rendered in the background (outside this request, so the UL scope is applied
        // again there) and kept until the content changes (BackgroundReportPdf).
        return app(BackgroundReportPdf::class)->respond(
            $request,
            "operasi-pengusahaan-{$unit->id}-{$year}-{$month}",
            [$isGrid ? 'grid' : 'text', $styles, $body, BackgroundReportPdf::attachmentsSignature(ReportModule::OperasiPengusahaan, $unit->id, $month, $year)],
            static fn (): string => UlReportScope::run($unit, static fn (): string => app(ReportAttachmentMerger::class)->append(
                $isGrid
                    ? $merger->render($styles, $body, [['show' => '', 'orientation' => 'landscape']], [], self::FOOTER)
                    // Sampul (I) and Daftar Isi (II) are not counted: halaman 1 is the first chapter.
                    : $merger->renderSections($styles, $body, 'op-p-section', 'op-p-landscape', self::FOOTER, unnumberedPages: str_contains($body, 'id="bab-daftar-isi"') ? 2 : 1),
                ReportModule::OperasiPengusahaan, $unit->id, $month, $year,
            )),
            'Laporan-Pengusahaan-Operasi-'.$unit->id.'-'.$month.'-'.$year.'.pdf',
            draftWatermark: $this->isReportDraft(ReportModule::OperasiPengusahaan, $unit->id, $month, $year),
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->reportWorkflows()->canEdit($user, ReportModule::OperasiPengusahaan), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'format' => ['required', Rule::in(['html', 'grid'])],
            'content_html' => ['required_if:format,html', 'nullable', 'string'],
            'content_grid' => ['required_if:format,grid', 'nullable', 'array'],
        ]);

        [$unit] = $this->ulIndukForUnit((int) $validated['unit_id'], $user);
        [$month, $year] = [(int) $validated['month'], (int) $validated['year']];
        $this->ensureReportEditable(ReportModule::OperasiPengusahaan, $unit, $month, $year);

        $data = UlReportScope::run($unit, fn (): array => $this->document->build($unit, $month, $year, $request->user()));
        $record = $this->recordFor($unit->id, $month, $year, $user->id);
        $record->document_number = $data['document']['number'];
        $record->format = $validated['format'];
        $record->content_version = self::BODY_VERSION;
        if (($validated['content_html'] ?? null) !== null) {
            $record->content_html = $validated['content_html'];
        }
        if (($validated['content_grid'] ?? null) !== null) {
            $record->content_grid = $validated['content_grid'];
        }
        $record->snapshot = $data['report'];
        $record->save();

        $this->activityLogger->log(ActivityEvent::Created, "Menyimpan Laporan Operasi {$unit->name} periode {$month}/{$year}", $record, unit: $unit->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Laporan Operasi berhasil disimpan.']);

        return back();
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->reportWorkflows()->canEdit($user, ReportModule::OperasiPengusahaan), 403);

        [$unit, , $month, $year] = $this->ulTarget($request);
        $this->ensureReportEditable(ReportModule::OperasiPengusahaan, $unit, $month, $year);
        [$data, $html, $grid] = UlReportScope::run($unit, function () use ($month, $request, $unit, $year): array {
            $data = $this->document->build($unit, $month, $year, $request->user());

            return [$data, $this->document->bodyHtml($data), $this->document->grid($data)];
        });

        $record = $this->recordFor($unit->id, $month, $year, $user->id);
        $record->document_number = $data['document']['number'];
        $record->format = 'html';
        $record->content_version = self::BODY_VERSION;
        $record->content_html = $html;
        $record->content_grid = $grid;
        $record->snapshot = $data['report'];
        $record->save();

        $this->activityLogger->log(ActivityEvent::Updated, "Memuat ulang Laporan Operasi {$unit->name} periode {$month}/{$year}", $record, unit: $unit->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen Laporan Operasi dimuat ulang dari data terbaru.']);

        return back();
    }

    private function recordFor(int $unitId, int $month, int $year, int $userId): OperasiReportDocument
    {
        $record = OperasiReportDocument::query()->firstOrNew([
            'unit_id' => $unitId, 'report_code' => self::REPORT_CODE, 'engine_id' => null, 'month' => $month, 'year' => $year,
        ]);
        if (! $record->exists) {
            $record->created_by = $userId;
        }

        return $record;
    }

    private function currentRecord(int $unitId, int $month, int $year): ?OperasiReportDocument
    {
        $record = OperasiReportDocument::query()
            ->where('unit_id', $unitId)->where('report_code', self::REPORT_CODE)->whereNull('engine_id')
            ->where('month', $month)->where('year', $year)
            ->first();

        return $record !== null && (int) $record->content_version === self::BODY_VERSION ? $record : null;
    }
}
