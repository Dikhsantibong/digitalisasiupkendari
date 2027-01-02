<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\EvidenceInput;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicMediaController;
use App\Models\K3CctvList;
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

class CctvListController extends Controller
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

        $rows = K3CctvList::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('id')->get();

        return Inertia::render('k3/input/cctv/index', [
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
            'rows.*.tanggal' => ['nullable', 'date'],
            'rows.*.no_cctv' => ['nullable', 'string', 'max:255'],
            'rows.*.titik_lokasi' => ['nullable', 'string', 'max:500'],
            'rows.*.status' => ['nullable', 'string', 'in:on,off,rusak'],
            'rows.*.foto_terpasang' => ['nullable', 'string', 'max:1000'],
            'rows.*.foto_tampilan' => ['nullable', 'string', 'max:1000'],
            'rows.*.keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];

        // Every CCTV needs its foto terpasang, and its foto tampilan while it is on (user, 2026-12-28).
        $saved = K3CctvList::query()->where('unit_id', $unit->id)->whereIn('id', array_filter(array_column($validated['rows'] ?? [], 'id')))->get()->keyBy('id');
        $evidence = new RequiredEvidence(EvidenceInput::K3CctvTerpasang);
        foreach ($validated['rows'] ?? [] as $index => $row) {
            if (blank($row['no_cctv'] ?? null) && blank($row['titik_lokasi'] ?? null) && blank($row['tanggal'] ?? null)) {
                continue;
            }
            $old = $saved->get((int) ($row['id'] ?? 0));
            $name = 'baris '.($index + 1).(filled($row['no_cctv'] ?? null) ? " ({$row['no_cctv']})" : '');
            $evidence->photo("rows.{$index}.foto_terpasang", "foto terpasang {$name}", filled($row['foto_terpasang'] ?? null), $old !== null && blank($old->foto_terpasang));
            if (($row['status'] ?? 'on') === 'on') {
                $evidence->photo("rows.{$index}.foto_tampilan", "foto tampilan {$name}", filled($row['foto_tampilan'] ?? null), $old?->status === 'on' && blank($old->foto_tampilan), EvidenceInput::K3CctvTampilan);
            }
        }
        $evidence->validate();

        DB::transaction(function () use ($validated, $unit, $month, $year, $user): void {
            $existingIds = [];
            foreach ($validated['rows'] ?? [] as $index => $row) {
                $attributes = [
                    'no_urut' => $index + 1,
                    'tanggal' => ! empty($row['tanggal']) ? Carbon::parse($row['tanggal'])->toDateString() : null,
                    'no_cctv' => $row['no_cctv'] ?? null,
                    'titik_lokasi' => $row['titik_lokasi'] ?? null,
                    'status' => $row['status'] ?? 'on',
                    'foto_terpasang' => $row['foto_terpasang'] ?? null,
                    'foto_tampilan' => $row['foto_tampilan'] ?? null,
                    'keterangan' => $row['keterangan'] ?? null,
                    'sort_order' => $index,
                    'input_by' => $user->id,
                ];

                if (! empty($row['id'])) {
                    $record = K3CctvList::query()->where('id', $row['id'])->where('unit_id', $unit->id)->first();
                    if ($record) {
                        $record->update($attributes);
                        $existingIds[] = $record->id;

                        continue;
                    }
                }

                $existingIds[] = K3CctvList::create([...$attributes, 'unit_id' => $unit->id, 'year' => $year, 'month' => $month])->id;
            }

            K3CctvList::query()
                ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
                ->when($existingIds !== [], fn ($q) => $q->whereNotIn('id', $existingIds))
                ->delete();
        });

        // Pengusahaan K3 follows the Laporan Project K3 (user, 2026-12-11).
        app(PengusahaanProjectSync::class)->afterInputSaved('cctv', $unit, $year, $month);

        $this->activityLogger->log(ActivityEvent::Updated, "Menyimpan Daftar CCTV {$unit->name} {$month}/{$year}", $unit, unit: $unit->id);

        return back()->with('toast', ['type' => 'success', 'message' => 'Daftar CCTV berhasil disimpan.']);
    }

    /**
     * Uploads one photo of the Daftar CCTV (user, 2026-12-03: photos are uploaded,
     * not typed as links). Returns the public media URL stored in the row.
     */
    public function upload(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::K3InputWrite), 403);

        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $path = $request->file('file')->store('k3/cctv', 'public');

        return response()->json(['url' => PublicMediaController::url($path), 'path' => $path]);
    }
}
