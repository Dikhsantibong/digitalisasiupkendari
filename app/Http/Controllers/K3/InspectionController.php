<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Inspection;
use App\Models\InspectionChecklist;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\K3\InspectionText;
use App\Services\K3\PengusahaanProjectSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The generic inspection-checklist engine (modul K3). One session per
 * unit/month/form_code, its rows seeded from the form's checklist master
 * (inspection_checklists) and merged with any stored results. Backs every
 * uniform checklist form (tempat kerja, rambu K3, fire alarm, …).
 *
 * The page is also where the checklist items are kept (Master K3 menu removed,
 * user 2026-12-05): item texts are edited in the table, a new row adds an item
 * to the form, and a removed row takes it off the list (`is_active` = false) —
 * results of other months keep their item text for the reports.
 */
class InspectionController extends Controller
{
    /** Forms offered even before they have items, so a list can be started here. */
    private const DEFAULT_FORM_CODES = ['tempat-kerja', 'isi-p3k'];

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

        $formCodes = InspectionChecklist::query()
            ->where('unit_id', $unit->id)->where('is_active', true)
            ->orderBy('form_code')->distinct()->pluck('form_code')->all();
        $formCodes = array_values(array_unique([...$formCodes, ...self::DEFAULT_FORM_CODES]));

        $formCode = (string) ($request->query('form_code') ?: ($formCodes[0] ?? ''));

        $items = InspectionChecklist::query()
            ->where('unit_id', $unit->id)->where('form_code', $formCode)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        $inspection = Inspection::query()
            ->with('results')
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->where('form_code', $formCode)
            ->first();

        $stored = $inspection?->results->keyBy('item_ref') ?? collect();

        $rows = $items->map(function (InspectionChecklist $item) use ($stored): array {
            $result = $stored->get($item->item_text);

            return [
                'item_id' => $item->id,
                'item_ref' => $item->item_text,
                'kondisi' => $result?->kondisi,
                'tindak_lanjut' => $result?->tindak_lanjut,
                'nilai' => InspectionText::readable($result?->nilai),
                'catatan' => $result?->catatan,
            ];
        })->all();

        return Inertia::render('k3/input/inspection/index', [
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year, 'form_code' => $formCode],
            'header' => [
                'inspection_date' => $inspection?->inspection_date?->format('Y-m-d'),
                'inspector_team' => InspectionText::readable($inspection?->inspector_team),
                'ketua_tim' => $inspection?->ketua_tim,
                'keterangan' => $inspection?->keterangan,
            ],
            'rows' => $rows,
            'options' => [
                'units' => $units->all(),
                'years' => range($year - 3, $year + 1),
                'form_codes' => $formCodes,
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
            'form_code' => ['required', 'string', 'max:255'],
            'header' => ['array'],
            'header.inspection_date' => ['nullable', 'date'],
            'header.inspector_team' => ['nullable', 'string', 'max:255'],
            'header.ketua_tim' => ['nullable', 'string', 'max:255'],
            'header.keterangan' => ['nullable', 'string', 'max:255'],
            'rows' => ['array'],
            'rows.*.item_id' => ['nullable', 'integer', Rule::exists('inspection_checklists', 'id')->where('unit_id', $unit->id)],
            'rows.*.item_ref' => ['nullable', 'string', 'max:255'],
            'removed' => ['sometimes', 'array'],
            'removed.*' => ['integer', Rule::exists('inspection_checklists', 'id')->where('unit_id', $unit->id)],
            'rows.*.kondisi' => ['nullable', 'string', 'max:255'],
            'rows.*.tindak_lanjut' => ['nullable', 'string', 'max:255'],
            'rows.*.nilai' => ['nullable', 'string', 'max:255'],
            'rows.*.catatan' => ['nullable', 'string', 'max:255'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $header = $validated['header'] ?? [];

        DB::transaction(function () use ($validated, $unit, $month, $year, $header, $user): void {
            $inspection = Inspection::query()->updateOrCreate(
                ['unit_id' => $unit->id, 'year' => $year, 'month' => $month, 'form_code' => $validated['form_code']],
                [
                    'inspection_date' => $header['inspection_date'] ?? null,
                    'inspector_team' => $header['inspector_team'] ?? null,
                    'ketua_tim' => $header['ketua_tim'] ?? null,
                    'keterangan' => $header['keterangan'] ?? null,
                    'input_by' => $user->id,
                ],
            );

            $clean = fn (mixed $v): ?string => $v !== null && trim((string) $v) !== '' ? trim((string) $v) : null;

            // Hapus: off the list from now on; other months keep their results.
            $removed = array_map('intval', $validated['removed'] ?? []);
            if ($removed !== []) {
                InspectionChecklist::query()->where('unit_id', $unit->id)->whereIn('id', $removed)->update(['is_active' => false]);
            }

            $nextSort = (int) InspectionChecklist::query()->where('unit_id', $unit->id)
                ->where('form_code', $validated['form_code'])->max('sort_order');

            $inspection->results()->delete();
            foreach ($validated['rows'] ?? [] as $i => $row) {
                $itemId = isset($row['item_id']) ? (int) $row['item_id'] : null;
                $itemText = $clean($row['item_ref'] ?? null);

                if (($itemId !== null && in_array($itemId, $removed, true)) || $itemText === null) {
                    continue;
                }

                // The item text lives on the checklist itself (edited in the table).
                if ($itemId === null) {
                    InspectionChecklist::query()->create([
                        'unit_id' => $unit->id,
                        'form_code' => $validated['form_code'],
                        'item_text' => $itemText,
                        'sort_order' => ++$nextSort,
                        'is_active' => true,
                    ]);
                } else {
                    InspectionChecklist::query()->where('unit_id', $unit->id)->whereKey($itemId)->update(['item_text' => $itemText]);
                }

                $attrs = [
                    'kondisi' => $clean($row['kondisi'] ?? null),
                    'tindak_lanjut' => $clean($row['tindak_lanjut'] ?? null),
                    'nilai' => $clean($row['nilai'] ?? null),
                    'catatan' => $clean($row['catatan'] ?? null),
                ];

                if (collect($attrs)->every(fn (?string $v): bool => $v === null)) {
                    continue;
                }

                $inspection->results()->create([
                    'item_ref' => $itemText,
                    ...$attrs,
                    'sort_order' => $i,
                ]);
            }
        });

        // Pengusahaan K3 follows the Laporan Project K3 (user, 2026-12-11).
        app(PengusahaanProjectSync::class)->afterInputSaved('inspection', $unit, $year, $month);

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan inspeksi {$validated['form_code']} {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Inspeksi disimpan.']);

        return back();
    }
}
