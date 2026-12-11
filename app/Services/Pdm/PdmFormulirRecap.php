<?php

namespace App\Services\Pdm;

use App\Http\Controllers\Pdm\FormulirHubController;
use App\Models\HarLubeQuality;
use App\Models\HarVibration;
use App\Models\Machine;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Rekap of the Formulir PdM measurements (user, 2026-12-11): the Laporan
 * Pengukuran Kualitas Pelumas and Laporan Pengukuran Vibrasi are no longer typed
 * in — they list every Formulir Pengukuran Kualitas Pelumas / Vibrasi saved for
 * the unit in the month (by tanggal uji), per mesin & tanggal. Read-only: the
 * numbers are edited in the formulir itself.
 */
class PdmFormulirRecap
{
    public const LUBE_QUALITY = 'lube-quality';

    public const VIBRATION = 'vibration';

    /**
     * @return array{
     *     source: string,
     *     formulir_title: string,
     *     columns: list<array{key: string, label: string, group?: string, unit?: string, align?: string}>,
     *     groups: list<array{id: int, machine: string, machine_id: int|null, date: string, date_label: string, meta: list<array{label: string, value: string}>, rows: list<array<string, string>>, notes: list<array{label: string, text: string}>, url: string}>,
     *     machines: int,
     *     total_rows: int,
     * }
     */
    public function build(string $source, Unit $unit, int $month, int $year, ?int $machineId = null): array
    {
        $groups = match ($source) {
            self::LUBE_QUALITY => $this->lubeQuality($unit, $month, $year, $machineId),
            self::VIBRATION => $this->vibration($unit, $month, $year, $machineId),
        };

        return [
            'source' => $source,
            'formulir_title' => $source === self::LUBE_QUALITY ? 'Formulir Pengukuran Kualitas Pelumas' : 'Formulir Pengukuran Tekanan Vibrasi',
            'columns' => $this->columns($source),
            'groups' => $groups,
            'machines' => collect($groups)->pluck('machine')->unique()->count(),
            'total_rows' => collect($groups)->sum(fn (array $g): int => count($g['rows'])),
        ];
    }

    /** Whether any formulir of the source was saved for the unit in the month. */
    public function exists(string $source, Unit $unit, int $month, int $year): bool
    {
        return $this->query($source, $unit, $month, $year, null)->exists();
    }

    /**
     * @return list<array{key: string, label: string, group?: string, unit?: string, align?: string}>
     */
    private function columns(string $source): array
    {
        if ($source === self::LUBE_QUALITY) {
            return [
                ['key' => 'tanggal', 'label' => 'Tanggal Sampel', 'align' => 'c'],
                ['key' => 'tbn', 'label' => 'TBN', 'unit' => 'mgKOH/g', 'align' => 'c'],
                ['key' => 'water_content', 'label' => 'Water Content', 'unit' => 'ppm', 'align' => 'c'],
                ['key' => 'viscosity_40', 'label' => '40', 'group' => 'Viscosity (derajat)', 'unit' => 'cSt', 'align' => 'c'],
                ['key' => 'viscosity_100', 'label' => '100', 'group' => 'Viscosity (derajat)', 'unit' => 'cSt', 'align' => 'c'],
                ['key' => 'aw_additive', 'label' => 'A/W Additive', 'unit' => '%', 'align' => 'c'],
                ['key' => 'glycol', 'label' => 'Glycol', 'unit' => '%', 'align' => 'c'],
                ['key' => 'nitration', 'label' => 'Nitration', 'unit' => 'abs/0.1mm', 'align' => 'c'],
                ['key' => 'oxidation', 'label' => 'Oxidation', 'unit' => 'abs/0.1mm', 'align' => 'c'],
                ['key' => 'soot', 'label' => 'Soot', 'unit' => '%wt', 'align' => 'c'],
                ['key' => 'sulfation', 'label' => 'Sulfation', 'unit' => 'abs/1m', 'align' => 'c'],
                ['key' => 'keterangan', 'label' => 'Keterangan'],
            ];
        }

        return [
            ['key' => 'point', 'label' => 'Titik', 'align' => 'c'],
            ['key' => 'v_max', 'label' => 'Max', 'group' => 'Vertical (mm/s)', 'align' => 'c'],
            ['key' => 'v_min', 'label' => 'Min', 'group' => 'Vertical (mm/s)', 'align' => 'c'],
            ['key' => 'v_avg', 'label' => 'Avg', 'group' => 'Vertical (mm/s)', 'align' => 'c'],
            ['key' => 'h_max', 'label' => 'Max', 'group' => 'Horizontal (mm/s)', 'align' => 'c'],
            ['key' => 'h_min', 'label' => 'Min', 'group' => 'Horizontal (mm/s)', 'align' => 'c'],
            ['key' => 'h_avg', 'label' => 'Avg', 'group' => 'Horizontal (mm/s)', 'align' => 'c'],
            ['key' => 'notes', 'label' => 'Keterangan'],
        ];
    }

    /**
     * @return Builder<Model>
     */
    private function query(string $source, Unit $unit, int $month, int $year, ?int $machineId): Builder
    {
        $model = $source === self::LUBE_QUALITY ? HarLubeQuality::class : HarVibration::class;
        $from = Carbon::create($year, $month, 1)->toDateString();
        $to = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        return $model::query()
            ->where('unit_id', $unit->id)
            ->whereDate('test_date', '>=', $from)
            ->whereDate('test_date', '<=', $to)
            ->when($machineId !== null, fn (Builder $q) => $q->where('machine_id', $machineId));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lubeQuality(Unit $unit, int $month, int $year, ?int $machineId): array
    {
        return $this->sorted($this->query(self::LUBE_QUALITY, $unit, $month, $year, $machineId)->get())
            ->map(fn (HarLubeQuality $r): array => $this->group($r, self::LUBE_QUALITY, $unit, [
                ['label' => 'Titik Sampel', 'value' => (string) $r->getAttribute('sample_point')],
                ['label' => 'No. Seri', 'value' => (string) $r->getAttribute('serial_number')],
            ], $this->filledRows((array) ($r->getAttribute('parameters') ?? []), ['tanggal']), [
                ['label' => 'Status', 'text' => (string) $r->getAttribute('status_text')],
                ['label' => 'Analisa', 'text' => (string) $r->getAttribute('analisa_text')],
                ['label' => 'Rekomendasi', 'text' => (string) $r->getAttribute('rekomendasi_text')],
            ]))->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function vibration(Unit $unit, int $month, int $year, ?int $machineId): array
    {
        return $this->sorted($this->query(self::VIBRATION, $unit, $month, $year, $machineId)->get())
            ->map(fn (HarVibration $r): array => $this->group($r, self::VIBRATION, $unit, [
                ['label' => 'Type', 'value' => (string) $r->getAttribute('model_type')],
                ['label' => 'RPM', 'value' => (string) $r->getAttribute('rpm')],
                ['label' => 'Daya Terpasang', 'value' => (string) $r->getAttribute('installed_power')],
            ], $this->filledRows((array) ($r->getAttribute('measurements') ?? []), ['point', 'pos']), [
                ['label' => 'Standar', 'text' => (string) $r->getAttribute('standard_text')],
                ['label' => 'Max', 'text' => (string) $r->getAttribute('max_text')],
                ['label' => 'Kesimpulan', 'text' => (string) $r->getAttribute('conclusion_text')],
            ]))->values()->all();
    }

    /**
     * Mesin by name, then tanggal uji.
     *
     * @param  Collection<int, Model>  $records
     * @return Collection<int, Model>
     */
    private function sorted($records)
    {
        $names = Machine::query()->whereIn('id', $records->pluck('machine_id')->filter()->unique())->pluck('name', 'id');
        $records->each(fn (Model $r) => $r->setAttribute('recap_machine', (string) ($names[$r->getAttribute('machine_id')] ?? '-')));

        return $records->sortBy([
            fn (Model $a, Model $b): int => strnatcasecmp($a->getAttribute('recap_machine'), $b->getAttribute('recap_machine')),
            fn (Model $a, Model $b): int => strcmp((string) $a->getAttribute('test_date'), (string) $b->getAttribute('test_date')),
        ])->values();
    }

    /**
     * @param  list<array{label: string, value: string}>  $meta
     * @param  list<array<string, string>>  $rows
     * @param  list<array{label: string, text: string}>  $notes
     * @return array<string, mixed>
     */
    private function group(Model $r, string $source, Unit $unit, array $meta, array $rows, array $notes): array
    {
        $date = Carbon::parse($r->getAttribute('test_date'));

        return [
            'id' => (int) $r->getKey(),
            'machine' => (string) $r->getAttribute('recap_machine'),
            'machine_id' => $r->getAttribute('machine_id') !== null ? (int) $r->getAttribute('machine_id') : null,
            'date' => $date->toDateString(),
            'date_label' => $date->locale('id')->isoFormat('D MMMM Y'),
            'meta' => array_values(array_filter($meta, fn (array $m): bool => trim($m['value']) !== '')),
            'rows' => $rows,
            'notes' => array_values(array_filter(array_map(fn (array $n): array => [...$n, 'text' => trim($n['text'])], $notes), fn (array $n): bool => $n['text'] !== '')),
            'url' => route(FormulirHubController::routePrefix($source).".{$source}.index", [
                'unit_id' => $unit->id,
                'machine_id' => $r->getAttribute('machine_id'),
                'test_date' => $date->toDateString(),
            ], false),
        ];
    }

    /**
     * The measured rows: values as strings, rows with nothing besides their
     * label (point / tanggal) left out.
     *
     * @param  array<int, mixed>  $rows
     * @param  list<string>  $labels
     * @return list<array<string, string>>
     */
    private function filledRows(array $rows, array $labels): array
    {
        return collect($rows)
            ->filter(fn ($row): bool => is_array($row))
            ->map(fn (array $row): array => array_map(fn ($v): string => is_scalar($v) ? trim((string) $v) : '', $row))
            ->filter(fn (array $row): bool => collect($row)->except($labels)->contains(fn (string $v): bool => $v !== '' && $v !== '-'))
            ->values()
            ->all();
    }
}
