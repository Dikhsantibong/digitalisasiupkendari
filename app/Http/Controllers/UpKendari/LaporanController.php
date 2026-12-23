<?php

namespace App\Http\Controllers\UpKendari;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\DefersReportDocument;
use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pdm\DocumentController;
use App\Models\Unit;
use App\Models\UpKendariDocumentRecord;
use App\Models\UpKendariFormulirRecord;
use App\Services\ActivityLogger;
use App\Services\Operasi\DocumentGridBuilder;
use App\Services\Operator\PresenceRecorder;
use App\Services\Reports\BackgroundReportPdf;
use App\Services\Reports\FragmentGridBuilder;
use App\Services\Reports\OrientationPdfMerger;
use App\Services\Reports\ReportAttachmentMerger;
use App\Services\UpKendari\LaporanBuilder;
use App\Services\UpKendari\ProjectSheets;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Laporan CBM, PDM & Maturity Level UPDK Kendari per semester (user,
 * 2026-12-24): filled in from the Jadwal, Formulir and Input Project, edited as
 * text, saved, and exported to PDF from exactly that content. Mirrors
 * {@see DocumentController}, without the approval
 * workflow: the user's format has no pengesahan, so there is no draft either.
 */
class LaporanController extends Controller
{
    use DefersReportDocument;
    use EmbedsReportLogo;

    /**
     * Current report-body template version. Bump when the layout changes so
     * documents saved against an older layout re-render from the new template.
     */
    private const BODY_VERSION = 1;

    private const FOOTER = 'PLN NUSANTARA POWER UPDK KENDARI - LAPORAN CBM, PDM & MATURITY LEVEL';

    public function __construct(
        private readonly LaporanBuilder $builder,
        private readonly FragmentGridBuilder $gridBuilder,
        private readonly DocumentGridBuilder $grids,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $this->authorizeView($request);
        [$semester, $year] = $this->target($request);

        $current = Carbon::now(PresenceRecorder::TIMEZONE)->year;
        $years = UpKendariFormulirRecord::query()->pluck('measured_at')->map(fn (CarbonInterface $date): int => $date->year)
            ->merge(range($current - 1, $current + 1))->push($year)
            ->unique()->sort()->values()->all();

        return Inertia::render('up-kendari/laporan/index', [
            'filters' => ['semester' => $semester, 'year' => $year],
            'options' => ['years' => $years],
            'contents' => $this->builder->contents($semester, $year),
            'has_saved' => $this->currentRecord($semester, $year) !== null,
        ]);
    }

    public function edit(Request $request): InertiaResponse
    {
        $this->authorizeView($request);
        [$semester, $year] = $this->target($request);
        $record = $this->currentRecord($semester, $year);

        return Inertia::render('up-kendari/laporan/document', [
            'filters' => ['semester' => $semester, 'year' => $year],
            'period_label' => LaporanBuilder::periodLabel($semester, $year),
            // The document body is built from every input of the semester: loaded right after the page opens.
            ...$this->deferredDocument(function () use ($record, $semester, $year): array {
                $data = $this->builder->build($semester, $year);

                return [
                    'document_number' => $data['document']['number'],
                    'content' => $record->content_html ?? $this->builder->bodyHtml($data),
                    'content_styles' => $this->builder->contentStyles($data),
                    'letterhead' => $this->builder->letterhead($data),
                    'grid' => $record->content_grid ?? $this->gridBuilder->build($this->gridData($data)),
                ];
            }),
            'format' => $record->format ?? 'html',
            'has_saved' => $record !== null,
            'pdf_url' => route('up-kendari.laporan.document.pdf', ['semester' => $semester, 'year' => $year]),
            'can_write' => $request->user()->hasPermissionTo(PermissionName::UpKendariLaporanWrite),
        ]);
    }

    public function pdf(Request $request, OrientationPdfMerger $merger): Response
    {
        $this->authorizeView($request);
        [$semester, $year] = $this->target($request);

        $data = $this->builder->build($semester, $year);
        $record = $this->currentRecord($semester, $year);
        $styles = $this->builder->contentStyles($data);
        $isGrid = $record !== null && $record->format === 'grid' && ! empty($record->content_grid);
        $body = $this->embedAssets($isGrid
            ? $this->builder->letterhead($data).$this->grids->gridToHtml($record->content_grid)
            : $this->builder->embedPhotos($record->content_html ?? $this->builder->bodyHtml($data)));

        // The PDF files of the Lampiran follow the last page.
        $attachments = $this->builder->attachments($semester, $year);
        $periodLabel = LaporanBuilder::periodLabel($semester, $year);

        // Rendered in the background and kept until the content changes (BackgroundReportPdf).
        return app(BackgroundReportPdf::class)->respond(
            $request,
            "up-kendari-{$year}-{$semester}",
            [$isGrid ? 'grid' : 'text', $styles, $body, $this->builder->attachmentsSignature($attachments)],
            static fn (): string => app(ReportAttachmentMerger::class)->appendPdfs(
                $isGrid
                    ? $merger->render($styles, $body, [['show' => '', 'orientation' => 'landscape']], [], self::FOOTER)
                    : $merger->renderSections($styles, $body, 'pdm-section', 'pdm-landscape', self::FOOTER, unnumberedPages: 1),
                array_map(static fn (array $file): array => [
                    'bytes' => (string) Storage::disk(ProjectSheets::DISK)->get($file['path']),
                    'title' => $file['title'],
                    'originalName' => $file['name'],
                    'scopeLabel' => 'UP Kendari',
                    'periodLabel' => $periodLabel,
                ], $attachments),
            ),
            sprintf('Laporan_CBM_PDM_Maturity_Level_UP_Kendari_Semester_%d_%d.pdf', $semester, $year),
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request);

        $validated = $request->validate([
            'semester' => ['required', 'integer', 'between:1,2'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'format' => ['required', Rule::in(['html', 'grid'])],
            'content_html' => ['required_if:format,html', 'nullable', 'string'],
            'content_grid' => ['required_if:format,grid', 'nullable', 'array'],
        ]);
        [$semester, $year] = [(int) $validated['semester'], (int) $validated['year']];

        $record = $this->recordFor($semester, $year, $request->user()->id);
        $record->format = $validated['format'];
        $record->content_html = $validated['content_html'] ?? $record->content_html;
        $record->content_grid = $validated['content_grid'] ?? $record->content_grid;
        $this->saveRecord($record, ActivityEvent::Created, 'Menyimpan', $this->builder->build($semester, $year));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Laporan CBM, PDM & Maturity Level disimpan.']);

        return back();
    }

    /**
     * Rebuild the saved document from the latest data & template, discarding
     * any manual edits.
     */
    public function regenerate(Request $request): RedirectResponse
    {
        $this->authorizeWrite($request);
        [$semester, $year] = $this->target($request);
        $data = $this->builder->build($semester, $year);

        $record = $this->recordFor($semester, $year, $request->user()->id);
        $record->format = 'html';
        $record->content_html = $this->builder->bodyHtml($data);
        $record->content_grid = null;
        $this->saveRecord($record, ActivityEvent::Updated, 'Memuat ulang', $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen dimuat ulang dari data terbaru.']);

        return back();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveRecord(UpKendariDocumentRecord $record, ActivityEvent $event, string $verb, array $data): void
    {
        $record->document_number = $data['document']['number'];
        $record->content_version = self::BODY_VERSION;
        $record->snapshot = [
            'period' => $data['report']['period'],
            'team' => $data['report']['team'],
            'contents' => $data['outline'],
        ];
        $record->save();

        $this->activityLogger->log($event, "{$verb} Laporan CBM, PDM & Maturity Level UP Kendari ".LaporanBuilder::periodLabel($record->semester, $record->year), $record, unit: $record->unit_id);
    }

    /**
     * The grid holds only the items that have a table.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function gridData(array $data): array
    {
        return [...$data, 'parts' => array_values(array_filter($data['parts'], fn (array $part): bool => $part['body'] !== null))];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function target(Request $request): array
    {
        $now = Carbon::now(PresenceRecorder::TIMEZONE);
        $semester = $request->integer('semester');
        $year = $request->integer('year');

        return [
            in_array($semester, [1, 2], true) ? $semester : ($now->month <= 6 ? 1 : 2),
            $year >= 2000 && $year <= 2100 ? $year : $now->year,
        ];
    }

    private function recordFor(int $semester, int $year, int $userId): UpKendariDocumentRecord
    {
        $owner = Unit::query()->where('code', 'UP-KENDARI')->firstOrFail();
        $record = UpKendariDocumentRecord::query()->firstOrNew(['unit_id' => $owner->id, 'semester' => $semester, 'year' => $year]);
        if (! $record->exists) {
            $record->created_by = $userId;
        }

        return $record;
    }

    /**
     * The saved document only when built from the current template version.
     */
    private function currentRecord(int $semester, int $year): ?UpKendariDocumentRecord
    {
        return UpKendariDocumentRecord::query()->where('semester', $semester)->where('year', $year)
            ->where('content_version', self::BODY_VERSION)->first();
    }

    private function authorizeView(Request $request): void
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::UpKendariLaporanView), 403);
    }

    private function authorizeWrite(Request $request): void
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::UpKendariLaporanWrite), 403);
    }
}
