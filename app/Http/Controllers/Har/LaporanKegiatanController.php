<?php

namespace App\Http\Controllers\Har;

use App\Enums\ActivityEvent;
use App\Enums\EvidenceInput;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Concerns\ResolvesPengusahaanUl;
use App\Http\Controllers\Controller;
use App\Models\HarLaporanKegiatan;
use App\Models\Machine;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Har\KegiatanP0P5Realisasi;
use App\Support\JadwalPdf;
use App\Support\RequiredEvidence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akses 2 — Laporan Kegiatan Pemeliharaan Mesin Pembangkit and
 * Laporan Kegiatan Pemeliharaan Listrik & Kontrol Pembangkit
 * (FMKD-314-10.3.3-A3). A report month holds numbered entries; saving a report
 * replaces its entries for the UL & month.
 *
 * Akses per pembangkit (user, 2026-12-16): each entry carries the unit it
 * belongs to (`source_unit_id`). The TL (and every holder of
 * har.pengusahaan.view) sees the whole UL; Harmes / Harlist / Koordinator
 * Pemeliharaan (only har.lapangan.laporan_kegiatan) see, pick and save only
 * their own unit's entries and machines — saving never touches another unit's
 * entries.
 */
class LaporanKegiatanController extends Controller
{
    use AuthorizesFieldInput, RendersReportPdf, ResolvesPengusahaanUl;

    private const DOCUMENT = ['number' => 'FMKD-314-10.3.3-A3', 'revision' => '01', 'date' => '31 JULI 2024'];

    /** Eviden foto per kegiatan (user, 2026-12-11). */
    public const MAX_PHOTOS = 6;

    private const PHOTO_DIR = 'har-laporan-kegiatan';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly KegiatanP0P5Realisasi $p0p5Realisasi,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $options, , $ulUnitIds] = $this->resolvePengusahaanUl($request, $user, forbidForeign: true);
        $ownUnitIds = $this->ownUnitIds($user, $ulUnitIds);
        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $year = (int) ($request->integer('year') ?: $now->year);

        $entries = $this->monthEntries($ulUnitIds, $ownUnitIds, $month, $year);

        return Inertia::render('pengusahaan/har/laporan-kegiatan/index', [
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'reports' => [
                HarLaporanKegiatan::MESIN => $this->entries($entries->get(HarLaporanKegiatan::MESIN)),
                HarLaporanKegiatan::LISTRIK => $this->entries($entries->get(HarLaporanKegiatan::LISTRIK)),
            ],
            'machines' => $this->machineNames($ownUnitIds ?? $ulUnitIds),
            // Harmes / Harlist / Koordinator: only their own pembangkit (null = the whole UL, TL).
            'scope_units' => $ownUnitIds === null ? null : Unit::query()->whereIn('id', $ownUnitIds)->orderBy('name')->pluck('name')->all(),
            'document' => self::DOCUMENT,
            'options' => [
                'units' => $options->all(),
                'years' => range($now->year - 3, $now->year + 1),
            ],
            'can_write' => $this->canWrite($user),
        ]);
    }

    /**
     * The old Log Kegiatan input, merged into this page (user, 2026-12-23): its
     * links open the same unit & month here, or the Input Pemeliharaan menu
     * for an account that may not open this page (Project Leader).
     */
    public function fromLogKegiatan(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::HarInputView, PermissionName::HarLapanganActivity), 403);

        return $this->canView($user)
            ? to_route('har.pengusahaan.laporan-kegiatan.index', $request->only(['unit_id', 'month', 'year']))
            : to_route('har.input.index');
    }

    /** Both reports, one page set each; `category` prints one. The same entries the page shows. */
    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [, , $ulLabel, $ulUnitIds] = $this->resolvePengusahaanUl($request, $user, forbidForeign: true);
        $ownUnitIds = $this->ownUnitIds($user, $ulUnitIds);
        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = (int) ($request->integer('year') ?: $now->year);
        $entries = $this->monthEntries($ulUnitIds, $ownUnitIds, $month, $year);

        $sheets = collect([
            HarLaporanKegiatan::MESIN => ['name' => 'Pemeliharaan Mesin', 'title' => 'LAPORAN KEGIATAN PEMELIHARAAN MESIN PEMBANGKIT', 'sr_label' => 'NO. SR', 'wo_label' => 'NO. WO'],
            HarLaporanKegiatan::LISTRIK => ['name' => 'Pemeliharaan Listrik & Kontrol', 'title' => 'LAPORAN KEGIATAN PEMELIHARAAN LISTRIK & KONTROL PEMBANGKIT', 'sr_label' => 'NO. BA', 'wo_label' => 'NO. SPKI'],
        ])
            ->when(in_array($request->query('category'), [HarLaporanKegiatan::MESIN, HarLaporanKegiatan::LISTRIK], true), fn (Collection $all): Collection => $all->only([$request->query('category')]))
            ->map(fn (array $sheet, string $category): array => [
                ...$sheet,
                'title' => $sheet['title'].' BULAN '.JadwalPdf::monthName($month).' '.$year,
                'entries' => $this->entries($entries->get($category)),
            ])
            ->values()
            ->all();

        return $this->streamReportPdf($request, 'har.pengusahaan.laporan-kegiatan-pdf', [
            'sheets' => $sheets,
            'unitLabel' => strtoupper($ulLabel),
            'document' => self::DOCUMENT,
            ...JadwalPdf::harLogos(),
        ], sprintf('Laporan_Kegiatan_Pemeliharaan_%s_%02d_%d.pdf', str_replace(' ', '_', $ulLabel), $month, $year), 'landscape');
    }

    /**
     * The month's entries per category, in report order.
     *
     * @param  list<int>  $ulUnitIds
     * @param  list<int>|null  $ownUnitIds
     * @return Collection<string, Collection<int, HarLaporanKegiatan>>
     */
    private function monthEntries(array $ulUnitIds, ?array $ownUnitIds, int $month, int $year): Collection
    {
        return HarLaporanKegiatan::query()
            ->whereIn('unit_id', $ulUnitIds)->where('year', $year)->where('month', $month)
            ->when($ownUnitIds !== null, fn ($query) => $query->whereIn('source_unit_id', $ownUnitIds))
            ->orderBy('unit_id')->orderBy('sort_order')->orderBy('id')
            ->get()
            ->groupBy('category');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        [$induk, , $ulLabel, $ulUnitIds] = $this->resolvePengusahaanUl($request, $user, requireParam: true);
        $ownUnitIds = $this->ownUnitIds($user, $ulUnitIds);
        // A machine already on one of their saved entries stays valid (e.g. one that is no longer active).
        $ownMachines = $ownUnitIds === null ? null : [
            ...$this->machineNames($ownUnitIds), 'UMUM',
            ...HarLaporanKegiatan::query()->whereIn('unit_id', $ulUnitIds)->whereIn('source_unit_id', $ownUnitIds)
                ->where('year', $request->integer('year'))->where('month', $request->integer('month'))
                ->pluck('groups')->flatten(1)->pluck('mesin')->filter()->unique()->all(),
        ];

        $validated = $request->validate([
            'category' => ['required', Rule::in([HarLaporanKegiatan::MESIN, HarLaporanKegiatan::LISTRIK])],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'entries' => ['present', 'array', 'max:200'],
            'entries.*.id' => ['nullable', 'integer'],
            'entries.*.activity_date' => ['nullable', 'date'],
            'entries.*.groups' => ['required', 'array', 'min:1', 'max:20'],
            // Harmes / Harlist / Koordinator pick only their own pembangkit's machines.
            'entries.*.groups.*.mesin' => ['nullable', 'string', 'max:100', ...($ownMachines === null ? [] : [Rule::in($ownMachines)])],
            'entries.*.groups.*.judul' => ['nullable', 'string', 'max:255'],
            'entries.*.groups.*.jenis_har' => ['nullable', 'string', 'max:50'],
            'entries.*.groups.*.uraian' => ['nullable', 'array', 'max:50'],
            'entries.*.groups.*.uraian.*' => ['nullable', 'string', 'max:500'],
            'entries.*.hasil_pekerjaan' => ['nullable', 'string', 'max:255'],
            'entries.*.photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'entries.*.photos.*' => ['string', 'max:255'],
            'entries.*.new_photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'entries.*.new_photos.*' => ['image', 'max:5120'],
            ...collect(['material_nama', 'material_no_part', 'jumlah', 'data', 'no_lh05', 'no_sr_ba', 'no_tug9', 'no_wo_spki'])
                ->mapWithKeys(fn (string $field): array => ["entries.*.{$field}" => ['nullable', 'string', 'max:2000']])
                ->all(),
        ]);

        $category = $validated['category'];
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];

        $existing = HarLaporanKegiatan::query()
            ->whereIn('unit_id', $ulUnitIds)->where('category', $category)->where('year', $year)->where('month', $month)
            ->when($ownUnitIds !== null, fn ($query) => $query->whereIn('source_unit_id', $ownUnitIds));
        // Each entry keeps its pembangkit: the one it was saved with, else the unit of its machines.
        $previousSources = $existing->clone()->pluck('source_unit_id', 'id');
        $unitByMachine = $this->unitsByMachine($ownUnitIds ?? $ulUnitIds);
        // Only photos of this UL report may be kept; anything else sent back is ignored.
        $savedPhotos = $existing->clone()->pluck('photos')->flatten()->filter()->unique()->values()->all();
        $entries = array_values($validated['entries']);
        // Every kegiatan needs a foto eviden (user, 2026-12-28).
        $evidence = new RequiredEvidence(EvidenceInput::HarLaporanKegiatan);
        $savedWithout = $existing->clone()->get(['id', 'photos'])->filter(fn (HarLaporanKegiatan $entry): bool => empty($entry->photos))->modelKeys();
        foreach ($entries as $index => $entry) {
            $judul = collect($entry['groups'])->flatMap(fn (array $group): array => [$group['judul'] ?? null, $group['mesin'] ?? null, ...($group['uraian'] ?? [])])
                ->map(fn (?string $text): string => trim((string) $text))->first(fn (string $text): bool => $text !== '');
            if ($judul === null && empty($entry['activity_date'])) {
                continue;
            }
            $evidence->photo(
                "entries.{$index}.photos",
                'kegiatan no. '.($index + 1).($judul === null ? '' : ' ('.Str::limit($judul, 40).')'),
                array_intersect($entry['photos'] ?? [], $savedPhotos) !== [] || ! empty($request->file("entries.{$index}.new_photos")),
                in_array((int) ($entry['id'] ?? 0), $savedWithout, true),
            );
        }
        $evidence->validate();

        $stored = [];
        $photosByEntry = [];
        foreach ($entries as $index => $entry) {
            $kept = array_values(array_intersect(array_unique($entry['photos'] ?? []), $savedPhotos));
            $added = [];
            foreach (array_slice($request->file("entries.{$index}.new_photos") ?? [], 0, max(0, self::MAX_PHOTOS - count($kept))) as $file) {
                $added[] = $stored[] = $file->store(self::PHOTO_DIR, 'public');
            }
            $photosByEntry[$index] = [...$kept, ...$added];
        }

        // Every tanggal this save can touch: those saved before and those sent now.
        $dates = $existing->clone()->pluck('activity_date')->merge(array_column($entries, 'activity_date'))->filter()
            ->map(fn ($date): string => Carbon::parse($date)->toDateString())->unique()->values()->all();

        try {
            $realisasi = DB::transaction(function () use ($entries, $photosByEntry, $existing, $induk, $category, $month, $year, $user, $previousSources, $unitByMachine, $ownUnitIds, $ulUnitIds, $dates): array {
                $codesBefore = $this->p0p5Realisasi->codes($ulUnitIds, $dates);
                $existing->clone()->delete();

                foreach ($entries as $index => $entry) {
                    HarLaporanKegiatan::query()->create([
                        'unit_id' => $induk->id,
                        'source_unit_id' => $this->sourceUnit($entry, $previousSources, $unitByMachine, $ownUnitIds),
                        'category' => $category,
                        'year' => $year,
                        'month' => $month,
                        'sort_order' => $index,
                        'activity_date' => $entry['activity_date'] ?? null,
                        'groups' => collect($entry['groups'])->map(fn (array $group): array => [
                            'mesin' => trim((string) ($group['mesin'] ?? '')),
                            'judul' => trim((string) ($group['judul'] ?? '')),
                            'jenis_har' => trim((string) ($group['jenis_har'] ?? '')),
                            'uraian' => collect($group['uraian'] ?? [])
                                ->map(fn ($line): string => trim((string) $line))
                                ->filter(fn (string $line): bool => $line !== '')
                                ->values()
                                ->all(),
                        ])->values()->all(),
                        'hasil_pekerjaan' => $this->text($entry['hasil_pekerjaan'] ?? null),
                        'material_nama' => $this->text($entry['material_nama'] ?? null),
                        'material_no_part' => $this->text($entry['material_no_part'] ?? null),
                        'jumlah' => $this->text($entry['jumlah'] ?? null),
                        'data' => $this->text($entry['data'] ?? null),
                        'no_lh05' => $this->text($entry['no_lh05'] ?? null),
                        'no_sr_ba' => $this->text($entry['no_sr_ba'] ?? null),
                        'no_tug9' => $this->text($entry['no_tug9'] ?? null),
                        'no_wo_spki' => $this->text($entry['no_wo_spki'] ?? null),
                        'photos' => $photosByEntry[$index] === [] ? null : $photosByEntry[$index],
                        'input_by' => $user->id,
                    ]);
                }

                // A picked P0 - P5 is the realisasi of the Jadwal P0 - P5 (user, 2026-12-23).
                return $this->p0p5Realisasi->apply($codesBefore, $this->p0p5Realisasi->codes($ulUnitIds, $dates), $user->id);
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($stored);

            throw $e;
        }

        // Photos removed from the report are deleted from the disk.
        $removed = array_diff($savedPhotos, array_merge(...array_values($photosByEntry ?: [[]])));
        if ($removed !== []) {
            Storage::disk('public')->delete(array_values($removed));
        }

        $label = $category === HarLaporanKegiatan::MESIN ? 'Mesin' : 'Listrik & Kontrol';
        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Laporan Kegiatan Pemeliharaan {$label} {$ulLabel} {$month}/{$year}",
            $induk,
            unit: $induk->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Laporan Kegiatan Pemeliharaan {$label} disimpan.".$this->realisasiNote($realisasi)]);

        return back();
    }

    /**
     * What the save did in the Jadwal P0 - P5, for the toast.
     *
     * @param  array{recorded: list<string>, kept: list<string>}  $realisasi
     */
    private function realisasiNote(array $realisasi): string
    {
        $list = fn (array $cells): string => implode(', ', array_slice($cells, 0, 3)).(count($cells) > 3 ? ' dan '.(count($cells) - 3).' lainnya' : '');

        return ($realisasi['recorded'] === [] ? '' : ' Realisasi Jadwal P0 - P5 tercatat: '.$list($realisasi['recorded']).'.')
            .($realisasi['kept'] === [] ? '' : ' Realisasi di jadwal tetap, karena sudah diisi kode lain: '.$list($realisasi['kept']).'.');
    }

    /**
     * @param  iterable<int, HarLaporanKegiatan>|null  $entries
     * @return list<array<string, mixed>>
     */
    private function entries(?iterable $entries): array
    {
        return collect($entries ?? [])->map(fn (HarLaporanKegiatan $entry): array => [
            'id' => $entry->id,
            'activity_date' => $entry->activity_date?->format('Y-m-d') ?? '',
            'groups' => $entry->groups,
            'hasil_pekerjaan' => (string) $entry->hasil_pekerjaan,
            'material_nama' => (string) $entry->material_nama,
            'material_no_part' => (string) $entry->material_no_part,
            'jumlah' => (string) $entry->jumlah,
            'data' => (string) $entry->data,
            'no_lh05' => (string) $entry->no_lh05,
            'no_sr_ba' => (string) $entry->no_sr_ba,
            'no_tug9' => (string) $entry->no_tug9,
            'no_wo_spki' => (string) $entry->no_wo_spki,
            'photos' => collect($entry->photos ?? [])->map(fn (string $path): array => [
                'path' => $path,
                'url' => Storage::disk('public')->url($path),
            ])->values()->all(),
        ])->values()->all();
    }

    /**
     * The pembangkit of a saved entry: the one it had (by id), else the single
     * unit owning its machines; a restricted user's entry always stays in
     * their own unit(s).
     *
     * @param  array<string, mixed>  $entry
     * @param  Collection<int, int|null>  $previousSources
     * @param  array<string, list<int>>  $unitByMachine
     * @param  list<int>|null  $ownUnitIds
     */
    private function sourceUnit(array $entry, Collection $previousSources, array $unitByMachine, ?array $ownUnitIds): ?int
    {
        $previous = isset($entry['id']) ? $previousSources->get((int) $entry['id']) : null;
        if ($previous !== null) {
            return (int) $previous;
        }

        $candidates = collect($entry['groups'] ?? [])
            ->map(fn (array $group): string => mb_strtoupper(trim((string) ($group['mesin'] ?? ''))))
            ->reject(fn (string $name): bool => $name === '' || $name === 'UMUM')
            ->map(fn (string $name): array => $unitByMachine[$name] ?? [])
            ->reduce(fn (?array $carry, array $units): array => $carry === null ? $units : array_values(array_intersect($carry, $units)));

        return match (true) {
            $candidates !== null && count($candidates) === 1 => $candidates[0],
            $ownUnitIds !== null => $candidates[0] ?? $ownUnitIds[0],
            default => null,
        };
    }

    /**
     * The units the user is limited to: null for the TL / Staf / Manager
     * (har.pengusahaan.view: the whole UL); for Harmes / Harlist / Koordinator
     * their own assigned units of the UL.
     *
     * @param  list<int>  $ulUnitIds
     * @return list<int>|null
     */
    private function ownUnitIds(User $user, array $ulUnitIds): ?array
    {
        if ($user->isSuperAdmin() || $user->hasPermissionTo(PermissionName::HarPengusahaanView)) {
            return null;
        }

        $ulUnitIds = array_map('intval', $ulUnitIds);
        $own = array_values(array_filter($ulUnitIds, fn (int $unitId): bool => $user->isAssignedToUnit($unitId)));
        if ($own === [] && in_array((int) $user->employee?->unit_id, $ulUnitIds, true)) {
            $own = [(int) $user->employee->unit_id];
        }
        abort_if($own === [], 403, 'Akun Anda belum ditugaskan pada pembangkit di UL ini.');

        return $own;
    }

    /**
     * @param  list<int>  $unitIds
     * @return list<string>
     */
    private function machineNames(array $unitIds): array
    {
        return Machine::query()
            ->whereIn('unit_id', $unitIds)->where('is_active', true)
            ->orderBy('unit_id')->orderBy('name')
            ->pluck('name')->unique()->values()->all();
    }

    /**
     * Upper-cased machine name => the units holding a machine of that name.
     *
     * @param  list<int>  $unitIds
     * @return array<string, list<int>>
     */
    private function unitsByMachine(array $unitIds): array
    {
        return Machine::query()->whereIn('unit_id', $unitIds)->where('is_active', true)->get(['unit_id', 'name'])
            ->groupBy(fn (Machine $machine): string => mb_strtoupper(trim((string) $machine->name)))
            ->map(fn ($machines): array => $machines->pluck('unit_id')->map(fn ($id): int => (int) $id)->unique()->values()->all())
            ->all();
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function canView(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::HarPengusahaanView, PermissionName::HarLapanganLaporanKegiatan);
    }

    private function canWrite(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::HarPengusahaanWrite, PermissionName::HarLapanganLaporanKegiatan);
    }
}
