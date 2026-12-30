<?php

namespace App\Http\Controllers\Har;

use App\Enums\ActivityEvent;
use App\Enums\ReportModule;
use App\Http\Controllers\Concerns\DefersReportDocument;
use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Http\Controllers\Concerns\InteractsWithReportWorkflow;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Concerns\ResolvesUlReport;
use App\Http\Controllers\Controller;
use App\Models\HarDocumentRecord;
use App\Models\ReportPeriod;
use App\Services\ActivityLogger;
use App\Services\Har\HarDocumentBuilder;
use App\Services\Har\HarDocumentGridBuilder;
use App\Services\Operasi\DocumentGridBuilder;
use App\Services\Reports\BackgroundReportPdf;
use App\Services\Reports\OrientationPdfMerger;
use App\Services\Reports\ReportAttachmentMerger;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LaporanPengusahaanController extends Controller
{
    use DefersReportDocument;
    use EmbedsReportLogo;
    use InteractsWithReportWorkflow;
    use RendersReportPdf;
    use ResolvesUlReport;

    /** v8 = Lembar Pengesahan removed; v9 = one report per UL; v10 = embeds Formulir PdM, Formulir HAR, Jadwal & Input PdM; v11 = remove Laporan Project parts (Formulir Project HAR, Jadwal & Input PdM) so Laporan Pemeliharaan non-project stays separate from Laporan Project; v12 = verifiable QR signature slots synced to workflow / auto-signed creator (no master-profile signature_path). */
    private const BODY_VERSION = 12;

    private const FOOTER = 'PT PLN NUSANTARA POWER UP KENDARI - LAPORAN PEMELIHARAAN';

    public function __construct(
        private readonly HarDocumentBuilder $builder,
        private readonly HarDocumentGridBuilder $gridBuilder,
        private readonly DocumentGridBuilder $grids,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function edit(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->reportWorkflows()->canOpen($user, ReportModule::HarPengusahaan), 403);

        [$unit, $ul, $month, $year] = $this->ulTarget($request);

        $record = $this->currentRecord($unit->id, $month, $year);

        // Laporan Pengusahaan approval: Koordinator mengajukan → Team Leader menyetujui → Manager UL mengesahkan.
        $workflow = $this->reportWorkflows()->present($user, ReportModule::HarPengusahaan, $unit, $month, $year);

        return Inertia::render('har/laporan/pengusahaan', [
            'filters' => $this->ulFilters($unit, $ul, $month, $year),
            // The document body is built from every input of the month: loaded right after the page opens.
            ...$this->deferredDocument(fn (): array => UlReportScope::run($unit, function () use ($month, $record, $unit, $year): array {
                $data = $this->builder->buildPengusahaan($unit, $month, $year);

                return [
                    'document_number' => $data['document']['number'] ?? 'FMKD-314-10.3.3',
                    'content' => $this->withCurrentSignatures(
                        self::withCurrentCover($record?->content_html ?? $this->builder->pengusahaanBodyHtml($data)),
                        ReportModule::HarPengusahaan,
                        $unit,
                        $month,
                        $year,
                    ),
                    'content_styles' => $this->builder->contentStyles($data),
                    'letterhead' => $this->builder->letterhead($data),
                    'grid' => $record?->content_grid ?? $this->gridBuilder->build($data),
                ];
            })),
            'format' => $record?->format ?? 'html',
            'has_saved' => $record !== null,
            'pdf_url' => route('har.laporan.pengusahaan.pdf', $ul !== null
                ? ['service_unit_id' => $ul->id, 'month' => $month, 'year' => $year]
                : ['unit_id' => $unit->id, 'month' => $month, 'year' => $year]),
            'can_write' => $this->reportWorkflows()->canEdit($user, ReportModule::HarPengusahaan) && $workflow['editable'],
            'workflow' => $workflow,
        ]);
    }

    public function pdf(Request $request, OrientationPdfMerger $merger)
    {
        $user = $request->user();
        abort_unless($this->reportWorkflows()->canOpen($user, ReportModule::HarPengusahaan), 403);

        [$unit, , $month, $year] = $this->ulTarget($request);
        $record = $this->currentRecord($unit->id, $month, $year);

        [$styles, $body, $isGrid] = UlReportScope::run($unit, function () use ($month, $record, $unit, $year): array {
            $data = $this->builder->buildPengusahaan($unit, $month, $year);
            $isGrid = $record !== null && $record->format === 'grid' && ! empty($record->content_grid);
            $body = $isGrid
                ? $this->builder->letterhead($data).$this->grids->gridToHtml($record->content_grid)
                : $this->withCurrentSignatures(
                    $record?->content_html ?? $this->builder->pengusahaanBodyHtml($data),
                    ReportModule::HarPengusahaan,
                    $unit,
                    $month,
                    $year,
                );

            return [$this->builder->contentStyles($data), $body, $isGrid];
        });

        $body = $this->embedAssets($body);

        // Rendered in the background and kept until the content changes (BackgroundReportPdf).
        return app(BackgroundReportPdf::class)->respond(
            $request,
            "har-pengusahaan-{$unit->id}-{$year}-{$month}",
            [$isGrid ? 'grid' : 'text', $styles, $body, BackgroundReportPdf::attachmentsSignature(ReportModule::HarPengusahaan, $unit->id, $month, $year)],
            static fn (): string => app(ReportAttachmentMerger::class)->append(
                $isGrid
                    ? $merger->render($styles, $body, [['show' => '', 'orientation' => 'landscape']], [], self::FOOTER)
                    : $merger->renderSections($styles, $body, 'har-section', 'har-landscape', self::FOOTER, unnumberedPages: 1),
                ReportModule::HarPengusahaan, $unit->id, $month, $year,
            ),
            "Laporan-Pengusahaan-{$unit->id}-{$month}-{$year}.pdf",
            draftWatermark: $this->isReportDraft(ReportModule::HarPengusahaan, $unit->id, $month, $year),
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->reportWorkflows()->canEdit($user, ReportModule::HarPengusahaan), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'format' => ['required', Rule::in(['html', 'grid'])],
            'content_html' => ['required_if:format,html', 'nullable', 'string'],
            'content_grid' => ['required_if:format,grid', 'nullable', 'array'],
        ]);

        [$unit] = $this->ulIndukForUnit((int) $validated['unit_id'], $user);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $this->ensureReportEditable(ReportModule::HarPengusahaan, $unit, $month, $year);

        $data = UlReportScope::run($unit, fn (): array => $this->builder->buildPengusahaan($unit, $month, $year));
        $period = ReportPeriod::query()
            ->where('unit_id', $unit->id)->where('month', $month)->where('year', $year)->first();

        $record = HarDocumentRecord::query()->firstOrNew([
            'unit_id' => $unit->id, 'type' => 'pengusahaan', 'month' => $month, 'year' => $year,
        ]);
        if (! $record->exists) {
            $record->created_by = $user->id;
        }
        $record->report_period_id = $period?->id;
        $record->document_number = $data['document']['number'] ?? 'FMKD-314-10.3.3';
        $record->format = $validated['format'];
        $record->content_version = self::BODY_VERSION;
        if (array_key_exists('content_html', $validated) && $validated['content_html'] !== null) {
            $record->content_html = $validated['content_html'];
        }
        if (array_key_exists('content_grid', $validated) && $validated['content_grid'] !== null) {
            $record->content_grid = $validated['content_grid'];
        }
        $record->snapshot = $data['report'];
        $record->save();

        $this->activityLogger->log(
            ActivityEvent::Created,
            "Menyimpan Laporan Pemeliharaan {$unit->name} periode {$month}/{$year}",
            $record,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Laporan Pemeliharaan disimpan.']);

        return back();
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->reportWorkflows()->canEdit($user, ReportModule::HarPengusahaan), 403);

        [$unit, , $month, $year] = $this->ulTarget($request);
        $this->ensureReportEditable(ReportModule::HarPengusahaan, $unit, $month, $year);

        [$data, $html, $grid] = UlReportScope::run($unit, function () use ($month, $unit, $year): array {
            $data = $this->builder->buildPengusahaan($unit, $month, $year);

            return [$data, $this->builder->pengusahaanBodyHtml($data), $this->gridBuilder->build($data)];
        });
        $period = ReportPeriod::query()
            ->where('unit_id', $unit->id)->where('month', $month)->where('year', $year)->first();

        $record = HarDocumentRecord::query()->firstOrNew([
            'unit_id' => $unit->id, 'type' => 'pengusahaan', 'month' => $month, 'year' => $year,
        ]);
        if (! $record->exists) {
            $record->created_by = $user->id;
        }
        $record->report_period_id = $period?->id;
        $record->document_number = $data['document']['number'] ?? 'FMKD-314-10.3.3';
        $record->format = 'html';
        $record->content_version = self::BODY_VERSION;
        $record->content_html = $html;
        $record->content_grid = $grid;
        $record->snapshot = $data['report'];
        $record->save();

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Memuat ulang Laporan Pemeliharaan {$unit->name} periode {$month}/{$year}",
            $record,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen laporan dimuat ulang dari data terbaru.']);

        return back();
    }

    private function existingRecord(int $unitId, int $month, int $year): ?HarDocumentRecord
    {
        return HarDocumentRecord::query()
            ->where('unit_id', $unitId)->where('type', 'pengusahaan')
            ->where('month', $month)->where('year', $year)
            ->first();
    }

    private function currentRecord(int $unitId, int $month, int $year): ?HarDocumentRecord
    {
        $record = $this->existingRecord($unitId, $month, $year);

        return $record !== null && (int) $record->content_version === self::BODY_VERSION ? $record : null;
    }
}
