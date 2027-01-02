<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\EvidenceInput;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicMediaController;
use App\Models\K3HydrantInspection;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\K3\PengusahaanProjectSync;
use App\Support\RequiredEvidence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class HydrantInspectionController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(
            $user->hasPermissionTo(PermissionName::K3InputView) ||
            $user->hasPermissionTo(PermissionName::K3LaporanView),
            403
        );

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = (int) ($request->integer('year') ?: $now->year);

        $rows = K3HydrantInspection::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('id')->get();

        return Inertia::render('k3/input/hydrant/index', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'rows' => $rows,
            'options' => ['units' => $units->all(), 'years' => range($now->year - 3, $now->year + 1)],
            'can_write' => $user->hasPermissionTo(PermissionName::K3InputWrite),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::K3InputWrite), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['array'],
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.lokasi' => ['nullable', 'string', 'max:255'],
            'rows.*.jenis' => ['nullable', 'string', 'max:255'],
            'rows.*.tanggal' => ['nullable', 'date'],
            'rows.*.hose' => ['nullable', 'string', 'max:255'],
            'rows.*.nozzle' => ['nullable', 'string', 'max:255'],
            'rows.*.box' => ['nullable', 'string', 'max:255'],
            'rows.*.tekanan' => ['nullable', 'string', 'max:255'],
            'rows.*.keterangan' => ['nullable', 'string', 'max:500'],
            'rows.*.foto' => ['nullable', 'string', 'max:1000'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];

        // Every inspeksi needs its foto (user, 2026-12-28).
        $saved = K3HydrantInspection::query()->where('unit_id', $unit->id)->whereIn('id', array_filter(array_column($validated['rows'] ?? [], 'id')))->get()->keyBy('id');
        $evidence = new RequiredEvidence(EvidenceInput::K3Hydrant);
        foreach ($validated['rows'] ?? [] as $index => $row) {
            if (collect($row)->only(['lokasi', 'jenis', 'tanggal', 'hose', 'nozzle', 'box', 'tekanan'])->every(fn ($value): bool => blank($value))) {
                continue;
            }
            $old = $saved->get((int) ($row['id'] ?? 0));
            $evidence->photo(
                "rows.{$index}.foto",
                'baris '.($index + 1).(filled($row['lokasi'] ?? null) ? " ({$row['lokasi']})" : ''),
                filled($row['foto'] ?? null),
                $old !== null && blank($old->foto),
            );
        }
        $evidence->validate();

        DB::transaction(function () use ($validated, $unit, $month, $year, $user): void {
            $existingIds = [];
            foreach ($validated['rows'] ?? [] as $index => $row) {
                $attributes = [
                    'no_urut' => $index + 1,
                    'lokasi' => $row['lokasi'] ?? null,
                    'jenis' => $row['jenis'] ?? null,
                    'tanggal' => ! empty($row['tanggal']) ? Carbon::parse($row['tanggal'])->toDateString() : null,
                    'hose' => $row['hose'] ?? null,
                    'nozzle' => $row['nozzle'] ?? null,
                    'box' => $row['box'] ?? null,
                    'tekanan' => $row['tekanan'] ?? null,
                    'keterangan' => $row['keterangan'] ?? null,
                    'foto' => $row['foto'] ?? null,
                    'sort_order' => $index,
                    'input_by' => $user->id,
                ];

                if (! empty($row['id'])) {
                    $record = K3HydrantInspection::query()->where('id', $row['id'])->where('unit_id', $unit->id)->first();
                    if ($record) {
                        $record->update($attributes);
                        $existingIds[] = $record->id;

                        continue;
                    }
                }

                $existingIds[] = K3HydrantInspection::create([...$attributes, 'unit_id' => $unit->id, 'year' => $year, 'month' => $month])->id;
            }

            K3HydrantInspection::query()
                ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
                ->when($existingIds !== [], fn ($q) => $q->whereNotIn('id', $existingIds))
                ->delete();
        });

        // Pengusahaan K3 follows the Laporan Project K3 (user, 2026-12-11).
        app(PengusahaanProjectSync::class)->afterInputSaved('hydrant', $unit, $year, $month);

        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan Inspeksi Hydrant {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        return back()->with('toast', ['type' => 'success', 'message' => 'Inspeksi Hydrant berhasil disimpan.']);
    }

    /**
     * Uploads one photo of the Inspeksi Hydrant. Returns the public media URL
     * stored in the row.
     */
    public function upload(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::K3InputWrite), 403);

        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $path = $request->file('file')->store('k3/hydrant', 'public');

        return response()->json(['url' => PublicMediaController::url($path), 'path' => $path]);
    }
}
