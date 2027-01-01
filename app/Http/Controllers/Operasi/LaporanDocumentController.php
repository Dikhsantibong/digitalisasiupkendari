<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Enums\ReportModule;
use App\Http\Controllers\Concerns\DefersReportDocument;
use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Http\Controllers\Concerns\InteractsWithReportWorkflow;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\OperasiReportDocument;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Operasi\DocumentGridBuilder;
use App\Services\Operasi\OperasiDailyRecaps;
use App\Services\Operasi\OperasiReportSections;
use App\Services\Operasi\OperasiReportTables;
use App\Services\Operasi\Reports\OperasiReport;
use App\Services\Operasi\Reports\ReportRegistry;
use App\Services\Reports\BackgroundReportPdf;
use App\Services\Reports\OrientationPdfMerger;
use App\Services\Reports\ReportAttachmentMerger;
use App\Support\Indonesian;
use App\Support\SafeRegex;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * The editable Operasi report document — same feature as Berita Acara & the HAR
 * report: the report is generated with its figures filled in, opened in a
 * Word-like editor (or an Excel-like grid), saved as editable HTML/grid, and
 * exported to PDF (dompdf) from exactly that edited content.
 */
class LaporanDocumentController extends Controller
{
    use DefersReportDocument;
    use EmbedsReportLogo;
    use InteractsWithReportWorkflow;
    use RendersReportPdf;

    /**
     * Current report-body template version. Bump when the layout changes so
     * documents saved against an older layout re-render from the new template.
     * v2 = full framework (cover, exec summary, daftar isi, istilah) + one
     * section per page; v3 = corporate polish (footer + page numbers, ToC
     * leaders, landscape wide tables); v4 = redesigned corporate cover matching MKP+PLN branding;
     * v5 = Daftar Isi I–V structure, one `.op-section` per point (tables landscape,
     *      sampul/daftar isi/resume/lampiran portrait), red line when a point has
     *      no data, Daftar Isi page numbers filled at export, cover unnumbered;
     * v6 = Lembar Pengesahan, Resume Statistik with 3D charts, and every jadwal /
     *      input point embedding its own PDF view (OperasiReportTables);
     * v7 = Lembar Pengesahan & tanda tangan laporan from the report workflow;
     * v8 = Jadwal Shift Operator carries the real attendance from the presensi
     *      (hadir / tidak hadir marks, Hadir, Tdk Hadir, % Hadir);
     * v12 = removes duplicate point 10 (Pembuatan Data Teknis, #sec-4-10),
     *       keeping Jadwal Pembuatan Data Teknis KIT (#sec-4-7);
     * v13 = embeds both Kerja Shift & Non Shift schedules (color-coded + recap)
     *       in #sec-4-1 and live-refreshes #sec-4-1 on saved documents;
     * v14 = removes Laporan Unsafe Action & Unsafe Condition (#sec-4-13); points
     *       11 Patrol Check (#sec-4-12) & 12 Laporan 5S5R (#sec-4-14) print a
     *       compact monthly recap — the full daily sheets with eviden photos are
     *       VI. Lampiran of the downloaded PDF only (OperasiReportTables::lampiran);
     * v15 = Monitoring FLM & Kondisi Abnormal fit the page width (Eviden no
     *       longer cut off), Meeting Shift / Inventarisasi / Pembuatan IK / Data
     *       Teknis print the page's default rows when nothing is saved, coloured
     *       table headers, Jadwal Shift styled like Operator > Jadwal Shift.
     * v17 = Static CSS extraction for saved documents (avoids rebuilding all 15
     *       tables + 3D charts on PDF export), right-sized thumbnails (280px /
     *       480px for 5S5R), and unified PrintLogo transparency handling.
     */
    private const BODY_VERSION = 17;

    /** VI. Lampiran sheets that exist only in the downloaded PDF. */
    private const PDF_LAMPIRAN_IDS = ['sec-lampiran-patrol', 'sec-lampiran-5s5r', 'sec-lampiran-ik'];

    private const FOOTER = 'PT PLN NUSANTARA POWER UP KENDARI - LAPORAN OPERASI PEMBANGKIT';

    /**
     * The tables of this report that hold a whole month without an upper limit
     * (found in the section => rows per PDF sheet, LongTableSheets). Patrol Check
     * and 5S5R in the Lampiran are one part per entry / day already.
     */
    private const ROWS_PER_SHEET = [
        'id="sec-4-12"' => 48,
        'id="sec-4-14"' => 60,
        'op-v-operasi-input-flm-monitoring-pdf' => 30,
        'op-v-operasi-input-kondisi-abnormal-pdf' => 40,
        'op-v-operasi-input-material-peralatan-pdf' => 100,
        'op-v-operasi-input-permit-to-work-pdf' => 40,
    ];

    public function __construct(
        private readonly ReportRegistry $registry,
        private readonly DocumentGridBuilder $gridBuilder,
        private readonly OperasiReportSections $sections,
        private readonly OperasiReportTables $tables,
        private readonly OperasiDailyRecaps $recaps,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /** @var array<string, array<string, mixed>> OperasiReportTables payload per unit & period, built once per request */
    private array $builtTables = [];

    public function edit(Request $request, string $report): Response
    {
        $user = $request->user();
        $this->authorizeReportView($request, ReportModule::Operasi, PermissionName::OperasiLaporanView);

        [$definition, $unit, $engine, $month, $year] = $this->resolveTarget($request, $report);

        $record = $this->currentRecord($definition, $unit->id, $engine?->id, $month, $year);

        $workflow = $this->reportWorkflows()->present($user, ReportModule::Operasi, $unit, $month, $year);

        return Inertia::render('operasi/laporan/document', [
            'report' => ['code' => $definition->code(), 'title' => $definition->title()],
            'filters' => [
                'unit_id' => $unit->id,
                'engine_id' => $engine?->id,
                'month' => $month,
                'year' => $year,
            ],
            // The document body is built from every input of the month: loaded right after the page opens.
            ...$this->deferredDocument(function () use ($definition, $engine, $month, $record, $unit, $year): array {
                $data = $definition->build($unit, $month, $year, $engine);
                $documentNumber = $this->documentNumber($unit, $month, $year);

                return [
                    'document_number' => $documentNumber,
                    'content' => $record?->content_html !== null
                        ? $this->refreshSavedHtml($record->content_html, $unit, $month, $year)
                        : $this->bodyHtml($definition, $data, $documentNumber, $unit, $month, $year),
                    'content_styles' => $this->styles(),
                    'letterhead' => $this->letterhead($definition, $data),
                    'grid' => $record?->content_grid ?? $this->gridBuilder->forMonthlyReport($data),
                ];
            }),
            'format' => $record?->format ?? 'html',
            'has_saved' => $record !== null,
            'pdf_url' => route('operasi.laporan.document.pdf', [
                'report' => $definition->code(),
                'unit_id' => $unit->id,
                'engine_id' => $engine?->id,
                'month' => $month,
                'year' => $year,
            ]),
            'can_write' => $user->hasPermissionTo(PermissionName::OperasiLaporanView) && ! $user->isReadOnly() && $workflow['editable'],
            'workflow' => $workflow,
        ]);
    }

    public function pdf(Request $request, string $report, OrientationPdfMerger $merger)
    {
        $user = $request->user();
        $this->authorizeReportView($request, ReportModule::Operasi, PermissionName::OperasiLaporanView);

        [$definition, $unit, $engine, $month, $year] = $this->resolveTarget($request, $report);

        $record = $this->currentRecord($definition, $unit->id, $engine?->id, $month, $year);

        $filename = "Laporan-{$definition->code()}-{$unit->id}-{$month}-{$year}.pdf";
        $identity = "operasi-{$definition->code()}-{$unit->id}-".($engine?->id ?? 0)."-{$year}-{$month}";
        $attachments = BackgroundReportPdf::attachmentsSignature(ReportModule::Operasi, $unit->id, $month, $year);
        $unitId = $unit->id;
        // Static closures: the render runs in its own process (BackgroundReportPdf) and must not carry the controller.
        $appendAttachments = static fn (string $pdf): string => app(ReportAttachmentMerger::class)->append($pdf, ReportModule::Operasi, $unitId, $month, $year);

        if ($record !== null && $record->format === 'grid' && ! empty($record->content_grid)) {
            // Excel mode: the letterhead (logo + kop) is added here — a
            // spreadsheet cannot hold it — above the edited grid body.
            $data = $definition->build($unit, $month, $year, $engine);
            $content = $this->embedAssets($this->letterhead($definition, $data).$this->gridBuilder->gridToHtml($record->content_grid));

            return $this->backgroundPdf()->respond(
                $request,
                $identity,
                ['grid', $content, $attachments],
                fn (): string => $appendAttachments($this->renderReportPdf('operasi.laporan.pdf-shell', ['content' => $content])),
                $filename,
                draftWatermark: $this->isReportDraft(ReportModule::Operasi, $unit->id, $month, $year),
            );
        }

        // Text mode: every Daftar Isi point prints in its own orientation and the
        // portrait & landscape pages are merged into one PDF. Large photos saved in the
        // document go to temp files first, so the HTML handled below stays small.
        $imageDirectory = OrientationPdfMerger::temporaryImageDirectory();
        [$saved, $imageFiles] = $record?->content_html !== null
            ? $merger->externalizeLargeImages($record->content_html, $imageDirectory)
            : [null, []];

        if ($saved !== null) {
            $content = $this->refreshSavedHtml($saved, $unit, $month, $year);
        } else {
            $data = $definition->build($unit, $month, $year, $engine);
            $content = $this->bodyHtml($definition, $data, $this->documentNumber($unit, $month, $year), $unit, $month, $year);
        }

        // VI. Lampiran: the full daily Patrol Check & 5S5R sheets, rendered for the PDF only.
        $lampiran = $this->tables->lampiran($unit, $month, $year);

        $styles = $this->styles().PHP_EOL.$lampiran['css'];
        // Hundreds of sheets: their logo is a file, not a copy of the picture in every one of them.
        $body = $this->embedAssets(self::withPdfLampiran($content, $this->linkPrintLogo($lampiran['html'])));
        $sections = max(self::sectionCount($saved ?? ''), self::sectionCount($body), 1);

        // dompdf needs 15–60 s+ for this report — longer than the web server waits — so
        // it renders in the background and is kept until the HTML, CSS or attachments
        // change (the per-request temp folder is left out of the key).
        return $this->backgroundPdf()->respond(
            $request,
            $identity,
            [
                'text-v'.self::BODY_VERSION,
                $styles,
                str_replace(str_replace(DIRECTORY_SEPARATOR, '/', $imageDirectory), '', $body),
                $attachments,
            ],
            static function () use ($merger, $styles, $body, $sections, $appendAttachments, $unitId, $month, $year): string {
                $pdf = $merger->renderSections($styles, $body, 'op-section', 'op-landscape', self::FOOTER, unnumberedPages: 1, rowsPerSheet: self::ROWS_PER_SHEET);

                // Every section starts a page: fewer pages means a failed render — never keep it.
                if (self::pdfPageCount($pdf) < $sections) {
                    Log::warning('Laporan Operasi PDF has fewer pages than sections; not kept.', [
                        'unit_id' => $unitId, 'month' => $month, 'year' => $year,
                        'pages' => self::pdfPageCount($pdf), 'sections' => $sections, 'body_bytes' => strlen($body),
                    ]);

                    throw new RuntimeException('Halaman PDF lebih sedikit dari jumlah bagian laporan.');
                }

                return $appendAttachments($pdf);
            },
            $filename,
            // The temp photos are needed until the render is over.
            static fn () => OrientationPdfMerger::removeImageFiles($imageFiles, $imageDirectory),
            draftWatermark: $this->isReportDraft(ReportModule::Operasi, $unit->id, $month, $year),
        );
    }

    private function backgroundPdf(): BackgroundReportPdf
    {
        return app(BackgroundReportPdf::class);
    }

    public function store(Request $request, string $report): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiLaporanView), 403);

        [$definition, $unit, $engine, $month, $year] = $this->resolveTarget($request, $report);
        $this->ensureReportEditable(ReportModule::Operasi, $unit, $month, $year);

        $validated = $request->validate([
            'format' => ['required', Rule::in(['html', 'grid'])],
            'content_html' => ['required_if:format,html', 'nullable', 'string'],
            'content_grid' => ['required_if:format,grid', 'nullable', 'array'],
        ]);

        $data = $definition->build($unit, $month, $year, $engine);

        $record = OperasiReportDocument::query()->firstOrNew([
            'unit_id' => $unit->id,
            'report_code' => $definition->code(),
            'engine_id' => $engine?->id,
            'month' => $month,
            'year' => $year,
        ]);
        if (! $record->exists) {
            $record->created_by = $user->id;
        }
        $record->document_number = $this->documentNumber($unit, $month, $year);
        $record->format = $validated['format'];
        $record->content_version = self::BODY_VERSION;
        if (($validated['content_html'] ?? null) !== null) {
            $record->content_html = $validated['content_html'];
        }
        if (($validated['content_grid'] ?? null) !== null) {
            $record->content_grid = $validated['content_grid'];
        }
        $record->snapshot = $data;
        $record->save();

        $this->activityLogger->log(
            ActivityEvent::Created,
            "Menyimpan Dokumen {$definition->title()} {$unit->name} periode {$month}/{$year}",
            $record,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen laporan disimpan.']);

        return back();
    }

    /**
     * Rebuild the saved document from the latest data & template, discarding any
     * manual edits — so an improved report layout reaches a document that was
     * already saved with the old layout.
     */
    public function regenerate(Request $request, string $report): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiLaporanView), 403);

        [$definition, $unit, $engine, $month, $year] = $this->resolveTarget($request, $report);
        $this->ensureReportEditable(ReportModule::Operasi, $unit, $month, $year);

        $data = $definition->build($unit, $month, $year, $engine);
        $grid = $this->gridBuilder->forMonthlyReport($data);

        $record = OperasiReportDocument::query()->firstOrNew([
            'unit_id' => $unit->id,
            'report_code' => $definition->code(),
            'engine_id' => $engine?->id,
            'month' => $month,
            'year' => $year,
        ]);
        if (! $record->exists) {
            $record->created_by = $user->id;
        }
        $record->document_number = $this->documentNumber($unit, $month, $year);
        $record->format = 'html';
        $record->content_version = self::BODY_VERSION;
        $record->content_html = $this->bodyHtml($definition, $data, $this->documentNumber($unit, $month, $year), $unit, $month, $year);
        $record->content_grid = $grid;
        $record->snapshot = $data;
        $record->save();

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Memuat ulang Dokumen {$definition->title()} {$unit->name} periode {$month}/{$year}",
            $record,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen dimuat ulang dari data terbaru.']);

        return back();
    }

    /**
     * Resolve and authorise the report/unit/engine/period from the request.
     *
     * @return array{0: OperasiReport, 1: Unit, 2: Machine|null, 3: int, 4: int}
     */
    private function resolveTarget(Request $request, string $report): array
    {
        $definition = $this->registry->find($report);
        abort_if($definition === null, 404);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($request->user()->canAccessUnit($unit), 403);

        $engine = null;
        if ($definition->requiresEngine() || ($request->filled('engine_id') && $request->integer('engine_id') > 0)) {
            $engine = Machine::query()->where('unit_id', $unit->id)->find($request->integer('engine_id'));
        }

        $month = (int) $request->integer('month');
        $year = (int) $request->integer('year');
        abort_unless($month >= 1 && $month <= 12 && $year >= 2000 && $year <= 2100, 404);

        return [$definition, $unit, $engine, $month, $year];
    }

    private function existingRecord(OperasiReport $definition, int $unitId, ?int $engineId, int $month, int $year): ?OperasiReportDocument
    {
        return OperasiReportDocument::query()
            ->where('unit_id', $unitId)
            ->where('report_code', $definition->code())
            ->where('engine_id', $engineId)
            ->where('month', $month)
            ->where('year', $year)
            ->first();
    }

    /**
     * The saved document only when built from the current template version; a
     * stale one is ignored so the fresh template renders instead.
     */
    private function currentRecord(OperasiReport $definition, int $unitId, ?int $engineId, int $month, int $year): ?OperasiReportDocument
    {
        $record = $this->existingRecord($definition, $unitId, $engineId, $month, $year);

        return $record !== null && (int) $record->content_version === self::BODY_VERSION ? $record : null;
    }

    private function documentNumber(Unit $unit, int $month, int $year): string
    {
        return sprintf('LAP-OPS/%s/%02d-%d', $unit->code ?? $unit->id, $month, $year);
    }

    /**
     * The full report body in Daftar Isi order (sampul, daftar isi, resume
     * statistik, every Laporan Operasi point, lampiran) — the default
     * text-mode content and PDF.
     *
     * @param  array<string, mixed>  $data
     */
    private function bodyHtml(OperasiReport $definition, array $data, string $documentNumber, Unit $unit, int $month, int $year): string
    {
        return view('operasi.laporan.document-body', [
            'report' => $data,
            'sections' => $this->sections->document($unit, $month, $year),
            'tables' => $this->tables($unit, $month, $year, $data),
            'pengesahan' => $this->tables->pengesahan($unit, $month, $year),
            'documentNumber' => $documentNumber,
            'reportTitle' => $definition->title(),
        ])->render();
    }

    /**
     * The embedded jadwal / input tables and the resume statistik.
     *
     * @param  array<string, mixed>  $data  the MonthlyEngineReport payload
     * @return array<string, mixed>
     */
    private function tables(Unit $unit, int $month, int $year, array $data): array
    {
        $engineDaysFilled = collect($data['rows'] ?? [])
            ->filter(fn (array $row): bool => (bool) ($row['is_complete'] ?? (($row['kwh_produksi_stand_akhir'] ?? null) !== null)))
            ->count();

        return $this->builtTables["{$unit->id}-{$month}-{$year}"] ??= $this->tables->build($unit, $month, $year, $engineDaysFilled);
    }

    /**
     * The report styles plus the scoped styles of every embedded table.
     */
    private function styles(): string
    {
        return view('operasi.laporan.styles')->render()."\n".$this->tables->staticStyles();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function letterhead(OperasiReport $definition, array $data): string
    {
        return view('operasi.laporan.partials.letterhead', [
            'report' => $data,
            'title' => $definition->title(),
        ])->render();
    }

    private function refreshSavedHtml(string $html, Unit $unit, int $month, int $year): string
    {
        $signed = $this->withCurrentSignatures($html, ReportModule::Operasi, $unit, $month, $year);
        $withShift = self::replaceSection41($signed, $this->renderSection41Html($unit, $month, $year));

        // Points 11 & 12 are compact recaps: always re-rendered from the latest input.
        $withPatrol = OperasiDailyRecaps::replaceSection($withShift, 'sec-4-12', $this->recaps->renderPatrolCheckSection($unit, $month, $year));

        return OperasiDailyRecaps::replaceSection($withPatrol, 'sec-4-14', $this->recaps->renderProgram5s5rSection($unit, $month, $year));
    }

    /**
     * Append the PDF-only Lampiran sheets after the body; a Daftar Isi /
     * Lampiran link to a sheet that has no data this month prints "-" instead
     * of an unresolved page number.
     */
    /** Number of `.op-section` blocks (each prints from a new page). */
    public static function sectionCount(string $html): int
    {
        return (int) preg_match_all('#class="(?:[^"]*\s)?op-section(?=[\s"])#', $html);
    }

    /** Page count of a PDF written by FPDF / dompdf (uncompressed page objects). */
    public static function pdfPageCount(string $pdf): int
    {
        return (int) preg_match_all('#/Type\s*/Page(?![s\w])#', $pdf);
    }

    public static function withPdfLampiran(string $content, string $lampiranHtml): string
    {
        foreach (self::PDF_LAMPIRAN_IDS as $id) {
            if (! str_contains($lampiranHtml, 'id="'.$id.'"')) {
                $content = SafeRegex::replace('#<a\b[^>]*href="\#'.$id.'"[^>]*>.*?</a>#s', '-', $content);
            }
        }

        return trim($lampiranHtml) === '' ? $content : $content.PHP_EOL.'<div class="page-break"></div>'.PHP_EOL.$lampiranHtml;
    }

    private function renderSection41Html(Unit $unit, int $month, int $year): string
    {
        return view('operasi.laporan.partials.jadwal-shift-section', [
            'kop' => ['unitName' => $unit->name],
            'periodLabel' => Indonesian::monthName($month).' '.$year,
            'shiftOperator' => $this->sections->shiftOperator($unit, $month, $year),
        ])->render();
    }

    public static function replaceSection41(string $html, string $replacementSection): string
    {
        $pattern = '#<div\b(?=[^>]*\bclass="[^"]*\bop-section\b[^"]*")(?=[^>]*\bid="sec-4-1")[^>]*>.*?(?=<div\b[^>]*\bclass="[^"]*\bpage-break\b[^"]*"[^>]*>(?:\s|&nbsp;)*</div>\s*(?:<!--.*?-->\s*)?<div\b[^>]*\bid="sec-4-1-kegiatan")#si';
        if (preg_match($pattern, $html)) {
            return SafeRegex::replaceCallback($pattern, static fn (): string => $replacementSection."\n\n", $html, 1);
        }

        return $html;
    }
}
