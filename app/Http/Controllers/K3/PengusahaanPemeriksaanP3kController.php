<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\InspectionChecklist;
use App\Models\K3PengusahaanPemeriksaanP3k;
use App\Models\K3PengusahaanPemeriksaanP3kItem;
use App\Models\P3kBox;
use App\Services\ActivityLogger;
use App\Services\K3\PengusahaanProjectPull;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanPemeriksaanP3kController extends Controller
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

        [$record, $previous, $masterLocations, $masterP3kItems] = UlReportScope::run($induk, function () use ($induk, $year, $month): array {
            $record = UlReportScope::first(K3PengusahaanPemeriksaanP3k::query()
                ->with('items')
                ->where('unit_id', $induk->id)
                ->where('year', $year)
                ->where('month', $month)
            );

            $previous = $record === null
                ? UlReportScope::first(K3PengusahaanPemeriksaanP3k::query()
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

            $needsDefaults = $record === null && ($previous === null || $previous->items->isEmpty());
            $masterLocations = $needsDefaults
                ? P3kBox::query()
                    ->where('unit_id', $induk->id)
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('code')
                    ->get()
                    ->map(fn (P3kBox $b): string => $b->location ?: $b->code)
                    ->unique()
                    ->values()
                    ->all()
                : [];

            $masterP3kItems = $needsDefaults
                ? InspectionChecklist::query()
                    ->where('unit_id', $induk->id)
                    ->where('form_code', 'isi-p3k')
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->get()
                    ->unique('item_text')
                    ->values()
                : collect();

            return [$record, $previous, $masterLocations, $masterP3kItems];
        });

        $hasSaved = $record !== null;

        if ($record) {
            $locations = ! empty($record->locations) ? $record->locations : K3PengusahaanPemeriksaanP3k::DEFAULT_LOCATIONS;
            $itemsData = $record->items->map(fn (K3PengusahaanPemeriksaanP3kItem $item, int $idx): array => [
                'id' => $item->id,
                'no_urut' => $item->no_urut ?: ($idx + 1),
                'nama_isi' => $item->nama_isi,
                'standar_jumlah' => $item->standar_jumlah,
                'satuan' => $item->satuan,
                'kondisi_lokasi' => $item->kondisi_lokasi ?: [],
                'keterangan' => $item->keterangan ?? '',
                'sort_order' => $item->sort_order ?? $idx,
            ])->all();

            $noDokumen = $record->no_dokumen;
            $revisi = $record->revisi;
            $tanggalDokumen = $record->tanggal_dokumen;
            $catatan = $record->catatan ?? '';
        } elseif ($previous && $previous->items->isNotEmpty()) {
            $locations = ! empty($previous->locations) ? $previous->locations : K3PengusahaanPemeriksaanP3k::DEFAULT_LOCATIONS;
            $itemsData = $previous->items->map(fn (K3PengusahaanPemeriksaanP3kItem $item, int $idx): array => [
                'id' => null,
                'no_urut' => $item->no_urut ?: ($idx + 1),
                'nama_isi' => $item->nama_isi,
                'standar_jumlah' => $item->standar_jumlah,
                'satuan' => $item->satuan,
                'kondisi_lokasi' => $item->kondisi_lokasi ?: [],
                'keterangan' => $item->keterangan ?? '',
                'sort_order' => $item->sort_order ?? $idx,
            ])->all();

            $noDokumen = $previous->no_dokumen;
            $revisi = $previous->revisi;
            $tanggalDokumen = $previous->tanggal_dokumen;
            $catatan = '';
        } else {
            $locations = $masterLocations !== [] ? $masterLocations : K3PengusahaanPemeriksaanP3k::DEFAULT_LOCATIONS;

            if ($masterP3kItems->isNotEmpty()) {
                $emptyLocs = [];
                foreach ($locations as $loc) {
                    $emptyLocs[$loc] = null;
                }
                $itemsData = $masterP3kItems->values()->map(fn (InspectionChecklist $chk, int $idx): array => [
                    'id' => null,
                    'no_urut' => $idx + 1,
                    'nama_isi' => $chk->item_text,
                    'standar_jumlah' => $idx === 0 ? 20 : ($idx <= 4 ? 2 : 1),
                    'satuan' => 'buah',
                    'kondisi_lokasi' => $emptyLocs,
                    'keterangan' => '',
                    'sort_order' => $idx,
                ])->all();
            } else {
                $itemsData = K3PengusahaanPemeriksaanP3k::buildDefaultRows($locations);
            }
            $noDokumen = 'SMT-FM-AK3-10.01';
            $revisi = '01';
            $tanggalDokumen = '23 September 2019';
            $catatan = '';
        }

        return Inertia::render('pengusahaan/k3/pemeriksaan-p3k/index', [
            // Tarik dari Input K3 (user, 2026-12-11): loaded only on request.
            'project_pull' => Inertia::optional(fn (): ?array => UlReportScope::run($induk, fn (): ?array => app(PengusahaanProjectPull::class)->for('pemeriksaan-p3k', $induk, $year, $month))),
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
                'locations' => $locations,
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
            'locations' => ['required', 'array', 'min:1'],
            'locations.*' => ['required', 'string', 'max:100'],
            'catatan' => ['nullable', 'string'],
            'items' => ['required', 'array'],
            'items.*.no_urut' => ['required', 'integer', 'min:1'],
            'items.*.nama_isi' => ['required', 'string', 'max:255'],
            'items.*.standar_jumlah' => ['required', 'integer', 'min:0'],
            'items.*.satuan' => ['required', 'string', 'max:50'],
            'items.*.kondisi_lokasi' => ['nullable', 'array'],
            'items.*.keterangan' => ['nullable', 'string', 'max:255'],
            'items.*.sort_order' => ['nullable', 'integer'],
        ]);

        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($validated, $induk, $otherIds, $user): K3PengusahaanPemeriksaanP3k {
            $record = K3PengusahaanPemeriksaanP3k::query()->updateOrCreate(
                [
                    'unit_id' => $induk->id,
                    'year' => $validated['year'],
                    'month' => $validated['month'],
                ],
                [
                    'no_dokumen' => $validated['no_dokumen'] ?? 'SMT-FM-AK3-10.01',
                    'revisi' => $validated['revisi'] ?? '01',
                    'tanggal_dokumen' => $validated['tanggal_dokumen'] ?? '23 September 2019',
                    'locations' => array_values(array_filter(array_map('trim', $validated['locations']))),
                    'catatan' => $validated['catatan'] ?? null,
                    'input_by' => $user->id,
                ],
            );

            // Recreate items cleanly
            $record->items()->delete();

            $this->cleanupSiblingUnitHeaders(K3PengusahaanPemeriksaanP3k::class, $otherIds, [
                'year' => $validated['year'],
                'month' => $validated['month'],
            ]);

            $itemsToInsert = [];
            $now = now();
            foreach ($validated['items'] as $index => $item) {
                $itemsToInsert[] = [
                    'laporan_id' => $record->id,
                    'no_urut' => (int) ($item['no_urut'] ?? ($index + 1)),
                    'nama_isi' => trim((string) $item['nama_isi']),
                    'standar_jumlah' => (int) ($item['standar_jumlah'] ?? 1),
                    'satuan' => trim((string) ($item['satuan'] ?? 'buah')),
                    'kondisi_lokasi' => ! empty($item['kondisi_lokasi']) ? json_encode($item['kondisi_lokasi']) : json_encode([]),
                    'keterangan' => ! empty($item['keterangan']) ? trim((string) $item['keterangan']) : null,
                    'sort_order' => (int) ($item['sort_order'] ?? $index),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (! empty($itemsToInsert)) {
                K3PengusahaanPemeriksaanP3kItem::query()->insert($itemsToInsert);
            }

            return $record;
        });

        $this->activityLogger->log(
            event: ActivityEvent::Created,
            description: "Menyimpan pemeriksaan peralatan P3K bulan {$validated['month']} tahun {$validated['year']} untuk unit {$ulLabel}",
            subject: $record,
            properties: [
                'unit_id' => $induk->id,
                'unit_name' => $ulLabel,
                'month' => $validated['month'],
                'year' => $validated['year'],
                'items_count' => count($validated['items']),
                'locations_count' => count($validated['locations']),
            ],
            unit: $induk,
        );

        return redirect()->back()->with('success', 'Pemeriksaan peralatan P3K berhasil disimpan.');
    }
}
