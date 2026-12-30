<?php

namespace App\Services\Pdm;

use App\Http\Controllers\PublicMediaController;
use App\Models\Machine;
use App\Models\PdmFormDocument;
use App\Models\PdmFormItem;
use App\Models\Unit;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use App\Support\PdfPhoto;
use App\Support\PdmForms\PdmForm;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Loads and saves generic PdM form documents ({@see PdmForm}). A loaded
 * document always has every section's rows: saved rows, or the form's default
 * rows, padded with blank rows to the section's minimum; fixed sections keep
 * their default rows and read-only cells.
 */
class PdmFormDocuments
{
    /**
     * @return array{id: int|null, saved: bool, subject: string, header: array<string, mixed>, rows: array<string, list<array<string, string|null>>>, totals: array<string, array<string, string>>, summary: array<string, mixed>|null, images: array<string, list<array{path: string, url: string}>>, row_images: array<string, array<int, array<string, array{path: string, url: string}>>>}
     */
    public function load(PdmForm $form, Unit $unit, int $month, int $year, string $subject = '', ?Machine $machine = null, bool $embedImages = false): array
    {
        $document = $this->findDocument($form, $unit, $month, $year, $subject);

        return $this->payload($form, $unit, $month, $year, $document, $machine, $embedImages, $subject);
    }

    /**
     * Find a saved document by subject, falling back to a legacy subject='' row
     * on per-day forms whose inferred day matches the requested date subject.
     */
    public function findDocument(PdmForm $form, Unit $unit, int $month, int $year, string $subject = ''): ?PdmFormDocument
    {
        $document = UlReportScope::first(
            PdmFormDocument::query()->with('items')
                ->where('unit_id', $unit->id)->where('form', $form->key())
                ->where('year', $year)->where('month', $month)->where('subject', $subject),
        );

        if ($document === null && $form->perDay() && preg_match('/^\d{4}-\d{2}-(\d{2})$/', $subject, $matches)) {
            $legacy = UlReportScope::first(
                PdmFormDocument::query()->with('items')
                    ->where('unit_id', $unit->id)->where('form', $form->key())
                    ->where('year', $year)->where('month', $month)->where('subject', ''),
            );

            if ($legacy !== null && $form->dayOf($legacy) === (int) $matches[1]) {
                return $legacy;
            }
        }

        return $document;
    }

    /**
     * Every saved document of a form for the period (per machine for
     * per-machine forms, per day for per-day forms), as loaded payloads.
     *
     * @return list<array<string, mixed>>
     */
    public function saved(PdmForm $form, Unit $unit, int $month, int $year, bool $embedImages = false): array
    {
        $documents = PdmFormDocument::query()->with('items')
            ->where('unit_id', $unit->id)->where('form', $form->key())
            ->where('year', $year)->where('month', $month)
            ->orderBy('subject')->get();

        if ($form->perDay()) {
            $documents = $documents->sortBy(fn (PdmFormDocument $doc): int => $form->dayOf($doc))->values();
        }

        return $documents
            ->map(function (PdmFormDocument $document) use ($form, $unit, $month, $year, $embedImages): array {
                $machine = $form->perMachine() && $document->subject !== '' ? Machine::query()->find((int) $document->subject) : null;

                return $this->payload($form, $unit, $month, $year, $document, $machine, $embedImages, $document->subject)
                    + ['machine_name' => $machine?->name];
            })->all();
    }

    /**
     * Calendar options and chronological summaries of every saved inspection day
     * in the month for per-day forms (e.g. Checklist 5S5R, Patrol Check PdM).
     *
     * @return array{days: list<array<string, mixed>>, saved_days: list<array<string, mixed>>}
     */
    public function daySummaries(PdmForm $form, Unit $unit, int $month, int $year): array
    {
        $docs = PdmFormDocument::query()->with('items')
            ->where('unit_id', $unit->id)->where('form', $form->key())
            ->where('year', $year)->where('month', $month)
            ->get();

        /** @var array<int, PdmFormDocument> $byDay */
        $byDay = [];
        foreach ($docs as $doc) {
            $day = $form->dayOf($doc);
            if (! isset($byDay[$day]) || ($byDay[$day]->subject === '' && $doc->subject !== '')) {
                $byDay[$day] = $doc;
            }
        }
        ksort($byDay);

        $weekdays = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        $shortMonths = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $days = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $date = Carbon::create($year, $month, $d);
            $days[] = [
                'day' => $d,
                'date' => PdmForm::dateSubject($year, $month, $d),
                'date_label' => Indonesian::longDate($date),
                'short_label' => $d.' '.($shortMonths[$month] ?? ''),
                'weekday' => $weekdays[(int) $date->dayOfWeek],
                'minggu' => (int) ceil($d / 7),
                'saved' => isset($byDay[$d]),
            ];
        }

        $prefix = "pdm/{$form->key()}/{$unit->id}/";
        $disk = Storage::disk('public');
        $imageColsBySection = [];
        foreach ($form->sections() as $section) {
            $imageColsBySection[$section['key']] = array_column(
                array_filter($section['columns'], fn (array $c): bool => ($c['type'] ?? 'text') === 'image'),
                'key',
            );
        }

        $savedDays = [];
        foreach ($byDay as $d => $doc) {
            $date = Carbon::create($year, $month, $d);
            $rowsBySection = [];
            $rowEvidenCount = 0;

            foreach ($form->sections() as $section) {
                $key = $section['key'];
                $sectionRows = $doc->items->where('section', $key)->values()
                    ->map(fn (PdmFormItem $item): array => $this->row($section, $form->upgradeRow((array) $item->data)))->all();
                $rowsBySection[$key] = $sectionRows;

                foreach ($sectionRows as $rowData) {
                    foreach ($imageColsBySection[$key] ?? [] as $colKey) {
                        $path = $rowData[$colKey] ?? null;
                        if (is_string($path) && str_starts_with($path, $prefix) && $disk->exists($path)) {
                            $rowEvidenCount++;
                        }
                    }
                }
            }

            $headerEvidenCount = 0;
            foreach ($form->fields() as $field) {
                if (($field['type'] ?? '') !== 'images') {
                    continue;
                }
                foreach ((array) ($doc->header[$field['key']] ?? []) as $path) {
                    if (is_string($path) && $disk->exists($path)) {
                        $headerEvidenCount++;
                    }
                }
            }

            $meta = $form->dayRecapMeta((array) ($doc->header ?? []), $rowsBySection);

            $savedDays[] = [
                'day' => $d,
                'date' => PdmForm::dateSubject($year, $month, $d),
                'date_label' => Indonesian::longDate($date),
                'weekday' => $weekdays[(int) $date->dayOfWeek],
                'minggu' => (int) ceil($d / 7),
                'subject' => $doc->subject,
                'actor' => $meta['actor'],
                'pic_pdm' => (string) ($doc->header['pic_pdm'] ?? $meta['actor']),
                'waktu' => (string) ($doc->header['waktu'] ?? $doc->header['shift_waktu'] ?? ''),
                'metric_label' => $meta['metric_label'],
                'detail_summary' => $meta['detail_summary'],
                'per_s_summary' => $meta['detail_summary'],
                'total_items' => $meta['total_items'],
                'standar_met' => $meta['standar_met'],
                'kinerja_pct' => $meta['kinerja_pct'],
                'eviden_count' => $headerEvidenCount + $rowEvidenCount,
            ];
        }

        return ['days' => $days, 'saved_days' => $savedDays];
    }

    /**
     * Delete one saved document (e.g. one day of Checklist 5S5R PdM) and remove
     * all of its stored images from the public disk.
     */
    public function delete(PdmForm $form, Unit $unit, int $month, int $year, string $subject): bool
    {
        $document = $this->findDocument($form, $unit, $month, $year, $subject);
        if ($document === null) {
            return false;
        }

        $prefix = "pdm/{$form->key()}/{$unit->id}/";
        $paths = [];
        foreach ($form->fields() as $field) {
            if (($field['type'] ?? '') === 'images') {
                foreach ((array) ($document->header[$field['key']] ?? []) as $path) {
                    if (is_string($path) && str_starts_with($path, $prefix)) {
                        $paths[] = $path;
                    }
                }
            }
        }

        $imageColsBySection = [];
        foreach ($form->sections() as $section) {
            $imageColsBySection[$section['key']] = array_column(
                array_filter($section['columns'], fn (array $c): bool => ($c['type'] ?? 'text') === 'image'),
                'key',
            );
        }

        foreach ($document->items as $item) {
            $itemData = (array) $item->data;
            foreach ($imageColsBySection[$item->section] ?? [] as $colKey) {
                $path = $itemData[$colKey] ?? null;
                if (is_string($path) && str_starts_with($path, $prefix)) {
                    $paths[] = $path;
                }
            }
        }

        DB::transaction(function () use ($document): void {
            $document->items()->delete();
            $document->delete();
        });

        $paths = array_values(array_unique($paths));
        if ($paths !== []) {
            Storage::disk('public')->delete($paths);
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  array<string, list<array<string, mixed>>>  $rows
     * @param  array<string, list<UploadedFile>>  $uploads
     * @param  array<string, array<int, array<string, UploadedFile>>>  $rowUploads
     */
    public function save(PdmForm $form, Unit $unit, int $month, int $year, string $subject, array $header, array $rows, array $uploads, int $userId, array $rowUploads = []): PdmFormDocument
    {
        $prefix = "pdm/{$form->key()}/{$unit->id}/";
        $folder = rtrim($prefix, '/');
        $removedHeaderPaths = [];
        $oldRowPaths = [];
        $keptRowPaths = [];
        $storedRowPaths = [];

        try {
            $document = DB::transaction(function () use (
                $form,
                $unit,
                $month,
                $year,
                $subject,
                $header,
                $rows,
                $uploads,
                $userId,
                $rowUploads,
                $prefix,
                $folder,
                &$removedHeaderPaths,
                &$oldRowPaths,
                &$keptRowPaths,
                &$storedRowPaths,
            ): PdmFormDocument {
                $document = PdmFormDocument::query()
                    ->where('unit_id', $unit->id)
                    ->where('form', $form->key())
                    ->where('year', $year)
                    ->where('month', $month)
                    ->where('subject', $subject)
                    ->first();

                if ($document === null && $form->perDay() && preg_match('/^\d{4}-\d{2}-(\d{2})$/', $subject, $matches)) {
                    $legacy = PdmFormDocument::query()
                        ->where('unit_id', $unit->id)
                        ->where('form', $form->key())
                        ->where('year', $year)
                        ->where('month', $month)
                        ->where('subject', '')
                        ->first();

                    if ($legacy !== null && $form->dayOf($legacy) === (int) $matches[1]) {
                        $document = $legacy;
                        $document->subject = $subject;
                    }
                }

                if ($document === null) {
                    $document = new PdmFormDocument([
                        'unit_id' => $unit->id,
                        'form' => $form->key(),
                        'year' => $year,
                        'month' => $month,
                        'subject' => $subject,
                    ]);
                }

                $clean = [];
                foreach ($form->fields() as $field) {
                    if (($field['type'] ?? 'text') === 'images') {
                        $oldPaths = array_values(array_filter((array) (($document->header[$field['key']] ?? []) ?: []), 'is_string'));
                        $newPaths = $this->images($form, $unit, (array) ($header[$field['key']] ?? []), $uploads[$field['key']] ?? []);
                        $clean[$field['key']] = $newPaths;
                        $removedHeaderPaths = [...$removedHeaderPaths, ...array_diff($oldPaths, $newPaths)];
                    } else {
                        $clean[$field['key']] = $this->string($header[$field['key']] ?? null);
                    }
                }

                if ($form->perDay() && preg_match('/^\d{4}-\d{2}-\d{2}$/', $subject)) {
                    $clean[$form->dateField()] = $subject;
                }

                $imageColsBySection = [];
                foreach ($form->sections() as $section) {
                    $imageColsBySection[$section['key']] = array_column(
                        array_filter($section['columns'], fn (array $c): bool => ($c['type'] ?? 'text') === 'image'),
                        'key',
                    );
                }

                if ($document->exists) {
                    foreach ($document->items()->get(['section', 'data']) as $existingItem) {
                        $itemData = (array) $existingItem->data;
                        foreach ($imageColsBySection[$existingItem->section] ?? [] as $colKey) {
                            $path = $itemData[$colKey] ?? null;
                            if (is_string($path) && str_starts_with($path, $prefix)) {
                                $oldRowPaths[] = $path;
                            }
                        }
                    }
                }

                $document->header = $clean;
                $document->input_by = $userId;
                $document->save();
                $document->items()->delete();

                foreach ($form->sections() as $section) {
                    $defaults = array_values($section['rows'] ?? []);
                    $order = 0;
                    foreach (array_values($rows[$section['key']] ?? []) as $index => $row) {
                        $data = [];
                        foreach ($section['columns'] as $column) {
                            $colType = $column['type'] ?? 'text';
                            $colKey = $column['key'];

                            if ($colType === 'readonly') {
                                $data[$colKey] = $this->string($defaults[$index][$colKey] ?? null);
                            } elseif ($colType === 'image') {
                                $uploaded = $rowUploads[$section['key']][$index][$colKey] ?? null;
                                if ($uploaded instanceof UploadedFile) {
                                    $path = $uploaded->store($folder, 'public');
                                    $storedRowPaths[] = $path;
                                    $keptRowPaths[] = $path;
                                    $data[$colKey] = $path;
                                } else {
                                    $existingVal = $this->string($row[$colKey] ?? null);
                                    if ($existingVal !== null && str_starts_with($existingVal, $prefix) && ! str_starts_with($existingVal, 'blob:')) {
                                        $keptRowPaths[] = $existingVal;
                                        $data[$colKey] = $existingVal;
                                    } else {
                                        $data[$colKey] = null;
                                    }
                                }
                            } else {
                                $data[$colKey] = $this->string($row[$colKey] ?? null);
                            }
                        }

                        if (empty($section['fixed']) && $this->isBlank($section, $data)) {
                            continue;
                        }

                        PdmFormItem::query()->create([
                            'pdm_form_document_id' => $document->id,
                            'unit_id' => $unit->id,
                            'section' => $section['key'],
                            'data' => $data,
                            'sort_order' => $order++,
                        ]);
                    }
                }

                return $document;
            });
        } catch (\Throwable $e) {
            if ($storedRowPaths !== []) {
                Storage::disk('public')->delete(array_values(array_unique($storedRowPaths)));
            }

            throw $e;
        }

        $removedRowPaths = array_diff($oldRowPaths, $keptRowPaths);
        $removed = array_values(array_unique([...$removedHeaderPaths, ...$removedRowPaths]));
        if ($removed !== []) {
            Storage::disk('public')->delete($removed);
        }

        return $document;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PdmForm $form, Unit $unit, int $month, int $year, ?PdmFormDocument $document, ?Machine $machine, bool $embedImages, string $subject): array
    {
        $header = array_merge(
            $form->defaults($unit, $month, $year, $machine),
            array_filter((array) ($document?->header ?? []), fn ($value): bool => $value !== null),
        );

        $dateField = $form->dateField();
        if ($form->perDay() && preg_match('/^\d{4}-\d{2}-\d{2}$/', $subject) && trim((string) ($header[$dateField] ?? '')) === '') {
            $header[$dateField] = $subject;
        }

        $prefix = "pdm/{$form->key()}/{$unit->id}/";
        $disk = Storage::disk('public');
        $rows = [];
        $totals = [];
        $rowImages = [];
        foreach ($form->sections() as $section) {
            $key = $section['key'];
            $defaults = array_values($section['rows'] ?? []);
            $saved = ($document?->items ?? collect())->where('section', $key)->values()
                ->map(fn (PdmFormItem $item): array => $this->row($section, $form->upgradeRow((array) $item->data)))->all();

            if (! empty($section['fixed'])) {
                $list = array_map(fn (array $default, int $i): array => array_merge(
                    $this->row($section, $saved[$i] ?? []),
                    array_filter($default, fn ($v, string $col): bool => $this->type($section, $col) === 'readonly', ARRAY_FILTER_USE_BOTH),
                ), $defaults, array_keys($defaults));
            } elseif ($document !== null) {
                $list = $saved;
            } else {
                $list = array_map(fn (array $default): array => $this->row($section, $default), $defaults);
                $minimum = max((int) ($section['blank_rows'] ?? 0), count($list));
                while (count($list) < $minimum) {
                    $list[] = $this->row($section, []);
                }
            }

            $imageCols = array_column(
                array_filter($section['columns'], fn (array $c): bool => ($c['type'] ?? 'text') === 'image'),
                'key',
            );
            if ($imageCols !== []) {
                foreach ($list as $rowIndex => $rowData) {
                    foreach ($imageCols as $colKey) {
                        $raw = $rowData[$colKey] ?? null;
                        if (is_string($raw) && str_starts_with($raw, 'blob:')) {
                            $list[$rowIndex][$colKey] = null;
                        } elseif (is_string($raw) && str_starts_with($raw, $prefix) && $disk->exists($raw)) {
                            $rowImages[$key][$rowIndex][$colKey] = [
                                'path' => $raw,
                                'url' => $embedImages
                                    ? (PdfPhoto::dataUri($raw, maxSide: 360) ?? 'data:'.($disk->mimeType($raw) ?: 'image/jpeg').';base64,'.base64_encode((string) $disk->get($raw)))
                                    : PublicMediaController::url($raw),
                            ];
                        }
                    }
                }
            }

            $rows[$key] = $list;
            foreach ($section['totals'] ?? [] as $column) {
                $sum = array_sum(array_map(fn (array $row): float => is_numeric($row[$column] ?? null) ? (float) $row[$column] : 0.0, $list));
                $totals[$key][$column] = rtrim(rtrim(number_format($sum, 2, '.', ''), '0'), '.');
            }
        }

        $images = [];
        foreach ($form->fields() as $field) {
            if (($field['type'] ?? '') !== 'images') {
                continue;
            }
            $images[$field['key']] = array_values(array_filter(array_map(function ($path) use ($embedImages, $disk): ?array {
                if (! is_string($path) || ! $disk->exists($path)) {
                    return null;
                }

                return [
                    'path' => $path,
                    'url' => $embedImages
                        ? (PdfPhoto::dataUri($path, maxSide: 480) ?? 'data:'.($disk->mimeType($path) ?: 'image/jpeg').';base64,'.base64_encode((string) $disk->get($path)))
                        : PublicMediaController::url($path),
                ];
            }, (array) ($header[$field['key']] ?? []))));
        }

        return [
            'id' => $document?->id,
            'saved' => $document !== null,
            'subject' => $subject,
            'header' => $header,
            'rows' => $rows,
            'totals' => $totals,
            'summary' => $form->summary($rows),
            'images' => $images,
            'row_images' => $rowImages,
        ];
    }

    /**
     * Keep the kept images of this form & unit and store the new uploads.
     *
     * @param  list<mixed>  $kept
     * @param  list<UploadedFile>  $uploads
     * @return list<string>
     */
    private function images(PdmForm $form, Unit $unit, array $kept, array $uploads): array
    {
        $prefix = "pdm/{$form->key()}/{$unit->id}/";
        $paths = array_values(array_filter($kept, fn ($path): bool => is_string($path) && str_starts_with($path, $prefix)));
        foreach ($uploads as $file) {
            $paths[] = $file->store(rtrim($prefix, '/'), 'public');
        }

        return $paths;
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private function row(array $section, array $data): array
    {
        $row = [];
        foreach ($section['columns'] as $column) {
            $row[$column['key']] = $this->string($data[$column['key']] ?? null);
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  array<string, string|null>  $data
     */
    private function isBlank(array $section, array $data): bool
    {
        foreach ($section['columns'] as $column) {
            if (($column['type'] ?? 'text') !== 'readonly' && ($data[$column['key']] ?? null) !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $section
     */
    private function type(array $section, string $column): string
    {
        foreach ($section['columns'] as $spec) {
            if ($spec['key'] === $column) {
                return $spec['type'] ?? 'text';
            }
        }

        return 'text';
    }

    private function string(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
