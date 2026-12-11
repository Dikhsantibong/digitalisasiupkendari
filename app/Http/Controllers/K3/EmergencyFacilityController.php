<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\EmergencyEquipment;
use App\Models\EmergencyFacilityCheck;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\K3\PengusahaanProjectSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Emergency-facility readiness checks (modul K3). One row per emergency
 * equipment from the master, for a unit/month and period (monthly or a week
 * 1-4). Readiness % is derived from ready/total on read, never forced when the
 * source is non-numeric. The page is also where the equipment list is kept
 * (Master K3 menu removed, user 2026-12-05): Kelompok / Fasilitas are edited in
 * the table, a new row adds equipment, and a removed row takes it off the list
 * (`is_active` = false) and drops only the shown period's check — the checks of
 * other periods stay for the reports.
 */
class EmergencyFacilityController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::K3InputView), 403);

        $units = Unit::query()->visibleTo($user)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $year = (int) ($request->integer('year') ?: $now->year);
        $week = $request->query('week') === null || $request->query('week') === 'bulanan'
            ? null
            : (int) $request->integer('week');

        $equipments = EmergencyEquipment::query()
            ->where('unit_id', $unit->id)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')->get();

        $stored = EmergencyFacilityCheck::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->where(fn ($q) => $week === null ? $q->whereNull('week') : $q->where('week', $week))
            ->get()->keyBy('emergency_equipment_id');

        $rows = $equipments->map(function (EmergencyEquipment $equipment) use ($stored): array {
            $check = $stored->get($equipment->id);
            $total = (int) ($check?->jml_total ?? 0);
            $ready = (int) ($check?->jml_ready ?? 0);

            return [
                'equipment_id' => $equipment->id,
                'equipment_name' => trim(($equipment->group_name ? $equipment->group_name.' — ' : '').$equipment->name),
                'group_name' => $equipment->group_name,
                'name' => $equipment->name,
                'jml_total' => $check?->jml_total ?? 0,
                'jml_ready' => $check?->jml_ready ?? 0,
                'jml_not_ready' => $check?->jml_not_ready ?? 0,
                'persen_kesiapan' => $total > 0 ? round($ready / $total * 100, 1).'%' : '—',
                'kendala' => $check?->kendala,
                'tindak_lanjut' => $check?->tindak_lanjut,
            ];
        })->all();

        return Inertia::render('k3/input/emergency/index', [
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year, 'week' => $week === null ? 'bulanan' : (string) $week],
            'rows' => $rows,
            'options' => [
                'units' => $units->all(),
                'years' => range($year - 3, $year + 1),
                'weeks' => [
                    ['value' => 'bulanan', 'label' => 'Bulanan'],
                    ['value' => '1', 'label' => 'Minggu 1'],
                    ['value' => '2', 'label' => 'Minggu 2'],
                    ['value' => '3', 'label' => 'Minggu 3'],
                    ['value' => '4', 'label' => 'Minggu 4'],
                ],
            ],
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
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'week' => ['nullable'],
            'rows' => ['array'],
            'rows.*.equipment_id' => ['nullable', 'integer', Rule::exists('emergency_equipments', 'id')->where('unit_id', $unit->id)],
            'rows.*.group_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'rows.*.name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'removed' => ['sometimes', 'array'],
            'removed.*' => ['integer', Rule::exists('emergency_equipments', 'id')->where('unit_id', $unit->id)],
            'rows.*.jml_total' => ['nullable', 'integer', 'min:0'],
            'rows.*.jml_ready' => ['nullable', 'integer', 'min:0'],
            'rows.*.jml_not_ready' => ['nullable', 'integer', 'min:0'],
            'rows.*.kendala' => ['nullable', 'string', 'max:255'],
            'rows.*.tindak_lanjut' => ['nullable', 'string', 'max:255'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $week = ($validated['week'] ?? 'bulanan') === 'bulanan' || $validated['week'] === null
            ? null
            : (int) $validated['week'];

        DB::transaction(function () use ($validated, $unit, $month, $year, $week, $user): void {
            // Hapus: off the list from now on; checks of other periods are kept.
            $removed = array_map('intval', $validated['removed'] ?? []);
            if ($removed !== []) {
                EmergencyEquipment::query()->where('unit_id', $unit->id)->whereIn('id', $removed)->update(['is_active' => false]);
                EmergencyFacilityCheck::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
                    ->where(fn ($q) => $week === null ? $q->whereNull('week') : $q->where('week', $week))
                    ->whereIn('emergency_equipment_id', $removed)->delete();
            }

            $clean = static fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? trim($value) : null;
            $nextSort = (int) EmergencyEquipment::query()->where('unit_id', $unit->id)->max('sort_order');

            foreach ($validated['rows'] ?? [] as $row) {
                $id = isset($row['equipment_id']) ? (int) $row['equipment_id'] : null;

                if ($id !== null && in_array($id, $removed, true)) {
                    continue;
                }

                // The equipment's identity lives on the list itself (edited in the table).
                $identity = array_map($clean, array_intersect_key($row, array_flip(['group_name', 'name'])));

                if ($id === null) {
                    if (($identity['name'] ?? null) === null) {
                        continue;
                    }

                    $id = EmergencyEquipment::query()->create([
                        'unit_id' => $unit->id,
                        ...$identity,
                        'sort_order' => ++$nextSort,
                        'is_active' => true,
                    ])->id;
                } elseif ($identity !== []) {
                    if (array_key_exists('name', $identity) && $identity['name'] === null) {
                        unset($identity['name']);
                    }

                    if ($identity !== []) {
                        EmergencyEquipment::query()->where('unit_id', $unit->id)->whereKey($id)->update($identity);
                    }
                }

                $row['equipment_id'] = $id;

                $jmlTotal = (int) ($row['jml_total'] ?? 0);
                $jmlReady = (int) ($row['jml_ready'] ?? 0);
                $jmlNotReady = (int) ($row['jml_not_ready'] ?? 0);
                $kendala = isset($row['kendala']) && trim((string) $row['kendala']) !== '' ? trim((string) $row['kendala']) : null;
                $tindakLanjut = isset($row['tindak_lanjut']) && trim((string) $row['tindak_lanjut']) !== '' ? trim((string) $row['tindak_lanjut']) : null;
                $key = ['unit_id' => $unit->id, 'emergency_equipment_id' => (int) $row['equipment_id'], 'year' => $year, 'month' => $month, 'week' => $week];

                if ($jmlTotal === 0 && $jmlReady === 0 && $jmlNotReady === 0 && $kendala === null && $tindakLanjut === null) {
                    EmergencyFacilityCheck::query()->where($key)->delete();

                    continue;
                }

                EmergencyFacilityCheck::query()->updateOrCreate(
                    $key,
                    [
                        'jml_total' => $jmlTotal,
                        'jml_ready' => $jmlReady,
                        'jml_not_ready' => $jmlNotReady,
                        'kendala' => $kendala,
                        'tindak_lanjut' => $tindakLanjut,
                        'input_by' => $user->id,
                    ],
                );
            }
        });

        // Pengusahaan K3 follows the Laporan Project K3 (user, 2026-12-11).
        app(PengusahaanProjectSync::class)->afterInputSaved('emergency', $unit, $year, $month);

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan kesiapan fasilitas darurat {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kesiapan fasilitas darurat disimpan.']);

        return back();
    }
}
