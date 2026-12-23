<?php

namespace App\Services\UpKendari;

use App\Models\UpKendariProjectRecord;
use App\Support\Indonesian;
use App\Support\PdfPhoto;
use App\Support\PrintLogo;
use App\Support\UpKendariProject;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The Input Project of UP Kendari on paper: one table per input, used by the
 * PDF of its page and by the Laporan CBM, PDM & Maturity Level.
 */
class ProjectSheets
{
    /** The private disk that holds photos, IK and certificates. */
    public const DISK = 'local';

    /** Column widths in percent; a field without one shares what is left. */
    private const WIDTHS = [
        'nomor' => 15, 'penerbit' => 15, 'tanggal_terbit' => 11, 'berlaku_sampai' => 11, 'revisi' => 8,
        'jumlah' => 8, 'tipe' => 18, 'area' => 15, 'tanggal' => 11, 'lokasi' => 14, 'jenis' => 18,
    ];

    /**
     * @return Collection<int, UpKendariProjectRecord>
     */
    public function records(string $input, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        $dated = UpKendariProject::INPUTS[$input]['date_field'] !== null;

        return UpKendariProjectRecord::query()
            ->where('input', $input)
            ->when($dated && $from !== null && $to !== null, fn ($query) => $query->whereDate('dated_at', '>=', $from)->whereDate('dated_at', '<=', $to))
            ->when($dated, fn ($query) => $query->orderBy('dated_at'))
            ->orderBy('sort_order')->orderBy('id')
            ->get();
    }

    /**
     * The table of an input as [view, data].
     *
     * @param  Collection<int, UpKendariProjectRecord>  $records
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(string $input, Collection $records): array
    {
        if ($input === 'data-teknis') {
            return ['up-kendari.project.data-teknis-pdf', [
                ...$this->letterhead('DATA TEKNIS'),
                'tools' => $records->map(fn (UpKendariProjectRecord $record): array => [
                    ...UpKendariProject::data($input, $record->data),
                    'specs' => UpKendariProject::specs($record->specs),
                    'photos' => $this->photos($record),
                ])->all(),
            ]];
        }

        $definition = UpKendariProject::INPUTS[$input];

        return $this->table($definition['heading'], $definition['fields'], $records->map(fn (UpKendariProjectRecord $record): array => UpKendariProject::data($input, $record->data))->all());
    }

    /**
     * DATA PERALATAN: the same records as the Data Teknis, without specifications.
     *
     * @param  Collection<int, UpKendariProjectRecord>  $records
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function equipmentView(Collection $records): array
    {
        $fields = collect(UpKendariProject::INPUTS['data-teknis']['fields'])->keyBy('key');

        return $this->table(
            'DATA PERALATAN',
            collect(['area', 'nama', 'tipe', 'jumlah', 'keterangan'])->map(fn (string $key): array => $fields->get($key))->all(),
            $records->map(fn (UpKendariProjectRecord $record): array => UpKendariProject::data('data-teknis', $record->data))->all(),
        );
    }

    /**
     * @return array{logoLeft: string, logoRight: string, heading: list<string>}
     */
    public function letterhead(string $title): array
    {
        return [
            'logoLeft' => 'data:image/png;base64,'.base64_encode(PrintLogo::png(public_path('logo/sidebar-logo.png'))),
            'logoRight' => 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents(public_path('logo/mkp.jpg'))),
            'heading' => [UpKendariProject::HEADING, $title],
        ];
    }

    /**
     * @return list<string>
     */
    public function photos(UpKendariProjectRecord $record): array
    {
        return collect($record->files ?? [])
            ->reject(fn (array $file): bool => self::isPdf($file['path']))
            ->map(fn (array $file): ?string => PdfPhoto::dataUri($file['path'], self::DISK))
            ->filter()->values()->all();
    }

    public static function isPdf(string $path): bool
    {
        return str_ends_with(strtolower($path), '.pdf');
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  list<array<string, string>>  $rows
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function table(string $title, array $fields, array $rows): array
    {
        $dates = array_column(array_filter($fields, fn (array $field): bool => $field['type'] === 'date'), 'key');

        return ['up-kendari.project.table-pdf', [
            ...$this->letterhead($title),
            'columns' => array_map(fn (array $field): array => [
                'key' => $field['key'],
                'label' => mb_strtoupper($field['label']),
                'width' => self::WIDTHS[$field['key']] ?? null,
                'center' => $field['type'] === 'date' || in_array($field['key'], ['revisi', 'jumlah'], true),
            ], $fields),
            'rows' => array_map(fn (array $row): array => [
                ...$row,
                ...collect($dates)->mapWithKeys(fn (string $key): array => [$key => $row[$key] === '' ? '' : Indonesian::longDate(Carbon::parse($row[$key]))])->all(),
            ], $rows),
        ]];
    }
}
