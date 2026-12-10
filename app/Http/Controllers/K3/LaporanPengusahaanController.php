<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Enums\ReportModule;
use App\Http\Controllers\Concerns\DefersReportDocument;
use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Http\Controllers\Concerns\InteractsWithReportWorkflow;
use App\Http\Controllers\Concerns\ResolvesUlReport;
use App\Http\Controllers\Controller;
use App\Models\K3DocumentRecord;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\K3\K3DocumentBuilder;
use App\Services\K3\K3DocumentGridBuilder;
use App\Services\Operasi\DocumentGridBuilder;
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

class LaporanPengusahaanController extends Controller
{
    use DefersReportDocument;
    use EmbedsReportLogo;
    use InteractsWithReportWorkflow;
    use ResolvesUlReport;

    /** v2 = Lembar Pengesahan removed; v3 = one report per UL (every unit of the UL combined, 2026-12-04). */
    private const BODY_VERSION = 3;

    private const FOOTER = 'PT PLN NUSANTARA POWER UP KENDARI - LAPORAN KINERJA K3 & KAM';

    public function __construct(
        private readonly K3DocumentBuilder $builder,
        private readonly K3DocumentGridBuilder $gridBuilder,
        private readonly DocumentGridBuilder $grids,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function edit(Request $request): InertiaResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::K3PengusahaanView), 403);

        [$unit, $ul, $month, $year] = $this->ulTarget($request);

        $record = $this->currentRecord($unit->id, $month, $year);

        // Laporan Pengusahaan approval: Staf mengajukan → Team Leader menyetujui → Manager UL mengesahkan.
        $workflow = $this->reportWorkflows()->present($user, ReportModule::K3Pengusahaan, $unit, $month, $year);

        return Inertia::render('k3/laporan/pengusahaan', [
            'filters' => $this->ulFilters($unit, $ul, $month, $year),
            // The document body is built from every input of the month: loaded right after the page opens.
            ...$this->deferredDocument(fn (): array => UlReportScope::run($unit, function () use ($month, $record, $unit, $year): array {
                $data = $this->builder->buildPengusahaan($unit, $month, $year);

                return [
                    'document_number' => $data['document']['number'] ?? 'FMKD-314-10.3.3',
                    'content' => $record?->content_html ?? $this->builder->pengusahaanBodyHtml($data),
                    'content_styles' => $this->builder->pengusahaanStyles(),
                    'letterhead' => $this->builder->letterhead($data),
                    'grid' => $record?->content_grid ?? $this->gridBuilder->buildPengusahaan($data),
                ];
            })),
            'format' => $record?->format ?? 'html',
            'has_saved' => $record !== null,
            'pdf_url' => route('k3.laporan.pengusahaan.pdf', $ul !== null
                ? ['service_unit_id' => $ul->id, 'month' => $month, 'year' => $year]
                : ['unit_id' => $unit->id, 'month' => $month, 'year' => $year]),
            'can_write' => $user->hasPermissionTo(PermissionName::K3PengusahaanWrite) && ! $user->isReadOnly() && $workflow['editable'],
            'workflow' => $workflow,
        ]);
    }

    public function pdf(Request $request, OrientationPdfMerger $merger): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::K3PengusahaanView), 403);

        [$unit, , $month, $year] = $this->ulTarget($request);

        $record = $this->currentRecord($unit->id, $month, $year);
        $styles = $this->builder->pengusahaanStyles();
        $data = UlReportScope::run($unit, fn (): array => $this->builder->buildPengusahaan($unit, $month, $year));
        $bodyHtml = $record?->content_html ?? UlReportScope::run($unit, fn (): string => $this->builder->pengusahaanBodyHtml($data));

        if ($record !== null && $record->format === 'grid' && ! empty($record->content_grid)) {
            $kind = 'grid';
            $body = $this->embedAssets($this->builder->letterhead($data).$this->grids->gridToHtml($record->content_grid));
            $segments = [['show' => '', 'orientation' => 'landscape']];
            $only = [];
        } else {
            $kind = 'text';
            $body = $this->embedAssets($bodyHtml);
            // Portrait cover & narrow sections, landscape wide tables (and the photo
            // appendix of documents saved before the report moved to pengusahaan data).
            $segments = array_values(array_filter([
                ['show' => 'seg-cover-info', 'orientation' => 'portrait'],
                ['show' => 'seg-tables-wide', 'orientation' => 'landscape'],
                ['show' => 'seg-attachments', 'orientation' => 'portrait'],
            ], fn (array $segment): bool => str_contains($body, $segment['show'])));
            $only = array_column($segments, 'show');
        }

        // Rendered in the background and kept until the content changes (BackgroundReportPdf).
        return app(BackgroundReportPdf::class)->respond(
            $request,
            "k3-pengusahaan-{$unit->id}-{$year}-{$month}",
            [$kind, $styles, $body, BackgroundReportPdf::attachmentsSignature(ReportModule::K3Pengusahaan, $unit->id, $month, $year)],
            static fn (): string => app(ReportAttachmentMerger::class)->append(
                $merger->render($styles, $body, $segments, $only, self::FOOTER),
                ReportModule::K3Pengusahaan, $unit->id, $month, $year,
            ),
            'Laporan-Pengusahaan-K3-'.$unit->id.'-'.$month.'-'.$year.'.pdf',
            draftWatermark: $this->isReportDraft(ReportModule::K3Pengusahaan, $unit->id, $month, $year),
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::K3PengusahaanWrite), 403);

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
        $this->ensureReportEditable(ReportModule::K3Pengusahaan, $unit, $month, $year);

        $data = UlReportScope::run($unit, fn (): array => $this->builder->buildPengusahaan($unit, $month, $year));

        $record = K3DocumentRecord::query()->firstOrNew([
            'unit_id' => $unit->id, 'type' => 'pengusahaan', 'month' => $month, 'year' => $year,
        ]);
        if (! $record->exists) {
            $record->created_by = $user->id;
        }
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
            "Menyimpan Laporan K3 {$unit->name} periode {$month}/{$year}",
            $record,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Laporan K3 berhasil disimpan.']);

        return back();
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::K3PengusahaanWrite), 403);

        [$unit, , $month, $year] = $this->ulTarget($request);
        $this->ensureReportEditable(ReportModule::K3Pengusahaan, $unit, $month, $year);

        [$data, $html, $grid] = UlReportScope::run($unit, function () use ($month, $unit, $year): array {
            $data = $this->builder->buildPengusahaan($unit, $month, $year);

            return [$data, $this->builder->pengusahaanBodyHtml($data), $this->gridBuilder->buildPengusahaan($data)];
        });

        $record = K3DocumentRecord::query()->firstOrNew([
            'unit_id' => $unit->id, 'type' => 'pengusahaan', 'month' => $month, 'year' => $year,
        ]);
        if (! $record->exists) {
            $record->created_by = $user->id;
        }
        $record->document_number = $data['document']['number'] ?? 'FMKD-314-10.3.3';
        $record->format = 'html';
        $record->content_version = self::BODY_VERSION;
        $record->content_html = $html;
        $record->content_grid = $grid;
        $record->snapshot = $data['report'];
        $record->save();

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Memuat ulang Laporan K3 {$unit->name} periode {$month}/{$year}",
            $record,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen Laporan K3 dimuat ulang dari data terbaru.']);

        return back();
    }

    private function existingRecord(int $unitId, int $month, int $year): ?K3DocumentRecord
    {
        return K3DocumentRecord::query()
            ->where('unit_id', $unitId)->where('type', 'pengusahaan')
            ->where('month', $month)->where('year', $year)
            ->first();
    }

    private function currentRecord(int $unitId, int $month, int $year): ?K3DocumentRecord
    {
        $record = $this->existingRecord($unitId, $month, $year);

        return $record !== null && (int) $record->content_version === self::BODY_VERSION ? $record : null;
    }
}
