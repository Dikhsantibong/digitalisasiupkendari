<?php

namespace App\Http\Controllers\UpKendari;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpKendari\ProjectRequest;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\UpKendariProjectRecord;
use App\Services\AccessControl;
use App\Services\ActivityLogger;
use App\Services\Operator\PresenceRecorder;
use App\Services\UpKendari\JadwalSheet;
use App\Services\UpKendari\ProjectSheets;
use App\Support\UpKendariProject;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menu Input Project of UP Kendari (user, 2026-12-24): the hub and, per input
 * ({@see UpKendariProject}), its list and form. One page component per input
 * shows the list, or the form when `record` is given.
 */
class ProjectController extends Controller
{
    private const FILE_DIR = 'up-kendari';

    public function __construct(
        private readonly ProjectSheets $sheets,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeView($request);

        return Inertia::render('up-kendari/project/index');
    }

    public function list(Request $request, string $input): Response
    {
        $this->authorizeView($request);

        [$year, $years] = $this->years($request, $input);
        $titleField = UpKendariProject::INPUTS[$input]['title_field'];
        $records = $this->recordsOf($input, $year);

        return $this->page($request, $input, [
            'records' => $records->map(fn (UpKendariProjectRecord $record): array => [
                'id' => $record->id,
                'title' => (string) ($record->data[$titleField] ?? ''),
                'data' => UpKendariProject::data($input, $record->data),
                'files' => $this->files($record),
                'specs_count' => count(UpKendariProject::specs($record->specs)['items']),
            ])->all(),
            'record' => null,
            'filters' => ['year' => $year],
            'options' => ['years' => $years],
        ]);
    }

    public function create(Request $request, string $input): Response
    {
        $this->authorizeWrite($request);

        $dateField = UpKendariProject::INPUTS[$input]['date_field'];
        $data = $dateField === null ? null : [$dateField => Carbon::now(PresenceRecorder::TIMEZONE)->toDateString()];

        return $this->form($request, $input, new UpKendariProjectRecord(['input' => $input, 'data' => $data ?? []]));
    }

    public function edit(Request $request, string $input, UpKendariProjectRecord $record): Response
    {
        $this->authorizeView($request);
        $this->ensureBelongs($record, $input);

        return $this->form($request, $input, $record);
    }

    public function store(ProjectRequest $request, string $input): RedirectResponse
    {
        $record = new UpKendariProjectRecord([
            'input' => $input,
            'unit_id' => Unit::query()->where('code', 'UP-KENDARI')->firstOrFail()->id,
            'sort_order' => (int) UpKendariProjectRecord::query()->where('input', $input)->max('sort_order') + 1,
        ]);

        return $this->save($request, $record, ActivityEvent::Created);
    }

    public function update(ProjectRequest $request, string $input, UpKendariProjectRecord $record): RedirectResponse
    {
        $this->ensureBelongs($record, $input);

        return $this->save($request, $record, ActivityEvent::Updated);
    }

    public function destroy(Request $request, string $input, UpKendariProjectRecord $record): RedirectResponse
    {
        $this->authorizeWrite($request);
        $this->ensureBelongs($record, $input);

        $label = $this->label($record);
        $record->delete();
        Storage::disk(ProjectSheets::DISK)->delete(array_column($record->files ?? [], 'path'));
        $this->activityLogger->log(ActivityEvent::Deleted, "Menghapus {$label}", unit: $record->unit_id);

        Inertia::flash('toast', ['type' => 'success', 'message' => UpKendariProject::INPUTS[$input]['noun'].' berhasil dihapus.']);

        return to_route('up-kendari.project.input.index', ['input' => $input, ...$this->yearQuery($record)]);
    }

    public function pdf(Request $request, string $input): HttpResponse
    {
        $this->authorizeView($request);

        [$year] = $this->years($request, $input);
        [$view, $data] = $this->sheets->pdfView($input, $this->recordsOf($input, $year));
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', 'landscape');
        $filename = preg_replace('/[^A-Za-z0-9-]+/', '_', UpKendariProject::INPUTS[$input]['title'].' UP Kendari'.($year ? " {$year}" : '')).'.pdf';

        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
    }

    /**
     * A photo, IK or certificate: kept on the private disk, so only shown here.
     */
    public function file(Request $request, string $path): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::UpKendariProjectView) || $user->hasPermissionTo(PermissionName::UpKendariLaporanView), 403);

        $path = self::FILE_DIR.'/'.ltrim($path, '/');
        abort_if(str_contains($path, '..') || str_contains($path, "\0"), 404);
        $disk = Storage::disk(ProjectSheets::DISK);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function fileUrl(string $path): string
    {
        return route('up-kendari.files', ['path' => substr($path, strlen(self::FILE_DIR) + 1)], absolute: false);
    }

    private function save(ProjectRequest $request, UpKendariProjectRecord $record, ActivityEvent $event): RedirectResponse
    {
        $disk = Storage::disk(ProjectSheets::DISK);
        $before = array_column($record->files ?? [], 'path');
        $kept = $request->keptFiles();
        $added = [];

        try {
            foreach ($request->newFiles() as $file) {
                $added[] = [
                    'path' => (string) $file->store(self::FILE_DIR.'/'.$record->input, ProjectSheets::DISK),
                    'name' => $this->fileName($file),
                ];
            }

            $record->fill([...$request->record(), 'files' => [...$kept, ...$added], 'input_by' => $request->user()->id])->save();
        } catch (\Throwable $e) {
            $disk->delete(array_column($added, 'path'));

            throw $e;
        }

        $disk->delete(array_values(array_diff($before, array_column($kept, 'path'))));
        $this->activityLogger->log($event, "Menyimpan {$this->label($record)}", $record, unit: $record->unit_id);

        Inertia::flash('toast', ['type' => 'success', 'message' => $this->label($record).' berhasil disimpan.']);

        return to_route('up-kendari.project.input.index', ['input' => $record->input, ...$this->yearQuery($record)]);
    }

    private function fileName(UploadedFile $file): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x1F<>:"\/\\\\|?*]+/u', ' ', $file->getClientOriginalName())), 0, 150);
    }

    private function label(UpKendariProjectRecord $record): string
    {
        $definition = UpKendariProject::INPUTS[$record->input];

        return "{$definition['title']}: ".($record->data[$definition['title_field']] ?? '');
    }

    /**
     * @return array{year?: int}
     */
    private function yearQuery(UpKendariProjectRecord $record): array
    {
        return $record->dated_at === null ? [] : ['year' => $record->dated_at->year];
    }

    /**
     * The year shown and those to pick from; null for an input without dates.
     *
     * @return array{0: int|null, 1: list<int>}
     */
    private function years(Request $request, string $input): array
    {
        if (UpKendariProject::INPUTS[$input]['date_field'] === null) {
            return [null, []];
        }

        $current = Carbon::now(PresenceRecorder::TIMEZONE)->year;
        $year = $request->integer('year');
        $year = $year >= 2000 && $year <= 2100 ? $year : $current;
        $years = UpKendariProjectRecord::query()->where('input', $input)->whereNotNull('dated_at')->pluck('dated_at')
            ->map(fn (CarbonInterface $date): int => $date->year)
            ->merge([$current, $year])->unique()->sortDesc()->values()->all();

        return [$year, $years];
    }

    /**
     * @return Collection<int, UpKendariProjectRecord>
     */
    private function recordsOf(string $input, ?int $year): Collection
    {
        return $year === null
            ? $this->sheets->records($input)
            : $this->sheets->records($input, Carbon::create($year, 1, 1), Carbon::create($year, 12, 31));
    }

    private function form(Request $request, string $input, UpKendariProjectRecord $record): Response
    {
        return $this->page($request, $input, [
            'record' => [
                'id' => $record->id,
                'data' => UpKendariProject::data($input, $record->data),
                'specs' => UpKendariProject::specs($record->specs),
                'files' => $this->files($record),
            ],
        ]);
    }

    /**
     * @return list<array{path: string, name: string, url: string, pdf: bool}>
     */
    private function files(UpKendariProjectRecord $record): array
    {
        return array_map(fn (array $file): array => [
            ...$file,
            'url' => self::fileUrl($file['path']),
            'pdf' => ProjectSheets::isPdf($file['path']),
        ], $record->files ?? []);
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function page(Request $request, string $input, array $props): Response
    {
        $definition = UpKendariProject::INPUTS[$input];

        return Inertia::render("up-kendari/project/{$input}/index", [
            'project' => [
                'key' => $input,
                ...$definition,
                'heading' => [UpKendariProject::HEADING, $definition['heading']],
                'fields' => array_map(fn (array $field): array => [
                    ...$field,
                    ...is_string($field['options'] ?? null) ? ['options' => $this->options($field['options'])] : [],
                ], $definition['fields']),
            ],
            'can_write' => $request->user()->hasPermissionTo(PermissionName::UpKendariProjectWrite),
            'limits' => [
                'files' => ProjectRequest::MAX_FILES,
                'file_kb' => ProjectRequest::maxKilobytes(),
                'request_kb' => intdiv(ini_parse_quantity((string) ini_get('post_max_size')), 1024),
            ],
            ...$props,
        ]);
    }

    /**
     * The names behind a list of the definition: UP Kendari, the Unit Layanan
     * and the pembangkit of the master, or the equipment of the Data Teknis.
     *
     * @return list<string>
     */
    private function options(string $list): array
    {
        if ($list === 'peralatan') {
            return $this->sheets->records('data-teknis')->map(fn (UpKendariProjectRecord $record): string => (string) ($record->data['nama'] ?? ''))
                ->filter()->unique()->values()->all();
        }

        return Unit::query()->where('code', 'UP-KENDARI')->pluck('name')
            ->merge(ServiceUnit::query()->where('is_active', true)->whereNotIn('id', app(AccessControl::class)->closedServiceUnitIds())->orderBy('name')->pluck('name'))
            ->merge(app(JadwalSheet::class)->sites()->pluck('name'))
            ->unique()->values()->all();
    }

    private function ensureBelongs(UpKendariProjectRecord $record, string $input): void
    {
        abort_unless($record->input === $input, 404);
    }

    private function authorizeView(Request $request): void
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::UpKendariProjectView), 403);
    }

    private function authorizeWrite(Request $request): void
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::UpKendariProjectWrite), 403);
    }
}
