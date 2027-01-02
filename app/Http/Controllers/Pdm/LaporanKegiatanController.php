<?php

namespace App\Http\Controllers\Pdm;

use App\Enums\ActivityEvent;
use App\Enums\EvidenceInput;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\PdmLaporanKegiatan;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\RequiredEvidence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Laporan Kegiatan PdM (user, 2026-12-11) — PdM's own activity report, for now
 * the same form as the Laporan Kegiatan Pemeliharaan (Har\LaporanKegiatanController,
 * FMKD-314-10.3.3-A3) but its own data, gated by pdm.input.*. A report month holds numbered entries; saving a report
 * replaces its entries for the unit & month.
 */
class LaporanKegiatanController extends Controller
{
    private const DOCUMENT = ['number' => 'FMKD-314-10.3.3-A3', 'revision' => '01', 'date' => '31 JULI 2024'];

    /** Eviden foto per kegiatan (user, 2026-12-11). */
    public const MAX_PHOTOS = 6;

    private const PHOTO_DIR = 'pdm-laporan-kegiatan';

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        $units = Unit::query()->visibleTo($user)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $year = (int) ($request->integer('year') ?: $now->year);

        $entries = PdmLaporanKegiatan::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->groupBy('category');

        return Inertia::render('pdm/input/laporan-kegiatan/index', [
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'reports' => [
                PdmLaporanKegiatan::MESIN => $this->entries($entries->get(PdmLaporanKegiatan::MESIN)),
                PdmLaporanKegiatan::LISTRIK => $this->entries($entries->get(PdmLaporanKegiatan::LISTRIK)),
            ],
            'machines' => Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->pluck('name')->all(),
            'document' => self::DOCUMENT,
            'options' => [
                'units' => $units->all(),
                'years' => range($now->year - 3, $now->year + 1),
            ],
            'can_write' => $this->canWrite($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $validated = $request->validate([
            'category' => ['required', Rule::in([PdmLaporanKegiatan::MESIN, PdmLaporanKegiatan::LISTRIK])],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'entries' => ['present', 'array', 'max:200'],
            'entries.*.id' => ['nullable', 'integer'],
            'entries.*.activity_date' => ['nullable', 'date'],
            'entries.*.groups' => ['required', 'array', 'min:1', 'max:20'],
            'entries.*.groups.*.mesin' => ['nullable', 'string', 'max:100'],
            'entries.*.groups.*.judul' => ['nullable', 'string', 'max:255'],
            'entries.*.groups.*.jenis_har' => ['nullable', 'string', 'max:50'],
            'entries.*.groups.*.uraian' => ['nullable', 'array', 'max:50'],
            'entries.*.groups.*.uraian.*' => ['nullable', 'string', 'max:500'],
            'entries.*.hasil_pekerjaan' => ['nullable', 'string', 'max:100'],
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

        $existing = PdmLaporanKegiatan::query()
            ->where('unit_id', $unit->id)->where('category', $category)->where('year', $year)->where('month', $month);
        // Only photos of this report may be kept; anything else sent back is ignored.
        $savedPhotos = $existing->clone()->pluck('photos')->flatten()->filter()->unique()->values()->all();
        $entries = array_values($validated['entries']);
        // Every kegiatan needs a foto eviden (user, 2026-12-28).
        $evidence = new RequiredEvidence(EvidenceInput::PdmLaporanKegiatan);
        $savedWithout = $existing->clone()->get(['id', 'photos'])->filter(fn (PdmLaporanKegiatan $entry): bool => empty($entry->photos))->modelKeys();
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

        try {
            DB::transaction(function () use ($entries, $photosByEntry, $existing, $unit, $category, $month, $year, $user): void {
                $existing->clone()->delete();

                foreach ($entries as $index => $entry) {
                    PdmLaporanKegiatan::query()->create([
                        'unit_id' => $unit->id,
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

        $label = $category === PdmLaporanKegiatan::MESIN ? 'Mesin' : 'Listrik & Kontrol';
        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan Laporan Kegiatan PdM {$label} {$unit->name} {$month}/{$year}",
            $unit,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Laporan Kegiatan PdM {$label} disimpan."]);

        return back();
    }

    /**
     * @param  iterable<int, PdmLaporanKegiatan>|null  $entries
     * @return list<array<string, mixed>>
     */
    private function entries(?iterable $entries): array
    {
        return collect($entries ?? [])->map(fn (PdmLaporanKegiatan $entry): array => [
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

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function canView(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::PdmInputView);
    }

    private function canWrite(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::PdmInputWrite);
    }
}
