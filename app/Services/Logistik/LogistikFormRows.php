<?php

namespace App\Services\Logistik;

use App\Enums\EvidenceInput;
use App\Http\Controllers\PublicMediaController;
use App\Models\LogistikFormRow;
use App\Models\OperasiPermitToWork;
use App\Models\Unit;
use App\Support\LogistikForms\LogistikForm;
use App\Support\PdfPhoto;
use App\Support\RequiredEvidence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Reading and saving the rows of a {@see LogistikForm} table (logistik_form_rows)
 * per unit & month — shared by the Logistik & Gudang inputs (Logistik\FormController)
 * and the Input Logistik of Pemeliharaan Akses 2 (Har\InputLogistikController).
 */
class LogistikFormRows
{
    /**
     * @return Builder<LogistikFormRow>
     */
    public function query(LogistikForm $definition, Unit $unit, int $month, int $year): Builder
    {
        return LogistikFormRow::query()->where('unit_id', $unit->id)->where('form', $definition->key())
            ->where('year', $year)->where('month', $month);
    }

    /**
     * The saved rows in order. Permit To Work: the permits of Operasi (user,
     * 2027-01-02), or what Logistik saved itself before in a month Operasi has none.
     *
     * @return Collection<int, LogistikFormRow>
     */
    public function entries(LogistikForm $definition, Unit $unit, int $month, int $year): Collection
    {
        $permits = $definition->fromOperasi() ? OperasiPermitToWork::filled($unit->id, $year, $month) : collect();

        if ($permits->isEmpty()) {
            return $this->query($definition, $unit, $month, $year)->orderBy('sort_order')->orderBy('id')->get();
        }

        return $permits->toBase()->map(fn (OperasiPermitToWork $permit): LogistikFormRow => new LogistikFormRow([
            'section' => $definition->sections()[0]['key'],
            'data' => [
                'uraian' => $permit->uraian,
                'tanggal' => $permit->tanggal?->format('Y-m-d'),
                'open' => strtolower((string) $permit->status) === 'close' ? null : 1,
                'close' => strtolower((string) $permit->status) === 'close' ? 1 : null,
                'eviden' => $permit->eviden,
            ],
        ]));
    }

    /**
     * Validate the posted rows and replace the period's rows with them (blank
     * rows are skipped; computed columns are not stored). Every filled row needs
     * its foto eviden when the form has an image column (user, 2026-12-28).
     *
     * @param  list<int>  $cleanupUnitIds  Additional sibling unit IDs whose rows for this form/period should be consolidated on save.
     */
    public function save(Request $request, LogistikForm $definition, Unit $unit, int $month, int $year, array $cleanupUnitIds = []): void
    {
        $rules = [
            'rows' => ['present', 'array', 'max:300'],
            // The saved row this one shows; a row without it is new.
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.section' => ['required', Rule::in(array_column($definition->sections(), 'key'))],
            'rows.*.data' => ['nullable', 'array'],
        ];
        $messages = [];
        foreach ($definition->columns() as $column) {
            $key = "rows.*.data.{$column['key']}";
            $rules[$key] = match ($column['type']) {
                'number' => ['nullable', 'numeric', 'between:-999999999,999999999'],
                'textarea' => ['nullable', 'string', 'max:2000'],
                'select' => ['nullable', Rule::in($column['options'] ?? [])],
                'date' => ['nullable', 'date_format:Y-m-d'],
                'check' => ['nullable', 'in:0,1'],
                'computed' => ['nullable'],
                default => ['nullable', 'string', 'max:255'],
            };
            if ($column['type'] === 'image') {
                $rules["rows.*.files.{$column['key']}"] = ['nullable', 'image', 'max:10240'];
                $messages["rows.*.files.{$column['key']}.image"] = "Eviden {$definition->entryName()} harus berupa foto.";
                $messages["rows.*.files.{$column['key']}.max"] = "Ukuran foto eviden {$definition->entryName()} paling besar 10 MB.";
            }
        }
        $validated = $request->validate($rules, $messages);

        $allUnitIds = array_values(array_unique([$unit->id, ...$cleanupUnitIds]));
        $period = LogistikFormRow::query()
            ->whereIn('unit_id', $allUnitIds)
            ->where('form', $definition->key())
            ->where('year', $year)
            ->where('month', $month);

        $images = $definition->imageKeys();
        $saved = $images === [] ? new Collection : (clone $period)->get()->keyBy('id');
        $savedPhotos = $this->photosOf($images, $saved->pluck('data')->all());
        $this->requireEvidence($request, $definition, $unit, array_values($validated['rows']), $saved, $savedPhotos);

        $photos = DB::transaction(function () use ($validated, $request, $definition, $unit, $month, $year, $period, $images, $savedPhotos): array {
            $period->delete();

            $stored = [];
            foreach (array_values($validated['rows']) as $index => $row) {
                $data = $this->clean($definition, $unit, (array) ($row['data'] ?? []), (array) $request->file("rows.{$index}.files", []), $savedPhotos);
                if ($data === null) {
                    continue;
                }
                $stored[] = $data;

                LogistikFormRow::query()->create([
                    'unit_id' => $unit->id,
                    'form' => $definition->key(),
                    'year' => $year,
                    'month' => $month,
                    'section' => $row['section'],
                    'data' => $data,
                    'sort_order' => $index,
                    'input_by' => $request->user()->id,
                ]);
            }

            return $this->photosOf($images, $stored);
        });

        // Photos of removed rows and replaced photos.
        Storage::disk('public')->delete(array_values(array_diff($savedPhotos, $photos)));
    }

    /**
     * Saved rows — or the default rows — per section, padded with blank rows
     * to the form's shape, with computed values and image URLs.
     *
     * @return list<array{id: int|null, section: string, data: array<string, mixed>, image_urls: array<string, string>}>
     */
    public function rows(LogistikForm $definition, Unit $unit, int $month, int $year, bool $embedImages = false): array
    {
        $saved = $this->entries($definition, $unit, $month, $year)->groupBy('section');
        $defaults = collect($definition->columns())->filter(fn (array $c): bool => array_key_exists('default', $c))->mapWithKeys(fn (array $c): array => [$c['key'] => $c['default']])->all();
        $images = $definition->imageKeys();

        $rows = [];
        foreach ($definition->sections() as $section) {
            $ids = $saved->get($section['key'], collect())->pluck('id')->all();
            $list = $saved->isEmpty()
                ? array_map(fn (array $data): array => $data + $defaults, $section['rows'])
                : $saved->get($section['key'], collect())->map(fn (LogistikFormRow $r): array => $r->data)->values()->all();

            for ($n = count($list), $min = count($section['rows']) + $section['blank_rows']; $n < $min; $n++) {
                $list[] = [];
            }

            foreach ($list as $position => $data) {
                $rows[] = [
                    'id' => $ids[$position] ?? null,
                    'section' => $section['key'],
                    'data' => $definition->compute($data),
                    'image_urls' => collect($images)
                        ->mapWithKeys(fn (string $key): array => [$key => is_string($data[$key] ?? null) ? $this->imageUrl($data[$key], $embedImages) : null])
                        ->filter()->all(),
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array{title: string, columns: list<string>, rows: list<list<string|int|float>>}|null
     */
    public function summary(LogistikForm $definition, Unit $unit, int $month, int $year): ?array
    {
        $bySection = collect($this->rows($definition, $unit, $month, $year))
            ->groupBy('section')
            ->map(fn ($rows): array => $rows->pluck('data')->all())
            ->all();

        return $definition->summary($bySection);
    }

    /**
     * Refuses a filled row without its foto eviden, before any upload reaches
     * the disk; a row already saved without one stays savable.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  Collection<int, LogistikFormRow>  $saved
     * @param  list<string>  $savedPhotos
     */
    private function requireEvidence(Request $request, LogistikForm $definition, Unit $unit, array $rows, Collection $saved, array $savedPhotos): void
    {
        // The only Logistik form with a photo column is the PTW, which Operasi fills in.
        $evidence = new RequiredEvidence(EvidenceInput::OperasiPtw);

        foreach ($definition->imageKeys() as $key) {
            foreach ($rows as $index => $row) {
                $upload = $request->file("rows.{$index}.files.{$key}");
                $data = $this->clean($definition, $unit, (array) ($row['data'] ?? []), [], $savedPhotos);
                if ($data === null && ! $upload instanceof UploadedFile) {
                    continue;
                }

                $old = $saved->get((int) ($row['id'] ?? 0));
                $evidence->photo(
                    "rows.{$index}.data.{$key}",
                    $definition->entryName().' no. '.($index + 1),
                    $upload instanceof UploadedFile || ($data[$key] ?? null) !== null,
                    $old !== null && ($old->data[$key] ?? null) === null,
                );
            }
        }

        $evidence->validate();
    }

    /**
     * @param  list<string>  $images
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function photosOf(array $images, array $rows): array
    {
        return collect($rows)->flatMap(fn (array $data): array => array_values(array_filter(Arr::only($data, $images))))->all();
    }

    /**
     * The row's values without computed columns (recomputed on read), the
     * period's own photos sent back and new uploads — or null when the row is
     * blank.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile>  $files
     * @param  list<string>  $savedPhotos
     * @return array<string, mixed>|null
     */
    private function clean(LogistikForm $definition, Unit $unit, array $data, array $files, array $savedPhotos): ?array
    {
        $clean = [];
        $filled = false;
        $ticked = [];

        foreach ($definition->columns() as $column) {
            $key = $column['key'];
            $value = $data[$key] ?? null;

            if ($column['type'] === 'computed') {
                continue;
            }

            if ($column['type'] === 'image') {
                $value = isset($files[$key]) && $files[$key] instanceof UploadedFile
                    ? $files[$key]->store("logistik/form/{$definition->key()}/{$unit->id}", 'public')
                    : (in_array($value, $savedPhotos, true) ? $value : null);
                $filled = $filled || $value !== null;
            } elseif ($column['type'] === 'check') {
                // One tick per `exclusive` group (e.g. Open / Close): the first one wins.
                $group = $column['exclusive'] ?? null;
                $value = (string) $value === '1' && ($group === null || ! isset($ticked[$group])) ? 1 : null;
                if ($value !== null && $group !== null) {
                    $ticked[$group] = true;
                }
                $filled = $filled || $value !== null;
            } elseif ($column['type'] === 'number') {
                $value = is_numeric($value) ? $value + 0 : null;
                $filled = $filled || ($value !== null && $value != 0 && $value != ($column['default'] ?? null));
            } else {
                $value = trim((string) $value);
                $value = $value === '' ? null : $value;
                $filled = $filled || ($value !== null && ! ($column['type'] === 'select' && $this->isDefaultSelect($definition, $key, $value)));
            }

            $clean[$key] = $value;
        }

        return $filled ? $clean : null;
    }

    /**
     * A select still holding a default-row value (e.g. the preset periode /
     * kategori of an empty temuan row) does not make the row filled.
     */
    private function isDefaultSelect(LogistikForm $definition, string $key, string $value): bool
    {
        return collect($definition->sections())->flatMap(fn (array $s): array => $s['rows'])
            ->contains(fn (array $row): bool => ($row[$key] ?? null) === $value);
    }

    /**
     * Public media URL for the page & the editable report, or a resized data URI for dompdf.
     */
    private function imageUrl(string $path, bool $embed): ?string
    {
        if (! Storage::disk('public')->exists($path)) {
            return null;
        }

        return $embed ? PdfPhoto::dataUri($path, maxSide: 280) : PublicMediaController::url($path);
    }
}
