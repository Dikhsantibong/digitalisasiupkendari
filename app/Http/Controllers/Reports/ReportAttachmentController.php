<?php

namespace App\Http\Controllers\Reports;

use App\Enums\ActivityEvent;
use App\Enums\ReportModule;
use App\Http\Controllers\Concerns\InteractsWithReportWorkflow;
use App\Http\Controllers\Concerns\ResolvesUlReport;
use App\Http\Controllers\Controller;
use App\Models\ReportAttachment;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Upload, list, reorder, download, and delete supporting attachments (PDF / image)
 * for any Laporan Project or Laporan Divisi (Pengusahaan). Uploaded files are
 * merged automatically onto the end of the main report PDF on export.
 */
class ReportAttachmentController extends Controller
{
    use InteractsWithReportWorkflow;
    use ResolvesUlReport;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): JsonResponse
    {
        $module = $this->validatedModule($request);
        [$unit, $month, $year] = $this->resolveTarget($request, $module, reading: true);
        $this->authorizeView($request, $module, $unit, $month, $year);

        return response()->json($this->payload($request->user(), $module, $unit, $month, $year));
    }

    public function store(Request $request): JsonResponse
    {
        $module = $this->validatedModule($request);
        [$unit, $month, $year] = $this->resolveTarget($request, $module);

        $user = $request->user();
        abort_unless($user->hasPermissionTo($module->writePermission()) && ! $user->isReadOnly(), 403);
        $this->ensureReportEditable($module, $unit, $month, $year);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:20480'],
        ], [
            'files.required' => 'Pilih minimal satu file PDF atau gambar untuk diunggah.',
            'files.*.mimes' => 'Format file harus PDF, JPG, JPEG, PNG, atau WEBP.',
            'files.*.max' => 'Ukuran setiap file maksimal 20 MB.',
        ]);

        $customTitle = isset($validated['title']) ? trim($validated['title']) : '';
        $files = $validated['files'];
        $nextOrder = (int) (ReportAttachment::query()
            ->where('module', $module->value)
            ->where('unit_id', $unit->id)
            ->where('month', $month)
            ->where('year', $year)
            ->max('sort_order') ?? 0) + 1;

        $directory = sprintf('report-attachments/%s/%d/%04d-%02d', $module->value, $unit->id, $year, $month);
        $created = [];

        foreach ($files as $index => $file) {
            $originalName = Str::limit((string) $file->getClientOriginalName(), 250, '');
            $extension = strtolower((string) ($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin'));
            $storedName = Str::uuid()->toString().'.'.$extension;
            $storedPath = $file->storeAs($directory, $storedName, 'local');

            abort_if($storedPath === false, 500, 'Gagal menyimpan file lampiran.');

            $baseTitle = $customTitle !== '' && count($files) === 1
                ? $customTitle
                : pathinfo($originalName, PATHINFO_FILENAME);
            $title = Str::limit(trim($baseTitle) !== '' ? trim($baseTitle) : $originalName, 200, '');

            $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream');
            if ($mime === 'image/jpg') {
                $mime = 'image/jpeg';
            }

            $attachment = ReportAttachment::query()->create([
                'module' => $module->value,
                'unit_id' => $unit->id,
                'year' => $year,
                'month' => $month,
                'title' => $title,
                'original_name' => $originalName,
                'path' => $storedPath,
                'mime_type' => $mime,
                'size_bytes' => (int) ($file->getSize() ?? 0),
                'sort_order' => $nextOrder + $index,
                'uploaded_by' => $user->id,
            ]);

            $created[] = $attachment;
        }

        if ($created !== []) {
            $this->activityLogger->log(
                ActivityEvent::Created,
                sprintf('Mengunggah %d lampiran pendukung pada %s (%s %02d/%d)', count($created), $module->label(), $unit->name, $month, $year),
                $created[0],
                ['count' => count($created), 'module' => $module->value, 'month' => $month, 'year' => $year],
                unit: $unit->id,
            );
        }

        return response()->json($this->payload($user, $module, $unit, $month, $year), 201);
    }

    public function reorder(Request $request): JsonResponse
    {
        $module = $this->validatedModule($request);
        [$unit, $month, $year] = $this->resolveTarget($request, $module);

        $user = $request->user();
        abort_unless($user->hasPermissionTo($module->writePermission()) && ! $user->isReadOnly(), 403);
        $this->ensureReportEditable($module, $unit, $month, $year);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer'],
        ]);

        $existing = ReportAttachment::query()
            ->forReport($module, $unit->id, $month, $year)
            ->get()
            ->keyBy('id');

        $order = 1;
        foreach ($validated['ids'] as $id) {
            $item = $existing->get((int) $id);
            if ($item !== null) {
                $item->update(['sort_order' => $order++]);
                $existing->forget((int) $id);
            }
        }

        foreach ($existing as $remaining) {
            $remaining->update(['sort_order' => $order++]);
        }

        return response()->json($this->payload($user, $module, $unit, $month, $year));
    }

    public function file(Request $request, ReportAttachment $reportAttachment): StreamedResponse
    {
        $module = ReportModule::from($reportAttachment->module);
        $unit = $reportAttachment->unit()->firstOrFail();

        // A signer reads what they sign, also from another unit of the UL.
        if (! $this->reportWorkflows()->isSigner($request->user(), $module, $unit->id, $reportAttachment->month, $reportAttachment->year)) {
            $this->authorizeAttachmentScope($request->user(), $module, $unit);
        }
        $this->authorizeView($request, $module, $unit, $reportAttachment->month, $reportAttachment->year);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($reportAttachment->path), 404, 'File lampiran tidak ditemukan.');

        if ($request->boolean('download')) {
            return $disk->download($reportAttachment->path, $reportAttachment->original_name);
        }

        return $disk->response($reportAttachment->path, $reportAttachment->original_name, [
            'Content-Type' => $reportAttachment->mime_type,
        ]);
    }

    public function destroy(Request $request, ReportAttachment $reportAttachment): JsonResponse
    {
        $module = ReportModule::from($reportAttachment->module);
        $unit = $reportAttachment->unit()->firstOrFail();
        $user = $request->user();

        $this->authorizeAttachmentScope($user, $module, $unit);
        abort_unless($user->hasPermissionTo($module->writePermission()) && ! $user->isReadOnly(), 403);
        $this->ensureReportEditable($module, $unit, $reportAttachment->month, $reportAttachment->year);

        $disk = Storage::disk('local');
        if ($disk->exists($reportAttachment->path)) {
            $disk->delete($reportAttachment->path);
        }

        $month = $reportAttachment->month;
        $year = $reportAttachment->year;
        $title = $reportAttachment->title;

        $reportAttachment->delete();

        $this->activityLogger->log(
            ActivityEvent::Deleted,
            sprintf('Menghapus lampiran "%s" pada %s (%s %02d/%d)', $title, $module->label(), $unit->name, $month, $year),
            $unit,
            ['module' => $module->value, 'month' => $month, 'year' => $year],
            unit: $unit->id,
        );

        return response()->json($this->payload($user, $module, $unit, $month, $year));
    }

    private function validatedModule(Request $request): ReportModule
    {
        $validated = $request->validate([
            'module' => ['required', 'string', Rule::in(array_column(ReportModule::cases(), 'value'))],
        ]);

        return ReportModule::from($validated['module']);
    }

    /**
     * @return array{0: Unit, 1: int, 2: int}
     */
    private function resolveTarget(Request $request, ReportModule $module, bool $reading = false): array
    {
        $validated = $request->validate([
            'unit_id' => [$module->isPengusahaan() ? 'nullable' : 'required', 'integer', 'exists:units,id'],
            'service_unit_id' => ['nullable', 'integer', 'exists:service_units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);

        if ($module->isPengusahaan()) {
            [$unit, , $month, $year] = $this->ulTarget($request);

            return [$unit, $month, $year];
        }

        $unit = Unit::query()->findOrFail((int) $validated['unit_id']);
        abort_unless($request->user()->canAccessUnit($unit) || ($reading && $this->signsRequestedReport($request, $module)), 403);

        return [$unit, (int) $validated['month'], (int) $validated['year']];
    }

    private function authorizeAttachmentScope(User $user, ReportModule $module, Unit $unit): void
    {
        if ($module->isPengusahaan()) {
            $ul = $unit->serviceUnit()->first();
            if ($ul !== null) {
                $units = UlReportScope::units($ul);
                if ($units->contains(fn (Unit $member): bool => $user->canAccessUnit($member))) {
                    return;
                }
            }
        }

        abort_unless($user->canAccessUnit($unit), 403);
    }

    private function authorizeView(Request $request, ReportModule $module, Unit $unit, int $month, int $year): void
    {
        $user = $request->user();
        if (
            $user->hasPermissionTo($module->viewPermission())
            || $user->hasPermissionTo($module->writePermission())
            || $this->reportWorkflows()->isSigner($user, $module, $unit->id, $month, $year)
        ) {
            return;
        }

        abort(403);
    }

    /**
     * @return array{
     *   module: string,
     *   unit_id: int,
     *   month: int,
     *   year: int,
     *   editable: bool,
     *   can_write: bool,
     *   attachments: list<array<string, mixed>>
     * }
     */
    private function payload(User $user, ReportModule $module, Unit $unit, int $month, int $year): array
    {
        $editable = $this->reportWorkflows()->isEditable($module, $unit->id, $month, $year);
        $canWrite = $user->hasPermissionTo($module->writePermission()) && ! $user->isReadOnly() && $editable;

        $items = ReportAttachment::query()
            ->with('uploader:id,name')
            ->forReport($module, $unit->id, $month, $year)
            ->get()
            ->map(fn (ReportAttachment $item): array => [
                'id' => $item->id,
                'title' => $item->title,
                'original_name' => $item->original_name,
                'mime_type' => $item->mime_type,
                'is_pdf' => $item->isPdf(),
                'is_image' => $item->isImage(),
                'size_bytes' => $item->size_bytes,
                'sort_order' => $item->sort_order,
                'uploaded_by_name' => $item->uploader?->name,
                'created_at' => $item->created_at?->toIso8601String(),
                'file_url' => route('report-attachments.file', ['reportAttachment' => $item->id], false),
                'download_url' => route('report-attachments.file', ['reportAttachment' => $item->id, 'download' => 1], false),
            ])
            ->values()
            ->all();

        return [
            'module' => $module->value,
            'unit_id' => $unit->id,
            'month' => $month,
            'year' => $year,
            'editable' => $editable,
            'can_write' => $canWrite,
            'attachments' => $items,
        ];
    }
}
