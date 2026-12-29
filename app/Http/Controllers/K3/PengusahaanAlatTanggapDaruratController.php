<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\EmergencyEquipment;
use App\Models\K3PengusahaanAlatTanggapDarurat;
use App\Models\K3PengusahaanAlatTanggapDaruratItem;
use App\Services\ActivityLogger;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanAlatTanggapDaruratController extends Controller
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

        [$record, $previous, $masterEquipments] = UlReportScope::run($induk, function () use ($induk, $year, $month): array {
            $record = UlReportScope::first(K3PengusahaanAlatTanggapDarurat::query()
                ->with('items')
                ->where('unit_id', $induk->id)
                ->where('year', $year)
                ->where('month', $month)
            );

            $previous = $record === null
                ? UlReportScope::first(K3PengusahaanAlatTanggapDarurat::query()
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

            $masterEquipments = ($record === null && ($previous === null || $previous->items->isEmpty()))
                ? EmergencyEquipment::query()
                    ->where('unit_id', $induk->id)
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get()
                : collect();

            return [$record, $previous, $masterEquipments];
        });

        $hasSaved = $record !== null;

        if ($record) {
            $itemsData = $record->items->map(fn (K3PengusahaanAlatTanggapDaruratItem $item, int $idx): array => [
                'id' => $item->id,
                'no_urut' => $item->no_urut ?: ($idx + 1),
                'jenis' => $item->jenis,
                'siap_pakai' => $item->siap_pakai,
                'kadaluarsa' => $item->kadaluarsa,
                'kosong' => $item->kosong,
                'tgl_diisi_kembali' => $item->tgl_diisi_kembali ?? '',
                'keterangan' => $item->keterangan ?? '',
                'sort_order' => $item->sort_order ?? $idx,
            ])->all();

            $noDokumen = $record->no_dokumen;
            $revisi = $record->revisi;
            $tanggalDokumen = $record->tanggal_dokumen;
            $catatan = $record->catatan ?? '';
        } elseif ($previous && $previous->items->isNotEmpty()) {
            $itemsData = $previous->items->map(fn (K3PengusahaanAlatTanggapDaruratItem $item, int $idx): array => [
                'id' => null,
                'no_urut' => $item->no_urut ?: ($idx + 1),
                'jenis' => $item->jenis,
                'siap_pakai' => $item->siap_pakai,
                'kadaluarsa' => $item->kadaluarsa,
                'kosong' => $item->kosong,
                'tgl_diisi_kembali' => $item->tgl_diisi_kembali ?? '',
                'keterangan' => $item->keterangan ?? '',
                'sort_order' => $item->sort_order ?? $idx,
            ])->all();

            $noDokumen = $previous->no_dokumen;
            $revisi = $previous->revisi;
            $tanggalDokumen = $previous->tanggal_dokumen;
            $catatan = '';
        } else {
            if ($masterEquipments->isNotEmpty()) {
                $itemsData = $masterEquipments->values()->map(fn (EmergencyEquipment $eq, int $idx): array => [
                    'id' => null,
                    'no_urut' => $idx + 1,
                    'jenis' => $eq->name,
                    'siap_pakai' => 0,
                    'kadaluarsa' => 0,
                    'kosong' => 0,
                    'tgl_diisi_kembali' => '',
                    'keterangan' => $eq->location ?? '',
                    'sort_order' => $idx,
                ])->all();
            } else {
                $itemsData = K3PengusahaanAlatTanggapDarurat::buildDefaultRows();
            }
            $noDokumen = 'SMT-FM-AK3-03.03';
            $revisi = '01';
            $tanggalDokumen = '23 September 2019';
            $catatan = '';
        }

        return Inertia::render('pengusahaan/k3/alat-tanggap-darurat/index', [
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
            'items.*.no_urut' => ['required', 'integer', 'min:1'],
            'items.*.jenis' => ['required', 'string', 'max:255'],
            'items.*.siap_pakai' => ['nullable', 'integer', 'min:0'],
            'items.*.kadaluarsa' => ['nullable', 'integer', 'min:0'],
            'items.*.kosong' => ['nullable', 'integer', 'min:0'],
            'items.*.tgl_diisi_kembali' => ['nullable', 'string', 'max:100'],
            'items.*.keterangan' => ['nullable', 'string', 'max:255'],
            'items.*.sort_order' => ['nullable', 'integer'],
        ]);

        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($validated, $induk, $otherIds, $user): K3PengusahaanAlatTanggapDarurat {
            $record = K3PengusahaanAlatTanggapDarurat::query()->updateOrCreate(
                [
                    'unit_id' => $induk->id,
                    'year' => $validated['year'],
                    'month' => $validated['month'],
                ],
                [
                    'no_dokumen' => $validated['no_dokumen'] ?? 'SMT-FM-AK3-03.03',
                    'revisi' => $validated['revisi'] ?? '01',
                    'tanggal_dokumen' => $validated['tanggal_dokumen'] ?? '23 September 2019',
                    'catatan' => $validated['catatan'] ?? null,
                    'input_by' => $user->id,
                ],
            );

            // Recreate items cleanly
            $record->items()->delete();

            $this->cleanupSiblingUnitHeaders(K3PengusahaanAlatTanggapDarurat::class, $otherIds, [
                'year' => $validated['year'],
                'month' => $validated['month'],
            ]);

            $itemsToInsert = [];
            $now = now();
            foreach ($validated['items'] as $index => $item) {
                $itemsToInsert[] = [
                    'laporan_id' => $record->id,
                    'no_urut' => (int) ($item['no_urut'] ?? ($index + 1)),
                    'jenis' => trim((string) $item['jenis']),
                    'siap_pakai' => isset($item['siap_pakai']) && $item['siap_pakai'] !== '' ? (int) $item['siap_pakai'] : null,
                    'kadaluarsa' => isset($item['kadaluarsa']) && $item['kadaluarsa'] !== '' ? (int) $item['kadaluarsa'] : null,
                    'kosong' => isset($item['kosong']) && $item['kosong'] !== '' ? (int) $item['kosong'] : null,
                    'tgl_diisi_kembali' => ! empty($item['tgl_diisi_kembali']) ? trim((string) $item['tgl_diisi_kembali']) : null,
                    'keterangan' => ! empty($item['keterangan']) ? trim((string) $item['keterangan']) : null,
                    'sort_order' => (int) ($item['sort_order'] ?? $index),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (! empty($itemsToInsert)) {
                K3PengusahaanAlatTanggapDaruratItem::query()->insert($itemsToInsert);
            }

            return $record;
        });

        $this->activityLogger->log(
            event: ActivityEvent::Created,
            description: "Menyimpan daftar alat tanggap darurat bulan {$validated['month']} tahun {$validated['year']} untuk unit {$ulLabel}",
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

        return redirect()->back()->with('success', 'Daftar alat tanggap darurat berhasil disimpan.');
    }
}
