<?php

namespace App\Http\Controllers\Har;

use App\Enums\ActivityEvent;
use App\Enums\EvidenceInput;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PublicMediaController;
use App\Models\HarLembarMeta;
use App\Models\HarLembarRow;
use App\Models\Machine;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\HarLembar\HarLembar;
use App\Support\HarLembar\HarLembars;
use App\Support\HarLembar\PatrolCheckPemeliharaanLembar;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use App\Support\PdfPhoto;
use App\Support\RequiredEvidence;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lembar matriks Modul HAR yang didefinisikan di App\Support\HarLembar —
 * Jadwal Inventarisasi Tools & Material, Jadwal Pemeriksaan Instalasi
 * Blackstart (tahunan), Laporan Patrol Check Pemeliharaan (per mesin).
 * Tiap lembar punya halaman sendiri: resources/js/pages/har/{menu}/{key}/index.tsx.
 */
class LembarController extends Controller
{
    use AuthorizesFieldInput;

    public const MAX_EVIDENCE = 6;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request, string $lembar): Response
    {
        $definition = $this->definition($lembar);
        $user = $request->user();
        $this->authorizeView($user, $definition);
        [$units, $unit, $month, $year] = $this->target($request);
        [$machines, $machine] = $this->machine($definition, $unit, $request);

        $saved = $this->savedRows($definition, $unit, $month, $year, $machine);
        $presentedSaved = $this->present($saved);
        // Items per machine (Template Patrol Check Pemeliharaan); a month saved earlier keeps its own format.
        $definition = $definition->forMachine($machine, $presentedSaved);
        $rows = $saved->isNotEmpty()
            ? ($definition->fixedItems() ? $this->mergeWithDefaults($definition, $presentedSaved) : $presentedSaved)
            : $definition->defaultRows();
        $canManageItems = ! $definition->fixedItems() && $user->hasPermissionTo(PermissionName::HarInputWrite);
        $meta = $this->meta($definition, $unit, $month, $year, $machine);
        $supportsEvidence = $definition->key() === 'patrol-check-pemeliharaan';

        return Inertia::render("har/{$definition->menu()}/{$definition->key()}/index", [
            'lembar' => $definition->toArray($month, $year),
            'kop_lines' => $definition->kopLines($unit->name, $month, $year),
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year, 'machine_id' => $machine?->id],
            'options' => [
                'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->all(),
                'years' => range((int) now()->year - 3, (int) now()->year + 1),
                'machines' => $machines->map(fn (Machine $m): array => ['id' => $m->id, 'name' => $m->name])->values()->all(),
            ],
            'rows' => $rows,
            'catatan' => (string) $meta?->catatan,
            'evidence' => $supportsEvidence ? $this->presentEvidence((array) ($meta?->evidence ?? []), embed: false) : [],
            'supports_evidence' => $supportsEvidence,
            'summary' => $saved->isNotEmpty() ? $definition->summary($rows, $month, $year) : null,
            'has_saved' => $saved->isNotEmpty() || ($supportsEvidence && ! empty($meta?->evidence)),
            'can_write' => $this->allowsFieldInput($user, PermissionName::HarInputWrite, $definition->fieldPermission()),
            'can_manage_items' => $canManageItems,
        ]);
    }

    public function store(Request $request, string $lembar): RedirectResponse
    {
        $definition = $this->definition($lembar);
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::HarInputWrite, $definition->fieldPermission()), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        if ($request->filled('rows_json')) {
            $decoded = json_decode((string) $request->input('rows_json'), true);
            if (is_array($decoded)) {
                $request->merge(['rows' => $decoded]);
            }
        }

        $validated = $request->validate([
            'unit_id' => ['required', 'integer'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'machine_id' => [$definition->perMachine() ? 'required' : 'nullable', 'integer'],
            'rows' => ['present', 'array', 'max:300'],
            'rows.*' => ['array'],
            'rows.*.section' => ['nullable', 'string', 'max:50'],
            'rows.*.fields' => ['nullable', 'array'],
            'rows.*.fields.*' => ['nullable', 'max:255'],
            'rows.*.cells' => ['nullable', 'array'],
            'rows.*.findings' => ['nullable', 'array'],
            'rows.*.findings.*' => ['nullable', 'array'],
            'rows.*.findings.*.catatan' => ['nullable', 'string', 'max:500'],
            'rows.*.findings.*.tindak_lanjut' => ['nullable', 'string', 'in:,flm,cm'],
            'rows.*.findings.*.eviden' => ['nullable', 'string', 'max:255'],
            'finding_files' => ['nullable', 'array'],
            'finding_files.*' => ['nullable', 'array'],
            'finding_files.*.*' => ['nullable', 'image', 'max:10240'],
            'catatan' => ['nullable', 'string', 'max:3000'],
            'keep_evidence' => ['nullable', 'array', 'max:'.self::MAX_EVIDENCE],
            'keep_evidence.*' => ['string', 'max:255'],
            'evidence_files' => ['nullable', 'array', 'max:'.self::MAX_EVIDENCE],
            'evidence_files.*' => ['image', 'max:5120'],
        ]);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $machine = $definition->perMachine()
            ? Machine::query()->where('unit_id', $unit->id)->findOrFail((int) $validated['machine_id'])
            : null;
        $period = $this->period($definition, $unit, $month, $year, $machine);
        $supportsEvidence = $definition->key() === 'patrol-check-pemeliharaan';
        $previousRows = HarLembarRow::query()->where($period)->orderBy('sort_order')->orderBy('id')->get();
        $definition = $definition->forMachine($machine, $this->present($previousRows));

        if ($supportsEvidence) {
            $this->requirePhotos($request, $definition, $validated, $previousRows, $period, $unit, $month, $year);
        }

        $oldFindingPhotos = [];
        $newFindingPhotos = [];
        if ($definition->hasFindings()) {
            $oldFindingPhotos = $this->findingPhotos($previousRows->pluck('findings')->all());
            $validated['rows'] = $this->attachFindingPhotos($request, $validated['rows'], $unit, $oldFindingPhotos, $newFindingPhotos);
        }

        $clean = array_values(array_filter(array_map(
            fn (array $row): ?array => $definition->sanitize($row, $month, $year),
            $validated['rows'],
        )));

        $removedEvidence = [];
        DB::transaction(function () use ($period, $clean, $definition, $validated, $user, $request, $unit, $supportsEvidence, &$removedEvidence): void {
            HarLembarRow::query()->where($period)->delete();
            foreach ($clean as $index => $row) {
                HarLembarRow::query()->create([...$period, ...$row, 'sort_order' => $index, 'input_by' => $user->id]);
            }

            if ($definition->noteLabel() !== null || $supportsEvidence) {
                $existingMeta = HarLembarMeta::query()->where($period)->first();
                $oldEvidence = array_values(array_filter((array) ($existingMeta?->evidence ?? []), 'is_string'));

                if ($supportsEvidence) {
                    $uploads = array_values(array_filter(
                        (array) $request->file('evidence_files', []),
                        fn ($file): bool => $file instanceof UploadedFile,
                    ));
                    $hasKeepKey = $request->has('keep_evidence') || $uploads !== [] || $request->has('evidence_files');
                    $kept = $hasKeepKey
                        ? $this->filterKeptEvidence((array) ($validated['keep_evidence'] ?? []), $unit->id)
                        : $oldEvidence;
                    $room = max(0, self::MAX_EVIDENCE - count($kept));
                    foreach (array_slice($uploads, 0, $room) as $file) {
                        $stored = $file->store("har-lembar/{$unit->id}", 'public');
                        if (is_string($stored) && $stored !== '') {
                            $kept[] = $stored;
                        }
                    }
                    $newEvidence = array_slice(array_values(array_unique($kept)), 0, self::MAX_EVIDENCE);
                    $removedEvidence = array_values(array_diff($oldEvidence, $newEvidence));
                } else {
                    $newEvidence = $oldEvidence;
                }

                HarLembarMeta::query()->updateOrCreate($period, [
                    'catatan' => $validated['catatan'] ?? null,
                    'evidence' => $newEvidence ?: null,
                    'input_by' => $user->id,
                ]);
            }
        });

        if ($removedEvidence !== []) {
            Storage::disk('public')->delete($removedEvidence);
        }

        if ($definition->hasFindings()) {
            // Temuan photos no longer used (replaced, removed, or the cell set back to N).
            $kept = $this->findingPhotos(array_column($clean, 'findings'));
            $unused = array_values(array_diff([...$oldFindingPhotos, ...$newFindingPhotos], $kept));
            if ($unused !== []) {
                Storage::disk('public')->delete($unused);
            }
        }

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan {$definition->title()} {$unit->name} ".($definition->yearly() ? $year : Indonesian::monthName($month)." {$year}").($machine ? " ({$machine->name})" : ''),
            $unit,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$definition->title()} berhasil disimpan."]);

        return back();
    }

    public function pdf(Request $request, string $lembar): HttpResponse
    {
        $definition = $this->definition($lembar);
        $this->authorizeView($request->user(), $definition);
        [, $unit, $month, $year] = $this->target($request);
        [, $machine] = $this->machine($definition, $unit, $request);
        [$view, $data] = $this->pdfView($definition, $unit, $month, $year, $machine);

        $filename = sprintf('%s_%s_%s.pdf', str_replace(' ', '_', $definition->title()), str_replace(' ', '_', $unit->name), $definition->yearly() ? $year : sprintf('%02d_%d', $month, $year));

        return response(Pdf::loadView($view, $data)->setPaper('a4', $definition->orientation())->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$filename.'"',
        ]);
    }

    /**
     * The PDF view & data of one document — reusable by the Laporan HAR.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(HarLembar $definition, Unit $unit, int $month, int $year, ?Machine $machine): array
    {
        $saved = $this->present($this->savedRows($definition, $unit, $month, $year, $machine));
        $meta = $this->meta($definition, $unit, $month, $year, $machine);
        $supportsEvidence = $definition->key() === 'patrol-check-pemeliharaan';
        $definition = $definition->forMachine($machine, $saved);

        return ['har.lembar.pdf', [
            'lembar' => $definition,
            'spec' => $definition->toArray($month, $year),
            'kopLines' => $definition->kopLines($unit->name, $month, $year),
            'unit' => $unit,
            'machine' => $machine,
            'rows' => $saved !== [] ? $saved : $definition->defaultRows(),
            'catatan' => (string) $meta?->catatan,
            'evidence' => $supportsEvidence ? $this->presentEvidence((array) ($meta?->evidence ?? []), embed: true) : [],
            'findings' => $definition->hasFindings() ? $this->pdfFindings($definition, $saved, $month, $year) : [],
            'summary' => $saved !== [] ? $definition->summary($saved, $month, $year) : null,
            ...JadwalPdf::logos(),
        ]];
    }

    /**
     * The month's temuan (T cells), by date then item, with the eviden photo embedded.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{tanggal: string, peralatan: string, tindak_lanjut: string, catatan: string, photo: string|null}>
     */
    private function pdfFindings(HarLembar $definition, array $rows, int $month, int $year): array
    {
        $firstField = $definition->fields()[0]['key'] ?? 'peralatan';
        $list = [];
        foreach ($definition->grid($month, $year) as $column) {
            foreach ($rows as $row) {
                if (($row['cells']['main'][$column['key']] ?? null) !== 'T') {
                    continue;
                }

                $finding = $row['findings'][$column['key']] ?? [];
                $photo = is_string($finding['eviden'] ?? null) ? $this->presentEvidence([$finding['eviden']], embed: true) : [];
                $list[] = [
                    'tanggal' => $column['label'],
                    'peralatan' => trim((string) ($row['fields'][$firstField] ?? '')),
                    'tindak_lanjut' => match ($finding['tindak_lanjut'] ?? '') {
                        'flm' => 'FLM (Non Rutin)',
                        'cm' => 'CM (Abnormal/Gangguan)',
                        default => '-',
                    },
                    'catatan' => (string) ($finding['catatan'] ?? ''),
                    'photo' => $photo[0]['url'] ?? null,
                ];
            }
        }

        return $list;
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    private function filterKeptEvidence(array $paths, int $unitId): array
    {
        $prefix = "har-lembar/{$unitId}/";

        return array_values(array_filter(
            $paths,
            fn (mixed $path): bool => is_string($path)
                && str_starts_with($path, $prefix)
                && Storage::disk('public')->exists($path),
        ));
    }

    /**
     * Patrol Check Pemeliharaan: every Tidak Normal (T) needs its foto eviden and
     * the month at least one foto patrol (user, 2026-12-28).
     *
     * @param  array<string, mixed>  $validated
     * @param  Collection<int, HarLembarRow>  $previousRows
     * @param  array<string, mixed>  $period
     */
    private function requirePhotos(Request $request, HarLembar $definition, array $validated, Collection $previousRows, array $period, Unit $unit, int $month, int $year): void
    {
        $key = fn (array $row): string => $row['section'].'::'.trim((string) ($row['fields']['peralatan'] ?? ''));
        $cells = fn (array $row): array => collect($row['cells'] ?? [])
            ->flatMap(fn (array $line, string $name): array => array_map(fn (string|int $column): string => $key($row)."::{$name}::{$column}", array_keys($line)))
            ->all();
        $before = $previousRows->map(fn (HarLembarRow $row): array => $row->only(['section', 'fields', 'cells', 'findings']));
        $previous = $before->keyBy($key);
        $savedPhotos = $this->findingPhotos($previousRows->pluck('findings')->all());

        $check = new RequiredEvidence(EvidenceInput::HarPatrolTemuan);
        $filled = [];
        foreach ($validated['rows'] as $index => $row) {
            $clean = $definition->sanitize($row, $month, $year);
            if ($clean === null) {
                continue;
            }
            $filled = [...$filled, ...$cells($clean)];
            $old = $previous->get($key($clean));

            foreach ($clean['cells']['main'] ?? [] as $column => $code) {
                if ($code !== PatrolCheckPemeliharaanLembar::TROUBLE) {
                    continue;
                }
                $check->photo(
                    "finding_files.{$index}.{$column}",
                    "{$clean['fields']['peralatan']} tidak normal",
                    $request->file("finding_files.{$index}.{$column}") instanceof UploadedFile
                        || in_array($row['findings'][$column]['eviden'] ?? null, $savedPhotos, true),
                    ($old['cells']['main'][$column] ?? null) === $code && empty($old['findings'][$column]['eviden']),
                );
            }
        }

        if ($filled !== []) {
            $saved = array_filter((array) (HarLembarMeta::query()->where($period)->first()?->evidence ?? []));
            $uploads = array_filter((array) $request->file('evidence_files', []));
            $kept = $request->has('keep_evidence') || $uploads !== []
                ? $this->filterKeptEvidence((array) ($validated['keep_evidence'] ?? []), $unit->id)
                : $saved;
            $check->photo(
                'evidence_files',
                'foto patrol bulan ini',
                $kept !== [] || $uploads !== [],
                $saved === [] && RequiredEvidence::nothingNew($filled, $before->flatMap($cells)->all()),
                EvidenceInput::HarPatrolBulanan,
            );
        }
        $check->validate();
    }

    /**
     * @param  array<int, mixed>  $paths
     * @return list<array{path: string, url: string}>
     */
    private function presentEvidence(array $paths, bool $embed): array
    {
        $disk = Storage::disk('public');

        return collect($paths)
            ->filter(fn (mixed $path): bool => is_string($path) && $path !== '' && $disk->exists($path))
            ->map(fn (string $path): array => [
                'path' => $path,
                'url' => $embed
                    ? (PdfPhoto::dataUri($path) ?? '')
                    : PublicMediaController::url($path),
            ])
            ->filter(fn (array $item): bool => $item['url'] !== '')
            ->values()
            ->all();
    }

    private function definition(string $key): HarLembar
    {
        return HarLembars::find($key) ?? abort(404);
    }

    private function authorizeView(User $user, HarLembar $definition): void
    {
        abort_unless(($this->allowsFieldInput($user, PermissionName::HarInputView, $definition->fieldPermission()) || $user->hasPermissionTo(PermissionName::HarLaporanView)), 403);
    }

    /**
     * @return array{0: Collection<int, Unit>, 1: Unit, 2: int, 3: int}
     */
    private function target(Request $request): array
    {
        $user = $request->user();
        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'service_unit_id']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', $request->integer('unit_id')) ?? $units->first();
        abort_unless($user->canAccessUnit($unit), 403);
        $now = Carbon::now();

        return [
            $units,
            $unit,
            max(1, min(12, $request->integer('month') ?: (int) $now->month)),
            max(2000, min(2100, $request->integer('year') ?: (int) $now->year)),
        ];
    }

    /**
     * The unit's machines and the selected one (per-machine lembar only).
     *
     * @return array{0: Collection<int, Machine>, 1: Machine|null}
     */
    private function machine(HarLembar $definition, Unit $unit, Request $request): array
    {
        if (! $definition->perMachine()) {
            return [new Collection, null];
        }

        $machines = Machine::query()->where('unit_id', $unit->id)->orderBy('name')->get(['id', 'name', 'unit_id', 'har_patrol_check_template_id']);

        return [$machines, $machines->firstWhere('id', $request->integer('machine_id')) ?? $machines->first()];
    }

    /**
     * @return array{unit_id: int, lembar: string, year: int, month: int, subject: string}
     */
    private function period(HarLembar $definition, Unit $unit, int $month, int $year, ?Machine $machine): array
    {
        return [
            'unit_id' => $unit->id,
            'lembar' => $definition->key(),
            'year' => $year,
            'month' => $definition->yearly() ? 0 : $month,
            'subject' => $machine ? (string) $machine->id : '',
        ];
    }

    /**
     * @return Collection<int, HarLembarRow>
     */
    private function savedRows(HarLembar $definition, Unit $unit, int $month, int $year, ?Machine $machine): Collection
    {
        if ($definition->perMachine() && $machine === null) {
            return new Collection;
        }

        return HarLembarRow::query()->where($this->period($definition, $unit, $month, $year, $machine))->orderBy('sort_order')->orderBy('id')->get();
    }

    private function meta(HarLembar $definition, Unit $unit, int $month, int $year, ?Machine $machine): ?HarLembarMeta
    {
        return $definition->noteLabel() === null || ($definition->perMachine() && $machine === null)
            ? null
            : HarLembarMeta::query()->where($this->period($definition, $unit, $month, $year, $machine))->first();
    }

    /**
     * @param  Collection<int, HarLembarRow>  $rows
     * @return list<array{section: string|null, fields: array<string, mixed>, cells: array<string, array<string, string>>}>
     */
    private function present(Collection $rows): array
    {
        return $rows->map(fn (HarLembarRow $row): array => [
            'section' => $row->section,
            'fields' => $row->fields,
            'cells' => $row->cells,
            ...($row->findings ? ['findings' => $this->presentFindings($row->findings)] : []),
        ])->values()->all();
    }

    /**
     * The temuan of a row with the URL of its eviden photo.
     *
     * @param  array<string, array<string, mixed>>  $findings
     * @return array<string, array{catatan: string, tindak_lanjut: string, eviden: string|null, eviden_url: string|null}>
     */
    private function presentFindings(array $findings): array
    {
        $disk = Storage::disk('public');

        return collect($findings)->map(function (array $finding): array {
            $path = is_string($finding['eviden'] ?? null) ? $finding['eviden'] : null;

            return [
                'catatan' => (string) ($finding['catatan'] ?? ''),
                'tindak_lanjut' => (string) ($finding['tindak_lanjut'] ?? ''),
                'eviden' => $path,
                'eviden_url' => $path !== null && Storage::disk('public')->exists($path) ? PublicMediaController::url($path) : null,
            ];
        })->all();
    }

    /**
     * Store the new temuan photos (`finding_files[row][column]`) and keep only
     * the unit's own earlier paths.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $oldPhotos
     * @param  list<string>  $stored
     * @return list<array<string, mixed>>
     */
    private function attachFindingPhotos(Request $request, array $rows, Unit $unit, array $oldPhotos, array &$stored): array
    {
        foreach ($rows as $index => $row) {
            foreach ((array) ($row['findings'] ?? []) as $column => $finding) {
                $path = is_array($finding) ? ($finding['eviden'] ?? null) : null;
                $rows[$index]['findings'][$column]['eviden'] = is_string($path) && in_array($path, $oldPhotos, true) ? $path : null;
            }

            foreach ((array) $request->file("finding_files.{$index}", []) as $column => $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }

                $path = $file->store("har-lembar/{$unit->id}/temuan", 'public');
                if (is_string($path) && $path !== '') {
                    $stored[] = $path;
                    $rows[$index]['findings'][$column] = [...(array) ($rows[$index]['findings'][$column] ?? []), 'eviden' => $path];
                }
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, mixed>  $findingsList
     * @return list<string>
     */
    private function findingPhotos(array $findingsList): array
    {
        return collect($findingsList)
            ->filter(fn (mixed $findings): bool => is_array($findings))
            ->flatMap(fn (array $findings): array => array_column($findings, 'eviden'))
            ->filter(fn (mixed $path): bool => is_string($path) && $path !== '')
            ->values()
            ->all();
    }

    /**
     * Merge saved cell values onto the canonical fixed default rows so the
     * standard item list is always complete and in order.
     *
     * @param  list<array{section: string|null, fields: array<string, mixed>, cells: array<string, array<string, string>>}>  $saved
     * @return list<array{section: string|null, fields: array<string, mixed>, cells: array<string, array<string, string>>}>
     */
    private function mergeWithDefaults(HarLembar $definition, array $saved): array
    {
        $firstFieldKey = $definition->fields()[0]['key'] ?? 'peralatan';
        $byKey = [];
        foreach ($saved as $row) {
            $name = trim((string) ($row['fields'][$firstFieldKey] ?? ''));
            $key = ($row['section'] ?? '').'::'.$name;
            $byKey[$key] = $row;
        }

        return array_map(function (array $defaultRow) use ($byKey, $firstFieldKey): array {
            $name = trim((string) ($defaultRow['fields'][$firstFieldKey] ?? ''));
            $key = ($defaultRow['section'] ?? '').'::'.$name;

            if (isset($byKey[$key])) {
                $defaultRow['cells'] = $byKey[$key]['cells'];
                if (isset($byKey[$key]['findings'])) {
                    $defaultRow['findings'] = $byKey[$key]['findings'];
                }
            }

            return $defaultRow;
        }, $definition->defaultRows());
    }
}
