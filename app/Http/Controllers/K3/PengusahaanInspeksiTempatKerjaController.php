<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\InspectionChecklist;
use App\Models\K3PengusahaanInspeksiTempatKerja;
use App\Models\K3PengusahaanInspeksiTempatKerjaItem;
use App\Services\ActivityLogger;
use App\Services\K3\PengusahaanProjectPull;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanInspeksiTempatKerjaController extends Controller
{
    use ResolvesPengusahaanUl;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::K3PengusahaanView), 403);

        [$induk, $options, $ulLabel] = $this->resolvePengusahaanUl($request, $user, forbidForeign: true);

        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = (int) ($request->integer('year') ?: $now->year);

        [$record, $masterChecklist] = UlReportScope::run($induk, function () use ($induk, $year, $month): array {
            $record = UlReportScope::first(K3PengusahaanInspeksiTempatKerja::query()
                ->with('items')
                ->where('unit_id', $induk->id)
                ->where('year', $year)
                ->where('month', $month)
            );

            $masterChecklist = ($record === null || $record->items->isEmpty())
                ? InspectionChecklist::query()
                    ->where('unit_id', $induk->id)
                    ->where('form_code', 'tempat-kerja')
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->get()
                : collect();

            return [$record, $masterChecklist];
        });

        $hasSaved = $record !== null;

        if ($record && $record->items->isNotEmpty()) {
            $itemsData = $record->items->map(fn (K3PengusahaanInspeksiTempatKerjaItem $item, int $idx): array => [
                'id' => $item->id,
                'category' => $item->category,
                'no_urut' => $item->no_urut ?? ($idx + 1),
                'item' => $item->item,
                'status' => $item->status,
                'comment' => $item->comment ?? '',
                'sort_order' => $item->sort_order ?? $idx,
            ])->all();

            $noDokumen = $record->no_dokumen;
            $revisi = $record->revisi;
            $tanggalDokumen = $record->tanggal_dokumen;
            $tanggalInspeksi = $record->tanggal_inspeksi ?? '';
            $departemen = $record->departemen ?? 'PLN NUSANTARA POWER';
            $lokasi = $record->lokasi ?? '';
            $timInspektur = $record->tim_inspektur ?? '';
            $ketuaTim = $record->ketua_tim ?? '';
            $inspektur = $record->inspektur ?? '';
            $catatan = $record->catatan ?? '';
        } else {
            if ($masterChecklist->isNotEmpty()) {
                $catCounters = [];
                $itemsData = [];
                foreach ($masterChecklist->values() as $idx => $chk) {
                    $parts = explode(' — ', (string) $chk->item_text, 2);
                    $cat = count($parts) === 2 ? trim($parts[0]) : 'UMUM';
                    $itemText = count($parts) === 2 ? trim($parts[1]) : trim((string) $chk->item_text);
                    $catCounters[$cat] = ($catCounters[$cat] ?? 0) + 1;
                    $itemsData[] = [
                        'id' => null,
                        'category' => $cat,
                        'no_urut' => $catCounters[$cat],
                        'item' => $itemText,
                        'status' => null,
                        'comment' => '',
                        'sort_order' => $idx,
                    ];
                }
            } else {
                $itemsData = K3PengusahaanInspeksiTempatKerja::buildDefaultRows();
            }
            $noDokumen = 'SMT-FM-AK3-12-01';
            $revisi = '01';
            $tanggalDokumen = '23 September 2019';
            $tanggalInspeksi = '';
            $departemen = 'PLN NUSANTARA POWER';
            $lokasi = '';
            $timInspektur = '';
            $ketuaTim = '';
            $inspektur = '';
            $catatan = '';
        }

        return Inertia::render('pengusahaan/k3/inspeksi-tempat-kerja/index', [
            // Tarik dari Input K3 (user, 2026-12-11): loaded only on request.
            'project_pull' => Inertia::optional(fn (): ?array => UlReportScope::run($induk, fn (): ?array => app(PengusahaanProjectPull::class)->for('inspeksi-tempat-kerja', $induk, $year, $month))),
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
                'tanggal_inspeksi' => $tanggalInspeksi,
                'departemen' => $departemen,
                'lokasi' => $lokasi,
                'tim_inspektur' => $timInspektur,
                'ketua_tim' => $ketuaTim,
                'inspektur' => $inspektur,
                'catatan' => $catatan,
                'items' => $itemsData,
            ],
            'sample_items' => K3PengusahaanInspeksiTempatKerja::buildSampleRows(),
            'has_saved' => $hasSaved,
            'can_write' => $user->hasPermissionTo(PermissionName::K3PengusahaanWrite),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::K3PengusahaanWrite), 403);

        [$induk, , $ulLabel] = $this->resolvePengusahaanUl($request, $user, requireParam: true);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'no_dokumen' => ['nullable', 'string', 'max:100'],
            'revisi' => ['nullable', 'string', 'max:50'],
            'tanggal_dokumen' => ['nullable', 'string', 'max:100'],
            'tanggal_inspeksi' => ['nullable', 'string', 'max:100'],
            'departemen' => ['nullable', 'string', 'max:255'],
            'lokasi' => ['nullable', 'string', 'max:255'],
            'tim_inspektur' => ['nullable', 'string', 'max:255'],
            'ketua_tim' => ['nullable', 'string', 'max:255'],
            'inspektur' => ['nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string'],
            'items' => ['required', 'array'],
            'items.*.category' => ['required', 'string'],
            'items.*.no_urut' => ['required', 'integer'],
            'items.*.item' => ['required', 'string'],
            'items.*.status' => ['nullable', 'string', 'in:Y,N,NA'],
            'items.*.comment' => ['nullable', 'string'],
            'items.*.sort_order' => ['nullable', 'integer'],
        ]);

        $otherIds = $this->otherUlUnitIds($induk);

        DB::transaction(function () use ($validated, $induk, $otherIds, $ulLabel, $user): void {
            $record = K3PengusahaanInspeksiTempatKerja::updateOrCreate(
                [
                    'unit_id' => $induk->id,
                    'year' => $validated['year'],
                    'month' => $validated['month'],
                ],
                [
                    'no_dokumen' => $validated['no_dokumen'] ?? 'SMT-FM-AK3-12-01',
                    'revisi' => $validated['revisi'] ?? '01',
                    'tanggal_dokumen' => $validated['tanggal_dokumen'] ?? '23 September 2019',
                    'tanggal_inspeksi' => $validated['tanggal_inspeksi'] ?? null,
                    'departemen' => $validated['departemen'] ?? 'PLN NUSANTARA POWER',
                    'lokasi' => $validated['lokasi'] ?? null,
                    'tim_inspektur' => $validated['tim_inspektur'] ?? null,
                    'ketua_tim' => $validated['ketua_tim'] ?? null,
                    'inspektur' => $validated['inspektur'] ?? null,
                    'catatan' => $validated['catatan'] ?? null,
                    'input_by' => $user->id,
                ]
            );

            $record->items()->delete();

            $this->cleanupSiblingUnitHeaders(K3PengusahaanInspeksiTempatKerja::class, $otherIds, [
                'year' => $validated['year'],
                'month' => $validated['month'],
            ]);

            $itemsToCreate = array_map(fn (array $item, int $idx): array => [
                'category' => $item['category'],
                'no_urut' => $item['no_urut'] ?? ($idx + 1),
                'item' => $item['item'],
                'status' => $item['status'] ?? null,
                'comment' => $item['comment'] ?? null,
                'sort_order' => $item['sort_order'] ?? $idx,
            ], $validated['items'], array_keys($validated['items']));

            $record->items()->createMany($itemsToCreate);

            $this->activityLogger->log(
                ActivityEvent::Created,
                "Menyimpan formulir checklist inspeksi tempat kerja dan fasilitas ({$record->no_dokumen}) unit {$ulLabel} periode {$validated['month']}/{$validated['year']} dengan ".count($itemsToCreate).' item.',
                $record,
            );
        });

        return redirect()->back()->with('success', 'Data formulir inspeksi tempat kerja dan fasilitas berhasil disimpan.');
    }
}
