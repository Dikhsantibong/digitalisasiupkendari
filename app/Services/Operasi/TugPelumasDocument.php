<?php

namespace App\Services\Operasi;

use App\Enums\EmployeePosition;
use App\Enums\TugJenis;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\OperasiPemakaianPelumas;
use App\Models\Unit;
use App\Services\Reports\ReportSignatories;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * TUG 9 Pelumas — Bon Pemakaian Energi Primer (Pelumas): one column per jenis
 * pelumas the machine uses (material code = the pelumas master code), the
 * amounts from Pemakaian Pelumas (with missing days filled from Operator
 * Opname Pelumas when available).
 */
class TugPelumasDocument extends TugDocument
{
    public function __construct(
        private readonly PemakaianPelumasSheet $sheet,
        private readonly PelumasOpname $opname,
    ) {}

    public function jenis(): TugJenis
    {
        return TugJenis::Pelumas;
    }

    protected function columns(Unit $unit, Machine $machine): array
    {
        return collect($this->sheet->columns($unit))
            ->filter(fn (array $lubricant): bool => in_array($machine->id, array_column($lubricant['machines'], 'id'), true))
            ->map(fn (array $lubricant): array => [
                'key' => (string) $lubricant['id'],
                'name' => $lubricant['name'],
                'code' => $lubricant['code'],
                'unit_label' => $lubricant['unit_label'],
            ])
            ->values()
            ->all();
    }

    /**
     * In a UL report a jenis pelumas without mesin in the master belongs to the
     * mesin of every unit: keep those of the mesin's own unit, and any other
     * that has pemakaian on this mesin.
     */
    public function forReport(array $document, Machine $machine): array
    {
        $own = LubricantType::query()->whereIn('unit_id', [$machine->unit_id])->pluck('id')->all();
        $document['columns'] = array_values(array_filter(
            $document['columns'],
            fn (array $column): bool => in_array((int) $column['key'], $own, true) || $document['totals'][$column['key']] > 0,
        ));

        return $document;
    }

    protected function source(Unit $unit, Machine $machine, int $month, int $year): array
    {
        $sheet = UlReportScope::first(OperasiPemakaianPelumas::query()->where('unit_id', $unit->id)->where('month', $month)->where('year', $year));
        $rawReadings = $sheet?->raw_readings ?? [];
        $columns = $this->scopedColumns($unit);
        $filled = $this->opname->fill($unit, $month, $year, $rawReadings, $columns);
        $readings = $filled['readings'];
        $machineUsedOpname = false;

        foreach ($columns as $lubricant) {
            $key = $this->sheet->key($lubricant['id'], $machine->id);
            foreach (array_keys($readings[$key] ?? []) as $day) {
                if (! isset($rawReadings[$key][$day])) {
                    $machineUsedOpname = true;
                    break 2;
                }
            }
        }

        return [
            'readings' => fn (string $key, int $day): float => (float) ($readings[$this->sheet->key((int) $key, $machine->id)][$day] ?? 0),
            'has_sheet' => $sheet !== null || $machineUsedOpname,
            'from_opname' => $machineUsedOpname,
            'note' => $machineUsedOpname ? PelumasOpname::NOTE : null,
        ];
    }

    /**
     * Build per-unit "SEMUA MESIN (OPNAME PELUMAS)" documents for lubricants
     * whose Opname Pelumas cannot be assigned to a single machine.
     *
     * @return list<array<string, mixed>>
     */
    public function sharedDocuments(Unit $unit, int $month, int $year): array
    {
        $sheet = UlReportScope::first(OperasiPemakaianPelumas::query()->where('unit_id', $unit->id)->where('month', $month)->where('year', $year));
        $columns = $this->scopedColumns($unit);
        $filled = $this->opname->fill($unit, $month, $year, $sheet?->raw_readings ?? [], $columns);

        if ($filled['shared'] === []) {
            return [];
        }

        $columnsById = collect($columns)->keyBy('id');
        $lubricantUnits = LubricantType::query()
            ->whereIn('id', array_keys($filled['shared']))
            ->pluck('unit_id', 'id');

        $grouped = [];
        foreach ($filled['shared'] as $lubricantId => $days) {
            $total = round(array_sum(array_map('floatval', $days)), 2);
            if ($total <= 0) {
                continue;
            }
            $ownerUnitId = (int) ($lubricantUnits->get($lubricantId) ?? $unit->id);
            $grouped[$ownerUnitId][$lubricantId] = $days;
        }

        if ($grouped === []) {
            return [];
        }

        $unitNames = Unit::query()->whereIn('id', array_keys($grouped))->pluck('name', 'id');
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $signatories = [
            'manager' => $unit->manager()?->name,
            'tl_operasi' => app(ReportSignatories::class)->holder($unit, EmployeePosition::TeamLeaderOperasi)?->name,
            'tl_operasi_jabatan' => app(ReportSignatories::class)->positionLabel($unit, EmployeePosition::TeamLeaderOperasi),
        ];

        $documents = [];
        foreach ($grouped as $ownerUnitId => $byLubricant) {
            $docColumns = [];
            $totals = [];
            foreach ($byLubricant as $lubricantId => $days) {
                $col = $columnsById->get($lubricantId);
                if ($col === null) {
                    continue;
                }
                $key = (string) $lubricantId;
                $docColumns[] = [
                    'key' => $key,
                    'name' => $col['name'],
                    'code' => $col['code'],
                    'unit_label' => $col['unit_label'],
                ];
                $totals[$key] = round(array_sum(array_map('floatval', $days)), 2);
            }

            if ($docColumns === []) {
                continue;
            }

            $days = [];
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $values = [];
                foreach ($docColumns as $col) {
                    $values[$col['key']] = round((float) ($byLubricant[(int) $col['key']][$day] ?? 0), 2);
                }
                $days[] = [
                    'day' => $day,
                    'date' => Carbon::create($year, $month, $day)->toDateString(),
                    'values' => $values,
                    'total' => round(array_sum($values), 2),
                ];
            }

            $documents[] = [
                'jenis' => $this->jenis()->value,
                'machine' => [
                    'id' => PelumasOpname::ALL_MACHINES,
                    'unit_id' => $ownerUnitId,
                    'unit_name' => (string) ($unitNames->get($ownerUnitId) ?? $unit->name),
                    'name' => 'SEMUA MESIN (OPNAME PELUMAS)',
                    'serial_number' => null,
                ],
                'period_label' => Indonesian::monthName($month).' '.$year,
                'header' => [
                    'nomor' => null,
                    'pekerjaan' => 'RUTIN',
                    'no_spk' => null,
                    'cost_center' => null,
                    'kode_perkiraan' => null,
                    'tanggal_dokumen' => Carbon::create($year, $month, 1)->addMonth()->toDateString(),
                ],
                'header_saved' => false,
                'columns' => $docColumns,
                'days' => $days,
                'totals' => $totals,
                'grand_total' => round(array_sum($totals), 2),
                'has_sheet' => true,
                'from_opname' => true,
                'note' => PelumasOpname::NOTE,
                'signatories' => $signatories,
            ];
        }

        return $documents;
    }

    /**
     * Columns with unlinked lubricants (no machine_lubricant_type pivot rows)
     * scoped to their own unit's machines (falling back to all UL machines).
     *
     * @return list<array{id: int, name: string, code: string|null, unit_of_measure: string, unit_label: string, machines: list<array{id: int, name: string}>}>
     */
    private function scopedColumns(Unit $unit): array
    {
        $columns = $this->sheet->columns($unit);
        $ids = array_column($columns, 'id');
        if ($ids === []) {
            return [];
        }

        $withPivot = array_flip(
            DB::table('machine_lubricant_type')
                ->whereIn('lubricant_type_id', $ids)
                ->distinct()
                ->pluck('lubricant_type_id')
                ->map(fn ($id): int => (int) $id)
                ->all()
        );
        $lubricantUnits = LubricantType::query()->whereIn('id', $ids)->pluck('unit_id', 'id');

        $allMachineIds = [];
        foreach ($columns as $col) {
            foreach ($col['machines'] as $m) {
                $allMachineIds[] = $m['id'];
            }
        }
        $machineUnits = Machine::query()
            ->whereIn('id', array_unique($allMachineIds))
            ->pluck('unit_id', 'id');

        foreach ($columns as $index => $col) {
            if (isset($withPivot[$col['id']])) {
                continue;
            }
            $ownerUnitId = (int) ($lubricantUnits->get($col['id']) ?? 0);
            $ownMachines = array_values(array_filter(
                $col['machines'],
                fn (array $m): bool => (int) ($machineUnits->get($m['id']) ?? 0) === $ownerUnitId,
            ));
            if ($ownMachines !== []) {
                $columns[$index]['machines'] = $ownMachines;
            }
        }

        return $columns;
    }
}
