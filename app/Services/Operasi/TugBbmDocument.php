<?php

namespace App\Services\Operasi;

use App\Enums\TugJenis;
use App\Models\Machine;
use App\Models\Unit;
use Illuminate\Support\Collection;

/**
 * TUG 9 BBM — Bon Pemakaian Energi Primer (HSD/MFO/Batubara): one column per
 * jenis BBM the machine burns (material code from the Jenis BBM master), the
 * amounts from Pemakaian Bahan Bakar (falling back to Stand Flow Meter /
 * Operator Opname BBM when missing).
 */
class TugBbmDocument extends TugDocument
{
    public function __construct(private readonly PemakaianBbmSheet $sheet) {}

    public function jenis(): TugJenis
    {
        return TugJenis::Bbm;
    }

    protected function columns(Unit $unit, Machine $machine): array
    {
        return $this->columnsFromList($this->sheet->columns($unit), $machine);
    }

    protected function source(Unit $unit, Machine $machine, int $month, int $year): array
    {
        $effective = $this->sheet->effectiveReadings($unit, $month, $year);

        return $this->sourceFromEffective($effective, $machine);
    }

    protected function prepareBatch(Unit $unit, Collection $machines, int $month, int $year): array
    {
        $columns = $this->sheet->columns($unit);

        return [
            'columns' => $columns,
            'effective' => $this->sheet->effectiveReadings($unit, $month, $year, $columns),
        ];
    }

    protected function columnsForBatch(Unit $unit, Machine $machine, array $batch): array
    {
        return $this->columnsFromList($batch['columns'], $machine);
    }

    protected function sourceForBatch(Unit $unit, Machine $machine, int $month, int $year, array $batch): array
    {
        return $this->sourceFromEffective($batch['effective'], $machine);
    }

    /**
     * @param  list<array{code: string, name: string, material_code: string|null, machines: list<array{id: int}>}>  $fuels
     * @return list<array{key: string, name: string, code: string|null, unit_label: string}>
     */
    private function columnsFromList(array $fuels, Machine $machine): array
    {
        return collect($fuels)
            ->filter(fn (array $fuel): bool => in_array($machine->id, array_column($fuel['machines'], 'id'), true))
            ->map(fn (array $fuel): array => [
                'key' => $fuel['code'],
                'name' => 'BBM '.$fuel['name'],
                'code' => $fuel['material_code'],
                'unit_label' => 'Liter',
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array{readings: array<string, array<int, float>>, has_saved: bool, from_source: bool}  $effective
     * @return array{readings: callable(string, int): float, has_sheet: bool, from_opname: bool, note: null}
     */
    private function sourceFromEffective(array $effective, Machine $machine): array
    {
        return [
            'readings' => fn (string $key, int $day): float => (float) ($effective['readings'][$this->sheet->key($key, $machine->id)][$day] ?? 0),
            'has_sheet' => $effective['has_saved'] || $effective['from_source'],
            'from_opname' => $effective['from_source'],
            'note' => null,
        ];
    }
}
