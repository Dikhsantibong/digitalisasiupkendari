<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\K3PengusahaanKecelakaanMasyarakat;
use App\Models\K3PengusahaanKecelakaanMasyarakatItem;
use App\Services\ActivityLogger;
use App\Services\K3\PengusahaanProjectPull;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanKecelakaanMasyarakatController extends Controller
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

        $record = UlReportScope::run($induk, fn () => UlReportScope::first(K3PengusahaanKecelakaanMasyarakat::query()
            ->with('items')
            ->where('unit_id', $induk->id)
            ->where('year', $year)
            ->where('month', $month)
        ));

        $hasSaved = $record !== null;

        $recordData = [
            'is_nihil' => $record ? $record->is_nihil : true,
            'lampiran_teks' => $record?->lampiran_teks ?? 'Lampiran 1 Keputusan Direksi PT PLN (Persero)',
            'nomor_keputusan' => $record?->nomor_keputusan ?? 'Nomor :0252.P/DIR/2016',
            'catatan' => $record?->catatan ?? '',
            'items' => $record
                ? $record->items->map(fn (K3PengusahaanKecelakaanMasyarakatItem $item): array => [
                    'id' => $item->id,
                    'no_urut' => $item->no_urut,
                    'tanggal_kejadian' => $item->tanggal_kejadian ?? '',
                    'fungsi' => $item->fungsi ?? '',
                    'lokasi_kejadian' => $item->lokasi_kejadian ?? '',
                    'luka_ringan' => $item->luka_ringan,
                    'luka_berat' => $item->luka_berat,
                    'meninggal' => $item->meninggal,
                    'kerugian_material' => (float) $item->kerugian_material,
                    'keterangan' => $item->keterangan ?? '',
                ])->all()
                : [],
        ];

        return Inertia::render('pengusahaan/k3/kecelakaan-masyarakat/index', [
            // Tarik dari Input K3 (user, 2026-12-11): loaded only on request.
            'project_pull' => Inertia::optional(fn (): ?array => UlReportScope::run($induk, fn (): ?array => app(PengusahaanProjectPull::class)->for('kecelakaan-masyarakat', $induk, $year, $month))),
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
            'record' => $recordData,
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
            'year' => ['required', 'integer', 'between:2000,2100'],
            'is_nihil' => ['required', 'boolean'],
            'lampiran_teks' => ['nullable', 'string', 'max:255'],
            'nomor_keputusan' => ['nullable', 'string', 'max:100'],
            'catatan' => ['nullable', 'string', 'max:3000'],
            'items' => ['nullable', 'array'],
            'items.*.tanggal_kejadian' => ['nullable', 'string', 'max:50'],
            'items.*.fungsi' => ['nullable', 'string', 'max:100'],
            'items.*.lokasi_kejadian' => ['nullable', 'string', 'max:255'],
            'items.*.luka_ringan' => ['nullable', 'integer', 'min:0'],
            'items.*.luka_berat' => ['nullable', 'integer', 'min:0'],
            'items.*.meninggal' => ['nullable', 'integer', 'min:0'],
            'items.*.kerugian_material' => ['nullable', 'numeric', 'min:0'],
            'items.*.keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $isNihil = (bool) $validated['is_nihil'];
        $otherIds = $this->otherUlUnitIds($induk);

        DB::transaction(function () use ($induk, $otherIds, $year, $month, $isNihil, $validated, $user): void {
            /** @var K3PengusahaanKecelakaanMasyarakat $laporan */
            $laporan = K3PengusahaanKecelakaanMasyarakat::query()->updateOrCreate(
                [
                    'unit_id' => $induk->id,
                    'year' => $year,
                    'month' => $month,
                ],
                [
                    'is_nihil' => $isNihil,
                    'lampiran_teks' => $validated['lampiran_teks'] ?? 'Lampiran 1 Keputusan Direksi PT PLN (Persero)',
                    'nomor_keputusan' => $validated['nomor_keputusan'] ?? 'Nomor :0252.P/DIR/2016',
                    'catatan' => $validated['catatan'] ?? null,
                    'input_by' => $user->id,
                ]
            );

            // Always clear old items
            $laporan->items()->delete();

            $this->cleanupSiblingUnitHeaders(K3PengusahaanKecelakaanMasyarakat::class, $otherIds, [
                'year' => $year,
                'month' => $month,
            ]);

            if (! $isNihil && ! empty($validated['items'])) {
                $itemsToInsert = [];
                $now = Carbon::now();
                foreach ($validated['items'] as $index => $item) {
                    $itemsToInsert[] = [
                        'laporan_id' => $laporan->id,
                        'no_urut' => $index + 1,
                        'tanggal_kejadian' => $item['tanggal_kejadian'] ?? null,
                        'fungsi' => $item['fungsi'] ?? null,
                        'lokasi_kejadian' => $item['lokasi_kejadian'] ?? null,
                        'luka_ringan' => (int) ($item['luka_ringan'] ?? 0),
                        'luka_berat' => (int) ($item['luka_berat'] ?? 0),
                        'meninggal' => (int) ($item['meninggal'] ?? 0),
                        'kerugian_material' => (float) ($item['kerugian_material'] ?? 0),
                        'keterangan' => $item['keterangan'] ?? null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if (! empty($itemsToInsert)) {
                    K3PengusahaanKecelakaanMasyarakatItem::query()->insert($itemsToInsert);
                }
            }
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Laporan Bulanan Kecelakaan Masyarakat Umum {$ulLabel} {$month}/{$year}",
            $induk,
            unit: $induk->id,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Laporan Bulanan Kecelakaan Masyarakat Umum berhasil disimpan.',
        ]);

        return back();
    }
}
