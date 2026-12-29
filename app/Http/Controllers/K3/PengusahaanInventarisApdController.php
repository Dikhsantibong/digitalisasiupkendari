<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\ApdItem;
use App\Models\K3PengusahaanInventarisApd;
use App\Models\K3PengusahaanInventarisApdItem;
use App\Services\ActivityLogger;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanInventarisApdController extends Controller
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

        [$record, $previous, $masterApdItems] = UlReportScope::run($induk, function () use ($induk, $year, $month): array {
            $record = UlReportScope::first(K3PengusahaanInventarisApd::query()
                ->with('items')
                ->where('unit_id', $induk->id)
                ->where('year', $year)
                ->where('month', $month)
            );

            $previous = $record === null
                ? UlReportScope::first(K3PengusahaanInventarisApd::query()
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

            $masterApdItems = ($record === null && ($previous === null || $previous->items->isEmpty()))
                ? ApdItem::query()
                    ->where('unit_id', $induk->id)
                    ->where('is_active', true)
                    ->with('category')
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                : collect();

            return [$record, $previous, $masterApdItems];
        });

        $hasSaved = $record !== null;

        if ($record) {
            $itemsData = $record->items->map(fn (K3PengusahaanInventarisApdItem $item, int $idx): array => [
                'id' => $item->id,
                'kategori' => $item->kategori,
                'no_grup' => $item->no_grup,
                'nama_grup' => $item->nama_grup,
                'nama_alat' => $item->nama_alat,
                'jumlah' => $item->jumlah,
                'lokasi' => $item->lokasi ?? '',
                'keterangan' => $item->keterangan ?? '',
                'sort_order' => $item->sort_order ?? $idx,
            ])->all();

            $noDokumen = $record->no_dokumen;
            $revisi = $record->revisi;
            $tanggalDokumen = $record->tanggal_dokumen;
            $catatan = $record->catatan ?? '';
        } elseif ($previous && $previous->items->isNotEmpty()) {
            $itemsData = $previous->items->map(fn (K3PengusahaanInventarisApdItem $item, int $idx): array => [
                'id' => null,
                'kategori' => $item->kategori,
                'no_grup' => $item->no_grup,
                'nama_grup' => $item->nama_grup,
                'nama_alat' => $item->nama_alat,
                'jumlah' => $item->jumlah,
                'lokasi' => $item->lokasi ?? '',
                'keterangan' => $item->keterangan ?? '',
                'sort_order' => $item->sort_order ?? $idx,
            ])->all();

            $noDokumen = $previous->no_dokumen;
            $revisi = $previous->revisi;
            $tanggalDokumen = $previous->tanggal_dokumen;
            $catatan = '';
        } else {
            if ($masterApdItems->isNotEmpty()) {
                $pelengkapCategories = [
                    'Tangga',
                    'Lampu Penerangan',
                    'Sirkulator Udara/Kipas',
                    'TOA',
                    'Tongkat Rambu-Rambu',
                    'Rompi Nyala',
                    'Lampu Sorot',
                ];
                $seenGroups = ['I' => [], 'II' => []];
                $itemsData = [];
                foreach ($masterApdItems->values() as $idx => $item) {
                    $catName = $item->category?->name ?? 'Perlengkapan K3';
                    $kat = in_array($catName, $pelengkapCategories, true) ? 'II' : 'I';
                    $isFirstInGroup = ! isset($seenGroups[$kat][$catName]);
                    if ($isFirstInGroup) {
                        $seenGroups[$kat][$catName] = count($seenGroups[$kat]) + 1;
                    }
                    $itemsData[] = [
                        'id' => null,
                        'kategori' => $kat,
                        'no_grup' => $seenGroups[$kat][$catName],
                        'nama_grup' => $isFirstInGroup ? $catName.' :' : null,
                        'nama_alat' => $item->name,
                        'jumlah' => null,
                        'lokasi' => $item->location ?? '',
                        'keterangan' => '',
                        'sort_order' => $idx,
                    ];
                }
            } else {
                $itemsData = K3PengusahaanInventarisApd::buildDefaultRows();
            }
            $noDokumen = 'SMT-FM-AK3-01.01';
            $revisi = '01';
            $tanggalDokumen = '23 September 2019';
            $catatan = '';
        }

        return Inertia::render('pengusahaan/k3/inventaris-apd/index', [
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
            'catatan' => ['nullable', 'string'],
            'items' => ['required', 'array'],
            'items.*.kategori' => ['required', 'string', 'max:10'],
            'items.*.no_grup' => ['required', 'integer', 'min:1'],
            'items.*.nama_grup' => ['nullable', 'string', 'max:255'],
            'items.*.nama_alat' => ['required', 'string', 'max:255'],
            'items.*.jumlah' => ['nullable', 'integer', 'min:0'],
            'items.*.lokasi' => ['nullable', 'string', 'max:255'],
            'items.*.keterangan' => ['nullable', 'string', 'max:255'],
            'items.*.sort_order' => ['nullable', 'integer'],
        ]);

        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($validated, $induk, $otherIds, $user): K3PengusahaanInventarisApd {
            $record = K3PengusahaanInventarisApd::query()->updateOrCreate(
                [
                    'unit_id' => $induk->id,
                    'year' => $validated['year'],
                    'month' => $validated['month'],
                ],
                [
                    'no_dokumen' => $validated['no_dokumen'] ?? 'SMT-FM-AK3-01.01',
                    'revisi' => $validated['revisi'] ?? '01',
                    'tanggal_dokumen' => $validated['tanggal_dokumen'] ?? '23 September 2019',
                    'catatan' => $validated['catatan'] ?? null,
                    'input_by' => $user->id,
                ],
            );

            // Recreate items cleanly
            $record->items()->delete();

            $this->cleanupSiblingUnitHeaders(K3PengusahaanInventarisApd::class, $otherIds, [
                'year' => $validated['year'],
                'month' => $validated['month'],
            ]);

            $itemsToInsert = [];
            $now = now();
            foreach ($validated['items'] as $index => $item) {
                $itemsToInsert[] = [
                    'laporan_id' => $record->id,
                    'kategori' => trim((string) ($item['kategori'] ?? 'I')),
                    'no_grup' => (int) ($item['no_grup'] ?? 1),
                    'nama_grup' => ! empty($item['nama_grup']) ? trim((string) $item['nama_grup']) : null,
                    'nama_alat' => trim((string) $item['nama_alat']),
                    'jumlah' => isset($item['jumlah']) && $item['jumlah'] !== '' ? (int) $item['jumlah'] : null,
                    'lokasi' => ! empty($item['lokasi']) ? trim((string) $item['lokasi']) : null,
                    'keterangan' => ! empty($item['keterangan']) ? trim((string) $item['keterangan']) : null,
                    'sort_order' => (int) ($item['sort_order'] ?? $index),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (! empty($itemsToInsert)) {
                K3PengusahaanInventarisApdItem::query()->insert($itemsToInsert);
            }

            return $record;
        });

        $this->activityLogger->log(
            event: ActivityEvent::Created,
            description: "Menyimpan inventaris alat pelindung diri bulan {$validated['month']} tahun {$validated['year']} untuk unit {$ulLabel}",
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

        return redirect()->back()->with('success', 'Inventaris alat pelindung diri berhasil disimpan.');
    }
}
