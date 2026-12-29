<?php

namespace App\Services\Operasi;

use App\Enums\EmployeePosition;
use App\Enums\TugJenis;
use App\Models\Machine;
use App\Models\OperasiTug;
use App\Models\Unit;
use App\Services\Reports\ReportSignatories;
use App\Support\Indonesian;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * TUG 9 — Rekap Bon Pemakaian Energi Primer of one machine for one month.
 * The daily amounts are read from the month's sheet (Pemakaian Pelumas or
 * Pemakaian Bahan Bakar, never stored twice); only the header (nomor,
 * pekerjaan, SPK, cost center, kode perkiraan, tanggal) is kept per machine in
 * operasi_tugs. A new month starts from the previous TUG of the same machine
 * and jenis, except its nomor.
 *
 * @phpstan-type Column array{key: string, name: string, code: string|null, unit_label: string}
 */
abstract class TugDocument
{
    abstract public function jenis(): TugJenis;

    /**
     * The material columns of this machine's TUG.
     *
     * @return list<Column>
     */
    abstract protected function columns(Unit $unit, Machine $machine): array;

    /**
     * The amount of a column on a day, from the month's sheet.
     *
     * @return array{readings: callable(string, int): float, has_sheet: bool, from_opname?: bool, note?: string|null}
     */
    abstract protected function source(Unit $unit, Machine $machine, int $month, int $year): array;

    /**
     * Optional unit-level synthetic TUG documents (e.g. Operator Opname
     * Pelumas recorded per unit rather than per machine).
     *
     * @return list<array<string, mixed>>
     */
    public function sharedDocuments(Unit $unit, int $month, int $year): array
    {
        return [];
    }

    /**
     * Prepare shared unit-level data once before building TUG documents for many machines.
     *
     * @param  Collection<int, Machine>  $machines
     * @return array<string, mixed>
     */
    protected function prepareBatch(Unit $unit, Collection $machines, int $month, int $year): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $batch
     * @return list<Column>
     */
    protected function columnsForBatch(Unit $unit, Machine $machine, array $batch): array
    {
        return $this->columns($unit, $machine);
    }

    /**
     * @param  array<string, mixed>  $batch
     * @return array{readings: callable(string, int): float, has_sheet: bool, from_opname?: bool, note?: string|null}
     */
    protected function sourceForBatch(Unit $unit, Machine $machine, int $month, int $year, array $batch): array
    {
        return $this->source($unit, $machine, $month, $year);
    }

    /**
     * @return array{
     *     jenis: string,
     *     machine: array{id: int, name: string, serial_number: string|null},
     *     period_label: string,
     *     header: array{nomor: string|null, pekerjaan: string, no_spk: string|null, cost_center: string|null, kode_perkiraan: string|null, tanggal_dokumen: string|null},
     *     header_saved: bool,
     *     columns: list<Column>,
     *     days: list<array{day: int, date: string, values: array<string, float>, total: float}>,
     *     totals: array<string, float>,
     *     grand_total: float,
     *     has_sheet: bool,
     *     from_opname: bool,
     *     note: string|null,
     *     signatories: array{manager: string|null, tl_operasi: string|null, tl_operasi_jabatan: string}
     * }
     */
    public function build(Unit $unit, Machine $machine, int $month, int $year): array
    {
        return $this->buildMany($unit, new Collection([$machine]), $month, $year)[0];
    }

    /**
     * Build TUG 9 documents for multiple machines while preloading unit-level
     * signatories, sheet data, and saved/previous TUG headers in batched queries.
     *
     * @param  Collection<int, Machine>  $machines
     * @return list<array{
     *     jenis: string,
     *     machine: array{id: int, name: string, serial_number: string|null},
     *     period_label: string,
     *     header: array{nomor: string|null, pekerjaan: string, no_spk: string|null, cost_center: string|null, kode_perkiraan: string|null, tanggal_dokumen: string|null},
     *     header_saved: bool,
     *     columns: list<Column>,
     *     days: list<array{day: int, date: string, values: array<string, float>, total: float}>,
     *     totals: array<string, float>,
     *     grand_total: float,
     *     has_sheet: bool,
     *     from_opname: bool,
     *     note: string|null,
     *     signatories: array{manager: string|null, tl_operasi: string|null, tl_operasi_jabatan: string}
     * }>
     */
    public function buildMany(Unit $unit, Collection $machines, int $month, int $year): array
    {
        $machines = $machines->values();
        if ($machines->isEmpty()) {
            return [];
        }

        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $periodLabel = Indonesian::monthName($month).' '.$year;
        $dates = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $dates[$day] = Carbon::create($year, $month, $day)->toDateString();
        }
        $nextMonthDate = Carbon::create($year, $month, 1)->addMonth()->toDateString();

        $signatoryService = app(ReportSignatories::class);
        $signatories = [
            'manager' => $unit->manager()?->name,
            'tl_operasi' => $signatoryService->holder($unit, EmployeePosition::TeamLeaderOperasi)?->name,
            'tl_operasi_jabatan' => $signatoryService->positionLabel($unit, EmployeePosition::TeamLeaderOperasi),
        ];

        $batch = $this->prepareBatch($unit, $machines, $month, $year);
        [$currentHeaders, $previousHeaders] = $this->preloadHeaders($machines, $month, $year);

        $documents = [];
        foreach ($machines as $machine) {
            $columns = $this->columnsForBatch($unit, $machine, $batch);
            $source = $this->sourceForBatch($unit, $machine, $month, $year, $batch);

            $days = [];
            $totals = array_fill_keys(array_column($columns, 'key'), 0.0);
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $values = [];
                foreach ($columns as $column) {
                    $value = round($source['readings']($column['key'], $day), 2);
                    $values[$column['key']] = $value;
                    $totals[$column['key']] += $value;
                }

                $days[] = [
                    'day' => $day,
                    'date' => $dates[$day],
                    'values' => $values,
                    'total' => round(array_sum($values), 2),
                ];
            }

            $totals = array_map(fn (float $total): float => round($total, 2), $totals);
            [$header, $saved] = $this->resolveHeader(
                $currentHeaders->get($machine->id),
                $previousHeaders->get($machine->id),
                $nextMonthDate,
            );

            $documents[] = [
                'jenis' => $this->jenis()->value,
                'machine' => ['id' => $machine->id, 'name' => $machine->name, 'serial_number' => $machine->serial_number],
                'period_label' => $periodLabel,
                'header' => $header,
                'header_saved' => $saved,
                'columns' => $columns,
                'days' => $days,
                'totals' => $totals,
                'grand_total' => round(array_sum($totals), 2),
                'has_sheet' => $source['has_sheet'],
                'from_opname' => (bool) ($source['from_opname'] ?? false),
                'note' => $source['note'] ?? null,
                'signatories' => $signatories,
            ];
        }

        return $documents;
    }

    /**
     * The document as printed in the Laporan Operasi of the UL.
     *
     * @param  array<string, mixed>  $document  a {@see self::build()} document
     * @return array<string, mixed>
     */
    public function forReport(array $document, Machine $machine): array
    {
        return $document;
    }

    /**
     * Apply {@see self::forReport()} across a batch of documents built for the given machines.
     *
     * @param  list<array<string, mixed>>  $documents
     * @param  Collection<int, Machine>  $machines
     * @return list<array<string, mixed>>
     */
    public function forReportMany(array $documents, Collection $machines): array
    {
        return $machines->values()->map(
            fn (Machine $machine, int $index): array => $this->forReport($documents[$index], $machine),
        )->all();
    }

    /**
     * Preload current-month headers and previous headers (for machines missing one)
     * in at most two queries.
     *
     * @param  Collection<int, Machine>  $machines
     * @return array{0: Collection<int, OperasiTug>, 1: Collection<int, OperasiTug>}
     */
    private function preloadHeaders(Collection $machines, int $month, int $year): array
    {
        $machineIds = $machines->pluck('id')->all();

        $current = OperasiTug::query()
            ->whereIn('machine_id', $machineIds)
            ->where('jenis', $this->jenis())
            ->where('month', $month)
            ->where('year', $year)
            ->get()
            ->keyBy('machine_id');

        $missingIds = array_values(array_diff($machineIds, $current->keys()->all()));

        $previous = $missingIds === []
            ? new Collection
            : OperasiTug::query()
                ->whereIn('machine_id', $missingIds)
                ->where('jenis', $this->jenis())
                ->where(fn ($query) => $query->where('year', '<', $year)->orWhere(fn ($q) => $q->where('year', $year)->where('month', '<', $month)))
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->get()
                ->unique('machine_id')
                ->keyBy('machine_id');

        return [$current, $previous];
    }

    /**
     * Resolve the header from preloaded current/previous TUG records, carrying
     * over pekerjaan, cost center, and kode perkiraan from the previous month
     * when the current month has not been saved yet.
     *
     * @return array{0: array{nomor: string|null, pekerjaan: string, no_spk: string|null, cost_center: string|null, kode_perkiraan: string|null, tanggal_dokumen: string|null}, 1: bool}
     */
    private function resolveHeader(?OperasiTug $tug, ?OperasiTug $previous, string $defaultTanggalDokumen): array
    {
        if ($tug !== null) {
            return [[
                'nomor' => $tug->nomor,
                'pekerjaan' => $tug->pekerjaan,
                'no_spk' => $tug->no_spk,
                'cost_center' => $tug->cost_center,
                'kode_perkiraan' => $tug->kode_perkiraan,
                'tanggal_dokumen' => $tug->tanggal_dokumen?->toDateString(),
            ], true];
        }

        return [[
            'nomor' => null,
            'pekerjaan' => $previous->pekerjaan ?? 'RUTIN',
            'no_spk' => null,
            'cost_center' => $previous?->cost_center,
            'kode_perkiraan' => $previous?->kode_perkiraan,
            'tanggal_dokumen' => $defaultTanggalDokumen,
        ], false];
    }
}
