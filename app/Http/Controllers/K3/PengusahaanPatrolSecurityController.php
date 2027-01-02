<?php

namespace App\Http\Controllers\K3;

use App\Enums\ActivityEvent;
use App\Enums\EvidenceInput;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicMediaController;
use App\Models\K3PengusahaanPatrolSecurity;
use App\Models\K3PengusahaanPatrolSecurityItem;
use App\Services\ActivityLogger;
use App\Services\K3\PengusahaanProjectPull;
use App\Services\Reports\UlReportScope;
use App\Support\RequiredEvidence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanPatrolSecurityController extends Controller
{
    use AuthorizesFieldInput, ResolvesPengusahaanUl;

    public const MAX_EVIDENCE = 6;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::K3PengusahaanView, PermissionName::K3PengusahaanInput), 403);

        [$induk, $options, $ulLabel] = $this->resolvePengusahaanUl($request, $user, forbidForeign: true);

        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = max(2000, min(2100, (int) ($request->integer('year') ?: $now->year)));

        $dateObj = Carbon::createFromDate($year, $month, 1);
        $daysInMonth = $dateObj->daysInMonth;

        // Collect all day numbers that fall on Sunday
        $sundays = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            if (Carbon::createFromDate($year, $month, $d)->isSunday()) {
                $sundays[] = $d;
            }
        }

        [$record, $prevRecord, $evidencePaths] = UlReportScope::run($induk, function () use ($induk, $year, $month): array {
            $record = UlReportScope::first(K3PengusahaanPatrolSecurity::query()
                ->with('items')
                ->where('unit_id', $induk->id)
                ->where('year', $year)
                ->where('month', $month)
            );

            $evidencePaths = $record !== null
                ? K3PengusahaanPatrolSecurity::query()
                    ->where('unit_id', $induk->id)
                    ->where('year', $year)
                    ->where('month', $month)
                    ->get(['evidence'])
                    ->pluck('evidence')
                    ->flatten()
                    ->filter(fn (mixed $p): bool => is_string($p) && $p !== '')
                    ->unique()
                    ->values()
                    ->all()
                : [];

            $prevRecord = ($record === null || $record->items->isEmpty())
                ? UlReportScope::first(K3PengusahaanPatrolSecurity::query()
                    ->with('items')
                    ->where('unit_id', $induk->id)
                    ->where(function ($q) use ($year, $month) {
                        $q->where('year', '<', $year)
                            ->orWhere(function ($q2) use ($year, $month) {
                                $q2->where('year', $year)->where('month', '<', $month);
                            });
                    })
                    ->orderByDesc('year')
                    ->orderByDesc('month'))
                : null;

            return [$record, $prevRecord, $evidencePaths];
        });

        $hasSaved = $record !== null;

        if ($record && $record->items->isNotEmpty()) {
            $itemsData = $record->items->map(fn (K3PengusahaanPatrolSecurityItem $item, int $idx): array => [
                'id' => $item->id,
                'lokasi_kode' => $item->lokasi_kode,
                'lokasi_nama' => $item->lokasi_nama ?? $item->lokasi_kode,
                'scans' => is_array($item->scans) ? $item->scans : [],
                'total' => (int) $item->total,
                'persentase' => (float) $item->persentase,
                'sort_order' => $item->sort_order ?? $idx,
            ])->all();

            $judul = $record->judul ?? 'PATROL CHECK SECURITY';
            $catatan = $record->catatan ?? '';
        } else {
            if ($prevRecord && $prevRecord->items->isNotEmpty()) {
                $itemsData = $prevRecord->items->map(function (K3PengusahaanPatrolSecurityItem $item, int $idx) use ($daysInMonth): array {
                    $scans = [];
                    for ($d = 1; $d <= $daysInMonth; $d++) {
                        $scans[(string) $d] = 0;
                    }

                    return [
                        'id' => null,
                        'lokasi_kode' => $item->lokasi_kode,
                        'lokasi_nama' => $item->lokasi_nama ?? $item->lokasi_kode,
                        'scans' => $scans,
                        'total' => 0,
                        'persentase' => 0.0,
                        'sort_order' => $idx,
                    ];
                })->all();
                $judul = $prevRecord->judul ?? 'PATROL CHECK SECURITY';
            } else {
                $itemsData = K3PengusahaanPatrolSecurity::defaultCheckpoints($induk, $year, $month);
                $judul = 'PATROL CHECK SECURITY';
            }

            $catatan = '';
        }

        $disk = Storage::disk('public');
        $evidence = collect($evidencePaths)
            ->filter(fn (mixed $path): bool => is_string($path) && $path !== '' && $disk->exists($path))
            ->map(fn (string $path): array => [
                'path' => $path,
                'url' => PublicMediaController::url($path),
            ])
            ->values()
            ->all();

        return Inertia::render('pengusahaan/k3/patrol-security/index', [
            // Tarik dari Input K3 (user, 2026-12-11): loaded only on request.
            'project_pull' => Inertia::optional(fn (): ?array => UlReportScope::run($induk, fn (): ?array => app(PengusahaanProjectPull::class)->for('patrol-security', $induk, $year, $month))),
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'filters' => [
                'unit_id' => $induk->id,
                'month' => $month,
                'year' => $year,
            ],
            'days_in_month' => $daysInMonth,
            'sundays' => $sundays,
            'options' => [
                'units' => $options->all(),
                'years' => range($now->year - 3, $now->year + 1),
            ],
            'record' => [
                'judul' => $judul,
                'catatan' => $catatan,
                'evidence' => $evidence,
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

        [$induk, , $ulLabel, $ulUnitIds] = $this->resolvePengusahaanUl($request, $user, requireParam: true);

        if ($request->filled('items_json')) {
            $decoded = json_decode((string) $request->input('items_json'), true);
            if (is_array($decoded)) {
                $request->merge(['items' => $decoded]);
            }
        }

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'judul' => ['nullable', 'string', 'max:150'],
            'catatan' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.lokasi_kode' => ['required', 'string', 'max:50'],
            'items.*.lokasi_nama' => ['nullable', 'string', 'max:150'],
            'items.*.scans' => ['nullable', 'array'],
            'items.*.scans.*' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'items.*.total' => ['nullable', 'integer', 'min:0'],
            'items.*.persentase' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.sort_order' => ['nullable', 'integer'],
            'keep_evidence' => ['nullable', 'array', 'max:'.self::MAX_EVIDENCE],
            'keep_evidence.*' => ['string', 'max:255'],
            'evidence_files' => ['nullable', 'array', 'max:'.self::MAX_EVIDENCE],
            'evidence_files.*' => ['image', 'max:5120'],
        ]);

        $daysInMonth = Carbon::createFromDate((int) $validated['year'], (int) $validated['month'], 1)->daysInMonth;
        $removedEvidence = [];
        $otherIds = $this->otherUlUnitIds($induk);

        // The month's patroli needs a foto eviden (user, 2026-12-28).
        $scans = fn (string $kode, mixed $days): array => array_map(
            fn (int|string $day): string => "{$kode}:{$day}",
            array_keys(array_filter(is_array($days) ? $days : [], fn ($count): bool => (int) $count > 0)),
        );
        $filled = collect($validated['items'])->flatMap(fn (array $item): array => $scans($item['lokasi_kode'], $item['scans'] ?? []))->all();
        if ($filled !== []) {
            $records = K3PengusahaanPatrolSecurity::query()->with('items')->whereIn('unit_id', $ulUnitIds)
                ->where('year', $validated['year'])->where('month', $validated['month'])->get();
            $savedPhotos = $records->pluck('evidence')->flatten()->filter()->all();
            $hasUploads = array_filter((array) $request->file('evidence_files', [])) !== [];
            $kept = $request->has('keep_evidence') || $hasUploads
                ? array_filter((array) ($validated['keep_evidence'] ?? []), fn (mixed $path): bool => is_string($path)
                    && collect($ulUnitIds)->contains(fn (int $id): bool => str_starts_with($path, "k3/patrol/{$id}/")) && Storage::disk('public')->exists($path))
                : $savedPhotos;
            $before = $records->flatMap->items->flatMap(fn (K3PengusahaanPatrolSecurityItem $item): array => $scans((string) $item->lokasi_kode, $item->scans))->all();
            (new RequiredEvidence(EvidenceInput::K3PatrolSecurity))
                ->photo('evidence_files', 'foto patroli bulan ini', $kept !== [] || $hasUploads, $savedPhotos === [] && RequiredEvidence::nothingNew($filled, $before))
                ->validate();
        }

        DB::transaction(function () use ($validated, $induk, $ulUnitIds, $otherIds, $ulLabel, $user, $request, $daysInMonth, &$removedEvidence): void {
            $oldEvidence = K3PengusahaanPatrolSecurity::query()
                ->whereIn('unit_id', $ulUnitIds)
                ->where('year', $validated['year'])
                ->where('month', $validated['month'])
                ->get(['evidence'])
                ->pluck('evidence')
                ->flatten()
                ->filter(fn (mixed $p): bool => is_string($p) && $p !== '')
                ->unique()
                ->values()
                ->all();

            $uploads = array_values(array_filter(
                (array) $request->file('evidence_files', []),
                fn ($file): bool => $file instanceof UploadedFile,
            ));

            if ($request->has('keep_evidence') || $uploads !== [] || $request->has('evidence_files')) {
                $allowedPrefixes = array_map(fn (int $id): string => "k3/patrol/{$id}/", $ulUnitIds);
                $kept = array_values(array_filter(
                    (array) ($validated['keep_evidence'] ?? []),
                    fn (mixed $path): bool => is_string($path)
                        && collect($allowedPrefixes)->contains(fn (string $p): bool => str_starts_with($path, $p))
                        && Storage::disk('public')->exists($path),
                ));
                $room = max(0, self::MAX_EVIDENCE - count($kept));
                foreach (array_slice($uploads, 0, $room) as $file) {
                    $kept[] = $file->store("k3/patrol/{$induk->id}", 'public');
                }
                $newEvidence = array_slice(array_values(array_unique($kept)), 0, self::MAX_EVIDENCE);
                $removedEvidence = array_values(array_diff($oldEvidence, $newEvidence));
            } else {
                $newEvidence = $oldEvidence;
            }

            $record = K3PengusahaanPatrolSecurity::updateOrCreate(
                [
                    'unit_id' => $induk->id,
                    'year' => $validated['year'],
                    'month' => $validated['month'],
                ],
                [
                    'judul' => $validated['judul'] ?? 'PATROL CHECK SECURITY',
                    'catatan' => $validated['catatan'] ?? null,
                    'evidence' => $newEvidence ?: null,
                    'input_by' => $user->id,
                ]
            );

            $record->items()->delete();

            $this->cleanupSiblingUnitHeaders(K3PengusahaanPatrolSecurity::class, $otherIds, [
                'year' => $validated['year'],
                'month' => $validated['month'],
            ]);

            $computedTotals = array_map(function (array $item) use ($daysInMonth): array {
                $rawScans = is_array($item['scans'] ?? null) ? $item['scans'] : [];
                $scans = [];
                $total = 0;
                foreach ($rawScans as $day => $count) {
                    $dayInt = (int) $day;
                    if ($dayInt < 1 || $dayInt > $daysInMonth) {
                        continue;
                    }
                    $val = max(0, (int) ($count ?? 0));
                    $scans[(string) $dayInt] = $val;
                    $total += $val;
                }

                return ['scans' => $scans, 'total' => $total];
            }, $validated['items']);

            $grandTotal = array_sum(array_column($computedTotals, 'total'));

            $itemsToCreate = array_map(function (array $item, int $idx) use ($computedTotals, $grandTotal): array {
                $total = $computedTotals[$idx]['total'];
                $persentase = $grandTotal > 0 ? round(($total / $grandTotal) * 100, 2) : 0.0;

                return [
                    'lokasi_kode' => $item['lokasi_kode'],
                    'lokasi_nama' => $item['lokasi_nama'] ?? $item['lokasi_kode'],
                    'scans' => $computedTotals[$idx]['scans'],
                    'total' => $total,
                    'persentase' => $persentase,
                    'sort_order' => $item['sort_order'] ?? $idx,
                ];
            }, $validated['items'], array_keys($validated['items']));

            $record->items()->createMany($itemsToCreate);

            $this->activityLogger->log(
                ActivityEvent::Created,
                "Menyimpan patrol check security unit {$ulLabel} periode {$validated['month']}/{$validated['year']} dengan ".count($itemsToCreate).' titik lokasi.',
                $record,
                unit: $induk->id,
            );
        });

        if ($removedEvidence !== []) {
            Storage::disk('public')->delete($removedEvidence);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data patrol check security berhasil disimpan.']);

        return redirect()->back();
    }
}
