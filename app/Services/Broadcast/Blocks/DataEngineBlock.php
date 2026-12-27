<?php

namespace App\Services\Broadcast\Blocks;

use App\Models\Unit;
use App\Services\Broadcast\BroadcastContext;
use App\Services\Broadcast\EngineReport;
use Illuminate\Support\Carbon;

/**
 * Laporan Data Engine per jam (user, 2026-12-25), in the chat format the user
 * gave: per unit the HOP, then each active machine, closed by Total Beban and
 * Cadangan Daya. The figures come from {@see EngineReport}; one that is not
 * known prints "-".
 */
class DataEngineBlock implements BroadcastBlock
{
    public function __construct(private readonly EngineReport $report) {}

    public function key(): string
    {
        return 'data_engine';
    }

    public function label(): string
    {
        return 'Data engine per jam';
    }

    public function description(): string
    {
        return 'HOP, daya terpasang, DMN, DMP, beban, kVAR, cos φ, status tiap mesin pada jam data, total beban dan cadangan daya.';
    }

    public function render(BroadcastContext $context): string
    {
        return $context->units()
            ->map(fn (Unit $unit): string => $this->unitText($unit, $context->date, $context->hour()))
            ->implode("\n\n\n");
    }

    private function unitText(Unit $unit, Carbon $date, string $slot): string
    {
        $report = $this->report->of($unit, $date, $slot);
        $head = "{$unit->name}\nHOP: ".$this->plain($report['hop']).' hari';

        if ($report['machines'] === []) {
            return "{$head}\n(tidak ada mesin aktif)";
        }

        $texts = array_map(fn (array $machine): string => implode("\n", [
            "- {$machine['name']}:",
            '  Daya Terpasang: '.$this->power($machine['capacity'], 2).' kW',
            '  DMN: '.$this->power($machine['dmn'], 3),
            '  DMP: '.$this->power($machine['dmp'], 3),
            '  Beban: '.$this->plain($machine['load']).' kW',
            '  kVAR: '.$this->plain($machine['kvar']),
            '  Cos φ: '.$this->plain($machine['cos_phi']),
            '  Status: '.($machine['status'] ?? '-'),
            '  Keterangan: '.($machine['note'] ?? '-'),
        ]), $report['machines']);

        return implode("\n", [
            $head,
            implode("\n\n", $texts),
            '',
            'Total Beban: '.$this->total($report['total_load']).' kW',
            'Cadangan Daya: '.($report['reserve'] === null ? '-' : $this->total($report['reserve'])).' kW',
        ]);
    }

    /** A master figure as it stands there: 0.52 / 0.400 (MW), 1000 (kW). */
    private function power(?float $value, int $decimals): string
    {
        if ($value === null) {
            return '-';
        }

        return $value < EngineReport::MW_BELOW ? number_format($value, $decimals, '.', '') : $this->plain($value);
    }

    /** A reading as it was typed, without trailing zeros: 1300, 141.44, 0.95. */
    private function plain(?float $value): string
    {
        return $value === null ? '-' : (string) round($value, 4);
    }

    private function total(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }
}
