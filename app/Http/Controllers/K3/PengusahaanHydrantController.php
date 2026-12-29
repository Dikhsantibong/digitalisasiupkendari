<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\K3PengusahaanHydrant;
use App\Models\K3PengusahaanHydrantItem;
use App\Services\ActivityLogger;
use App\Services\K3\PengusahaanProjectPull;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanHydrantController extends Controller
{
    use AuthorizesFieldInput, ResolvesPengusahaanUl;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::K3PengusahaanView, PermissionName::K3PengusahaanInput), 403);

        [$induk, $options, $ulLabel] = $this->resolvePengusahaanUl($request, $user, forbidForeign: true);

        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = (int) ($request->integer('year') ?: $now->year);

        [$record, $previous] = UlReportScope::run($induk, function () use ($induk, $year, $month): array {
            $record = UlReportScope::first(K3PengusahaanHydrant::query()
                ->with('items')
                ->where('unit_id', $induk->id)
                ->where('year', $year)
                ->where('month', $month)
            );

            $previous = $record === null
                ? UlReportScope::first(K3PengusahaanHydrant::query()
                    ->with('items')
                    ->where('unit_id', $induk->id)
                    ->where(function ($q) use ($year, $month) {
                        $q->where('year', '<', $year)
                            ->orWhere(function ($q2) use ($year, $month) {
                                $q2->where('year', $year)
                                    ->where('month', '<', $month);
                            });
                    })
                    ->orderByDesc('year')
                    ->orderByDesc('month'))
                : null;

            return [$record, $previous];
        });

        $hasSaved = $record !== null;

        if ($record) {
            $itemsData = $record->items->map(fn (K3PengusahaanHydrantItem $item, int $idx): array => [
                'id' => $item->id,
                'no_urut' => $item->no_urut ?: ($idx + 1),
                'lokasi' => $item->lokasi,
                'tanggal_periksa' => $item->tanggal_periksa ?? '',
                'hose' => $item->hose ?? 'Normal',
                'nozzle' => $item->nozzle ?? 'Normal',
                'box_hydrant' => $item->box_hydrant ?? 'Baik',
                'kondisi_tekanan_air' => $item->kondisi_tekanan_air ?? 'Baik',
                'keterangan' => $item->keterangan ?? '',
                'sort_order' => $item->sort_order ?? $idx,
            ])->all();

            $noDokumen = $record->no_dokumen;
            $revisi = $record->revisi;
            $tanggalDokumen = $record->tanggal_dokumen;
            $tanggalPeriksa = $record->tanggal_periksa ?? '';
            $catatan = $record->catatan ?? '';
        } else {
            $defaultDate = "13/{$month}/{$year}";

            if ($previous && $previous->items->isNotEmpty()) {
                $itemsData = $previous->items->map(fn (K3PengusahaanHydrantItem $item, int $idx): array => [
                    'id' => null,
                    'no_urut' => $item->no_urut ?: ($idx + 1),
                    'lokasi' => $item->lokasi,
                    'tanggal_periksa' => $defaultDate,
                    'hose' => $item->hose ?? 'Normal',
                    'nozzle' => $item->nozzle ?? 'Normal',
                    'box_hydrant' => $item->box_hydrant ?? 'Baik',
                    'kondisi_tekanan_air' => $item->kondisi_tekanan_air ?? 'Baik',
                    'keterangan' => $item->keterangan ?? '',
                    'sort_order' => $item->sort_order ?? $idx,
                ])->all();

                $noDokumen = $previous->no_dokumen;
                $revisi = $previous->revisi;
                $tanggalDokumen = $previous->tanggal_dokumen;
                $tanggalPeriksa = $defaultDate;
                $catatan = '';
            } else {
                $itemsData = K3PengusahaanHydrant::buildDefaultRows($defaultDate);
                $noDokumen = 'SMT-FM-AK3-12.06';
                $revisi = '00';
                $tanggalDokumen = '23 SEPTEMBER 2019';
                $tanggalPeriksa = $defaultDate;
                $catatan = '';
            }
        }

        return Inertia::render('pengusahaan/k3/hydrant/index', [
            // Tarik dari Input K3 (user, 2026-12-11): loaded only on request.
            'project_pull' => Inertia::optional(fn (): ?array => UlReportScope::run($induk, fn (): ?array => app(PengusahaanProjectPull::class)->for('hydrant', $induk, $year, $month))),
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'filters' => [
                'unit_id' => $induk->id,
                'month' => $month,
                'year' => $year,
            ],
            'options' => [
                'units' => $options->all(),
                'years' => range($now->year - 3, $now->year + 1),
            ],
            'record' => [
                'no_dokumen' => $noDokumen,
                'revisi' => $revisi,
                'tanggal_dokumen' => $tanggalDokumen,
                'tanggal_periksa' => $tanggalPeriksa,
                'catatan' => $catatan,
                'items' => $itemsData,
            ],
            'has_saved' => $hasSaved,
            'can_write' => $this->allowsFieldInput($user, PermissionName::K3PengusahaanWrite, PermissionName::K3PengusahaanInput),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::K3PengusahaanWrite, PermissionName::K3PengusahaanInput), 403);

        [$induk, , $ulLabel] = $this->resolvePengusahaanUl($request, $user, requireParam: true);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'no_dokumen' => ['nullable', 'string', 'max:100'],
            'revisi' => ['nullable', 'string', 'max:50'],
            'tanggal_dokumen' => ['nullable', 'string', 'max:100'],
            'tanggal_periksa' => ['nullable', 'string', 'max:100'],
            'catatan' => ['nullable', 'string'],
            'items' => ['required', 'array'],
            'items.*.no_urut' => ['required', 'integer', 'min:1'],
            'items.*.lokasi' => ['required', 'string', 'max:255'],
            'items.*.tanggal_periksa' => ['nullable', 'string', 'max:100'],
            'items.*.hose' => ['required', 'string', 'max:100'],
            'items.*.nozzle' => ['required', 'string', 'max:100'],
            'items.*.box_hydrant' => ['required', 'string', 'max:100'],
            'items.*.kondisi_tekanan_air' => ['required', 'string', 'max:100'],
            'items.*.keterangan' => ['nullable', 'string', 'max:255'],
            'items.*.sort_order' => ['nullable', 'integer'],
        ]);

        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($validated, $induk, $otherIds, $user): K3PengusahaanHydrant {
            $record = K3PengusahaanHydrant::query()->updateOrCreate(
                [
                    'unit_id' => $induk->id,
                    'year' => $validated['year'],
                    'month' => $validated['month'],
                ],
                [
                    'no_dokumen' => $validated['no_dokumen'] ?? 'SMT-FM-AK3-12.06',
                    'revisi' => $validated['revisi'] ?? '00',
                    'tanggal_dokumen' => $validated['tanggal_dokumen'] ?? '23 SEPTEMBER 2019',
                    'tanggal_periksa' => $validated['tanggal_periksa'] ?? null,
                    'catatan' => $validated['catatan'] ?? null,
                    'input_by' => $user->id,
                ],
            );

            $record->items()->delete();

            $this->cleanupSiblingUnitHeaders(K3PengusahaanHydrant::class, $otherIds, [
                'year' => $validated['year'],
                'month' => $validated['month'],
            ]);

            $itemsToInsert = [];
            $now = now();
            foreach ($validated['items'] as $index => $item) {
                $itemsToInsert[] = [
                    'laporan_id' => $record->id,
                    'no_urut' => (int) ($item['no_urut'] ?? ($index + 1)),
                    'lokasi' => trim((string) $item['lokasi']),
                    'tanggal_periksa' => ! empty($item['tanggal_periksa']) ? trim((string) $item['tanggal_periksa']) : ($validated['tanggal_periksa'] ?? null),
                    'hose' => trim((string) ($item['hose'] ?? 'Normal')),
                    'nozzle' => trim((string) ($item['nozzle'] ?? 'Normal')),
                    'box_hydrant' => trim((string) ($item['box_hydrant'] ?? 'Baik')),
                    'kondisi_tekanan_air' => trim((string) ($item['kondisi_tekanan_air'] ?? 'Baik')),
                    'keterangan' => ! empty($item['keterangan']) ? trim((string) $item['keterangan']) : null,
                    'sort_order' => (int) ($item['sort_order'] ?? $index),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (! empty($itemsToInsert)) {
                K3PengusahaanHydrantItem::query()->insert($itemsToInsert);
            }

            return $record;
        });

        $this->activityLogger->log(
            event: ActivityEvent::Created,
            description: "Menyimpan data pemeriksaan hydrant bulan {$validated['month']} tahun {$validated['year']} untuk unit {$ulLabel}",
            subject: $record,
            properties: [
                'unit_id' => $induk->id,
                'unit_name' => $ulLabel,
                'month' => $validated['month'],
                'year' => $validated['year'],
                'items_count' => count($validated['items']),
            ],
            unit: $induk,
        );

        return redirect()->back()->with('success', 'Data pemeriksaan hydrant berhasil disimpan.');
    }
}
