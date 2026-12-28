<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityEvent;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Master\UnitMasterImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super Admin-only tool to download an official multi-sheet Excel template
 * per generating unit (Pegawai, Tangki BBM, Jenis Pelumas, kWh Meter),
 * preview uploaded sheets, and import them with merge/replace confirmation.
 */
class MasterImportController extends Controller
{
    public function __construct(
        private readonly UnitMasterImportService $importService,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isSuperAdmin() ?? false, 403);

        $units = Unit::query()
            ->visibleTo($request->user())
            ->with('serviceUnit:id,name')
            ->orderBy('name')
            ->get(['id', 'service_unit_id', 'code', 'name', 'is_active'])
            ->map(fn (Unit $unit): array => [
                'id' => $unit->id,
                'code' => $unit->code,
                'name' => $unit->name,
                'service_unit' => $unit->serviceUnit?->name,
                'is_active' => $unit->is_active,
            ])
            ->all();

        return Inertia::render('admin/master-import/index', [
            'units' => $units,
            'references' => $this->importService->referenceOptions(),
        ]);
    }

    public function unitData(Request $request, Unit $unit): JsonResponse
    {
        abort_unless($request->user()?->isSuperAdmin() ?? false, 403);

        return response()->json($this->importService->unitSnapshot($unit));
    }

    public function preview(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isSuperAdmin() ?? false, 403);

        $validated = $request->validate($this->sheetPayloadRules());
        $unit = Unit::query()->findOrFail((int) $validated['unit_id']);

        return response()->json($this->importService->preview($unit, $validated['sheets']));
    }

    public function execute(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isSuperAdmin() ?? false, 403);

        $validated = $request->validate([
            ...$this->sheetPayloadRules(),
            'mode' => ['required', 'string', Rule::in([UnitMasterImportService::MODE_MERGE, UnitMasterImportService::MODE_REPLACE])],
        ]);

        $unit = Unit::query()->findOrFail((int) $validated['unit_id']);
        $mode = (string) $validated['mode'];
        $result = $this->importService->execute($unit, $validated['sheets'], $mode);

        $modeLabel = $mode === UnitMasterImportService::MODE_REPLACE
            ? 'Hapus & Ganti'
            : 'Tambah / Perbarui';

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Mengimpor master data Excel ({$modeLabel}) untuk unit {$unit->name}",
            subject: $unit,
            properties: [
                'mode' => $mode,
                'results' => $result['results'],
            ],
            unit: $unit->id,
        );

        return response()->json($result);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function sheetPayloadRules(): array
    {
        return [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'sheets' => ['required', 'array'],
            'sheets.pegawai' => ['nullable', 'array'],
            'sheets.pegawai.*' => ['array'],
            'sheets.tangki_bbm' => ['nullable', 'array'],
            'sheets.tangki_bbm.*' => ['array'],
            'sheets.pelumas' => ['nullable', 'array'],
            'sheets.pelumas.*' => ['array'],
            'sheets.kwh_meter' => ['nullable', 'array'],
            'sheets.kwh_meter.*' => ['array'],
        ];
    }
}
