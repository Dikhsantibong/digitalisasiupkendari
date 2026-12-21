<?php

namespace App\Services\Broadcast\Blocks;

use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use App\Services\Broadcast\BroadcastContext;
use Illuminate\Support\Collection;

/**
 * Contoh blok (kerangka, 2026-12-21): per unit, each active machine with its
 * last status of the day in Logsheet Operator, or "belum ada logsheet".
 * The real data blocks follow the user's format in the next task.
 */
class StatusMesinBlock implements BroadcastBlock
{
    public function key(): string
    {
        return 'status_mesin';
    }

    public function label(): string
    {
        return 'Status mesin (contoh)';
    }

    public function description(): string
    {
        return 'Status terakhir tiap mesin pada tanggal data, dari Logsheet Operator.';
    }

    public function render(BroadcastContext $context): string
    {
        $units = $context->unit !== null
            ? collect([$context->unit])
            : Unit::query()->where('is_active', true)->whereHas('machines')->orderBy('name')->get();

        $logsheets = OperatorLogsheet::query()
            ->whereDate('log_date', $context->date->toDateString())
            ->whereIn('unit_id', $units->pluck('id'))
            ->get(['engine_id', 'machine_status'])
            ->keyBy('engine_id');

        return $units->map(function (Unit $unit) use ($logsheets): string {
            /** @var Collection<int, Machine> $machines */
            $machines = Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
            $lines = $machines->map(fn (Machine $machine): string => '• '.$machine->name.': '.($logsheets->get($machine->id)?->machine_status?->value ?? 'belum ada logsheet'));

            return '*'.$unit->name."*\n".($lines->isEmpty() ? '• (tidak ada mesin aktif)' : $lines->implode("\n"));
        })->implode("\n\n");
    }
}
