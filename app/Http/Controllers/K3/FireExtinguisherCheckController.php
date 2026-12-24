<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\FireExtinguisher;
use App\Models\FireExtinguisherCheck;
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
 * Periodic APAR/APAB condition checks (modul K3). One row per active
 * extinguisher of the unit, with condition fields for the unit/month; upserted
 * per tube. The page is also where the APAR list is kept (Master K3 menu
 * removed, user 2026-12-05): RFID / Lokasi / Merek (user, 2026-12-24) / Jenis /
 * Berat (user, 2026-12-25) are edited in the table, a new row adds a tube, and
 * a removed row takes the tube off the list (`is_active` = false) and drops
 * only this period's check — the checks of other months stay for the reports.
 */
class FireExtinguisherCheckController extends Controller
{
    /** Jenis APAR offered by the page, next to the ones already in the master. */
    public const JENIS = ['Powder', 'Dry Chemical', 'CO2', 'Foam', 'Gas Cair', 'AF 11', 'AF 31'];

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

        $extinguishers = FireExtinguisher::query()
            ->where('unit_id', $unit->id)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('location')->get();

        $stored = FireExtinguisherCheck::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->get()->keyBy('fire_extinguisher_id');

        $rows = $extinguishers->map(function (FireExtinguisher $ext) use ($stored): array {
            $check = $stored->get($ext->id);

            return [
                'extinguisher_id' => $ext->id,
                'label' => trim(($ext->rfid ? $ext->rfid.' · ' : '').($ext->location ?? '')),
                'rfid' => $ext->rfid,
                'location' => $ext->location,
                'merk' => $ext->merk,
                'jenis' => $ext->jenis,
                'berat_kg' => $ext->berat_kg !== null ? (string) (float) $ext->berat_kg : null,
                'tgl_periksa' => $check?->tgl_periksa?->format('Y-m-d'),
                'kondisi_tabung' => $check?->kondisi_tabung,
                'kondisi_nozzle' => $check?->kondisi_nozzle,
                'indikator_tekanan' => $check?->indikator_tekanan,
                'kondisi_pin_segel' => $check?->kondisi_pin_segel,
                'exp_date' => $check?->exp_date?->format('Y-m-d'),
                'keterangan' => $check?->keterangan,
            ];
        })->all();

        return Inertia::render('k3/input/apar-check/index', [
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'rows' => $rows,
            'options' => [
                'units' => $units->all(),
                'years' => range($year - 3, $year + 1),
                'jenis' => collect(self::JENIS)->merge($extinguishers->pluck('jenis')->filter()->map(fn ($j): string => trim((string) $j)))->unique()->values()->all(),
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
            'rows' => ['array'],
            'rows.*.extinguisher_id' => ['nullable', 'integer', Rule::exists('fire_extinguishers', 'id')->where('unit_id', $unit->id)],
            'rows.*.rfid' => ['sometimes', 'nullable', 'string', 'max:100'],
            'rows.*.location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'rows.*.merk' => ['sometimes', 'nullable', 'string', 'max:100'],
            'rows.*.jenis' => ['sometimes', 'nullable', 'string', 'max:100'],
            'rows.*.berat_kg' => ['sometimes', 'nullable', 'numeric', 'between:0,9999'],
            'removed' => ['sometimes', 'array'],
            'removed.*' => ['integer', Rule::exists('fire_extinguishers', 'id')->where('unit_id', $unit->id)],
            'rows.*.tgl_periksa' => ['nullable', 'date'],
            'rows.*.kondisi_tabung' => ['nullable', 'string', 'max:255'],
            'rows.*.kondisi_nozzle' => ['nullable', 'string', 'max:255'],
            'rows.*.indikator_tekanan' => ['nullable', 'string', 'max:255'],
            'rows.*.kondisi_pin_segel' => ['nullable', 'string', 'max:255'],
            'rows.*.exp_date' => ['nullable', 'date'],
            'rows.*.keterangan' => ['nullable', 'string', 'max:255'],
        ], attributes: ['rows.*.berat_kg' => 'berat (kg)']);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];

        DB::transaction(function () use ($validated, $unit, $month, $year, $user): void {
            $clean = fn (mixed $v): ?string => $v !== null && trim((string) $v) !== '' ? trim((string) $v) : null;

            // Hapus: off the list from now on; checks of other months are kept.
            $removed = array_map('intval', $validated['removed'] ?? []);
            if ($removed !== []) {
                FireExtinguisher::query()->where('unit_id', $unit->id)->whereIn('id', $removed)->update(['is_active' => false]);
                FireExtinguisherCheck::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
                    ->whereIn('fire_extinguisher_id', $removed)->delete();
            }

            $nextSort = (int) FireExtinguisher::query()->where('unit_id', $unit->id)->max('sort_order');

            foreach ($validated['rows'] ?? [] as $row) {
                $id = isset($row['extinguisher_id']) ? (int) $row['extinguisher_id'] : null;

                if ($id !== null && in_array($id, $removed, true)) {
                    continue;
                }

                // The tube's identity lives on the list itself (edited in the table).
                $identity = array_map($clean, array_intersect_key($row, array_flip(['rfid', 'location', 'merk', 'jenis', 'berat_kg'])));

                if ($id === null) {
                    if (($identity['rfid'] ?? null) === null && ($identity['location'] ?? null) === null) {
                        continue;
                    }

                    $id = FireExtinguisher::query()->create([
                        'unit_id' => $unit->id,
                        ...$identity,
                        'sort_order' => ++$nextSort,
                        'is_active' => true,
                    ])->id;
                } elseif ($identity !== []) {
                    FireExtinguisher::query()->where('unit_id', $unit->id)->whereKey($id)->update($identity);
                }

                $row['extinguisher_id'] = $id;

                $attrs = [
                    'tgl_periksa' => $clean($row['tgl_periksa'] ?? null),
                    'kondisi_tabung' => $clean($row['kondisi_tabung'] ?? null),
                    'kondisi_nozzle' => $clean($row['kondisi_nozzle'] ?? null),
                    'indikator_tekanan' => $clean($row['indikator_tekanan'] ?? null),
                    'kondisi_pin_segel' => $clean($row['kondisi_pin_segel'] ?? null),
                    'exp_date' => $clean($row['exp_date'] ?? null),
                    'keterangan' => $clean($row['keterangan'] ?? null),
                ];
                $key = ['unit_id' => $unit->id, 'fire_extinguisher_id' => (int) $row['extinguisher_id'], 'year' => $year, 'month' => $month];

                if (collect($attrs)->every(fn (?string $v): bool => $v === null)) {
                    FireExtinguisherCheck::query()->where($key)->delete();

                    continue;
                }

                FireExtinguisherCheck::query()->updateOrCreate($key, [...$attrs, 'input_by' => $user->id]);
            }
        });

        // Pengusahaan K3 follows the Laporan Project K3 (user, 2026-12-11).
        app(PengusahaanProjectSync::class)->afterInputSaved('apar-check', $unit, $year, $month);

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan inspeksi APAR/APAB {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inspeksi APAR disimpan.']);

        return back();
    }
}
