<?php

namespace App\Http\Controllers\ProjectLeader;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Enums\ReportModule;
use App\Http\Controllers\Concerns\DefersReportDocument;
use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Http\Controllers\Concerns\InteractsWithReportWorkflow;
use App\Http\Controllers\Concerns\ResolvesProjectUnit;
use App\Http\Controllers\Controller;
use App\Models\ProjectLeaderDocumentRecord;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Operasi\DocumentGridBuilder;
use App\Services\ProjectLeader\ProjectLeaderDocumentBuilder;
use App\Services\Reports\BackgroundReportPdf;
use App\Services\Reports\FragmentGridBuilder;
use App\Services\Reports\OrientationPdfMerger;
use App\Services\Reports\ReportAttachmentMerger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * The two editable reports of the Project Leader (user, 2026-12-24), opened
 * from Laporan & SLA: the Laporan Koordinator Project and the Laporan
 * Integritas Layanan Publik. Generated from Master Pegawai, the absensi and the
 * Input Project Leader, edited as rich text, saved, and exported to PDF from
 * exactly that edited content. Mirrors {@see \App\Http\Controllers\Pdm\DocumentController}.
 */
class DocumentController extends Controller
{
    use DefersReportDocument;
    use EmbedsReportLogo;
    use InteractsWithReportWorkflow;
    use ResolvesProjectUnit;

    /**
     * Current report-body template version. Bump when the layout changes so
     * documents saved against an older layout re-render from the new template.
     */
    private const BODY_VERSION = 1;

    private const FOOTER = 'PT PLN NUSANTARA POWER UP KENDARI - ';

    public function __construct(
        private readonly ProjectLeaderDocumentBuilder $builder,
        private readonly FragmentGridBuilder $gridBuilder,
        private readonly DocumentGridBuilder $grids,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function edit(Request $request, string $laporan): InertiaResponse
    {
        $user = $request->user();
        $module = ReportModule::from($laporan);
        $this->authorizeReportView($request, $module, PermissionName::ProjectLeaderView, PermissionName::EmployeeUpdate);

        [$unit, $month, $year] = $this->projectTarget($request);
        $record = $this->currentRecord($module, $unit->id, $month, $year);

        $workflow = $this->reportWorkflows()->present($user, $module, $unit, $month, $year);

        return Inertia::render('project-leader/laporan/document', [
            'laporan' => ['key' => $module->value, 'title' => $module->label()],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            // The document body is built from every input of the month: loaded right after the page opens.
            ...$this->deferredDocument(function () use ($module, $month, $record, $unit, $year): array {
                $data = $this->builder->build($module, $unit, $month, $year);

                return [
                    'document_number' => $data['document']['number'],
                    'content' => $record?->content_html !== null
                        ? $this->withCurrentSignatures($record->content_html, $module, $unit, $month, $year)
                        : $this->builder->bodyHtml($data),
                    'content_styles' => $this->builder->contentStyles($data),
                    'letterhead' => $this->builder->letterhead($data),
                    'grid' => $record?->content_grid ?? $this->gridBuilder->build($data),
                ];
            }),
            'format' => $record?->format ?? 'html',
            'has_saved' => $record !== null,
            'pdf_url' => route('project-leader.laporan.pdf', ['laporan' => $module->value, 'unit_id' => $unit->id, 'month' => $month, 'year' => $year]),
            'can_write' => $user->hasPermissionTo(PermissionName::ProjectLeaderWrite) && $workflow['editable'],
            'workflow' => $workflow,
        ]);
    }

    public function pdf(Request $request, OrientationPdfMerger $merger, string $laporan): Response
    {
        $module = ReportModule::from($laporan);
        $this->authorizeReportView($request, $module, PermissionName::ProjectLeaderView, PermissionName::EmployeeUpdate);

        [$unit, $month, $year] = $this->projectTarget($request);
        $data = $this->builder->build($module, $unit, $month, $year);
        $record = $this->currentRecord($module, $unit->id, $month, $year);
        $styles = $this->builder->contentStyles($data);

        $isGrid = $record !== null && $record->format === 'grid' && ! empty($record->content_grid);
        $body = $isGrid
            ? $this->embedAssets($this->builder->letterhead($data).$this->grids->gridToHtml($record->content_grid))
            : $this->embedAssets($record?->content_html !== null
                ? $this->withCurrentSignatures($record->content_html, $module, $unit, $month, $year)
                : $this->builder->bodyHtml($data));

        $footer = self::FOOTER.ProjectLeaderDocumentBuilder::title($module);

        // Rendered in the background and kept until the content changes (BackgroundReportPdf).
        return app(BackgroundReportPdf::class)->respond(
            $request,
            "{$module->value}-{$unit->id}-{$year}-{$month}",
            [$isGrid ? 'grid' : 'text', $styles, $body, BackgroundReportPdf::attachmentsSignature($module, $unit->id, $month, $year)],
            static fn (): string => app(ReportAttachmentMerger::class)->append(
                $isGrid
                    ? $merger->render($styles, $body, [['show' => '', 'orientation' => 'landscape']], [], $footer)
                    : $merger->renderSections($styles, $body, 'pdm-section', 'pdm-landscape', $footer, unnumberedPages: 1),
                $module, $unit->id, $month, $year,
            ),
            sprintf('%s_%s_%02d_%d.pdf', str_replace(' ', '_', $module->label()), str_replace(' ', '_', $unit->name), $month, $year),
            draftWatermark: $this->isReportDraft($module, $unit->id, $month, $year),
        );
    }

    public function store(Request $request, string $laporan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::ProjectLeaderWrite), 403);
        $module = ReportModule::from($laporan);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'format' => ['required', Rule::in(['html', 'grid'])],
            'content_html' => ['required_if:format,html', 'nullable', 'string'],
            'content_grid' => ['required_if:format,grid', 'nullable', 'array'],
        ]);

        $unit = $this->projectUnit($user, (int) $validated['unit_id']);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $this->ensureReportEditable($module, $unit, $month, $year);
        $data = $this->builder->build($module, $unit, $month, $year);

        $record = $this->recordFor($module, $unit, $month, $year, $user->id);
        $record->document_number = $data['document']['number'];
        $record->format = $validated['format'];
        $record->content_version = self::BODY_VERSION;
        if (($validated['content_html'] ?? null) !== null) {
            $record->content_html = $validated['content_html'];
        }
        if (($validated['content_grid'] ?? null) !== null) {
            $record->content_grid = $validated['content_grid'];
        }
        $record->snapshot = $this->snapshot($data);
        $record->save();

        $this->activityLogger->log(ActivityEvent::Created, "Menyimpan {$module->label()} {$unit->name} periode {$month}/{$year}", $record, unit: $unit->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$module->label()} disimpan."]);

        return back();
    }

    /**
     * Rebuild the saved document from the latest data & template, discarding
     * any manual edits.
     */
    public function regenerate(Request $request, string $laporan): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::ProjectLeaderWrite), 403);
        $module = ReportModule::from($laporan);

        [$unit, $month, $year] = $this->projectTarget($request);
        $this->ensureReportEditable($module, $unit, $month, $year);
        $data = $this->builder->build($module, $unit, $month, $year);

        $record = $this->recordFor($module, $unit, $month, $year, $user->id);
        $record->document_number = $data['document']['number'];
        $record->format = 'html';
        $record->content_version = self::BODY_VERSION;
        $record->content_html = $this->builder->bodyHtml($data);
        $record->content_grid = $this->gridBuilder->build($data);
        $record->snapshot = $this->snapshot($data);
        $record->save();

        $this->activityLogger->log(ActivityEvent::Updated, "Memuat ulang {$module->label()} {$unit->name} periode {$month}/{$year}", $record, unit: $unit->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen dimuat ulang dari data terbaru.']);

        return back();
    }

    private function recordFor(ReportModule $module, Unit $unit, int $month, int $year, int $userId): ProjectLeaderDocumentRecord
    {
        $record = ProjectLeaderDocumentRecord::query()->firstOrNew(['unit_id' => $unit->id, 'type' => $module->value, 'month' => $month, 'year' => $year]);
        if (! $record->exists) {
            $record->created_by = $userId;
        }

        return $record;
    }

    /**
     * The saved document only when built from the current template version.
     */
    private function currentRecord(ReportModule $module, int $unitId, int $month, int $year): ?ProjectLeaderDocumentRecord
    {
        $record = ProjectLeaderDocumentRecord::query()->where('unit_id', $unitId)->where('type', $module->value)
            ->where('month', $month)->where('year', $year)->first();

        return $record !== null && $record->content_version === self::BODY_VERSION ? $record : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function snapshot(array $data): array
    {
        return [
            'report' => $data['report'],
            'parts' => array_map(fn (array $part): array => ['key' => $part['key'], 'title' => $part['title'], 'saved' => $part['saved']], $data['parts']),
        ];
    }
}
