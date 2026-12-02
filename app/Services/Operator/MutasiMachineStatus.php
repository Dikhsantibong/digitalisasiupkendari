<?php

namespace App\Services\Operator;

use App\Enums\MachineStatus;
use App\Models\OperatorLogsheet;

/**
 * Status mesin of the Logsheet Operator (OPS / RSH / FO / MO / PO / MB) for a
 * Lembar Mutasi (user, 2026-12-02): the status marked on each machine's
 * logsheet of the sheet's date, so the serah terima shows the same status.
 */
class MutasiMachineStatus
{
    /**
     * Status mesin a new Lembar Mutasi starts with ('operasi' / 'standby' /
     * 'gangguan') — only where it is unambiguous; MO & PO keep the previous sheet's.
     */
    private const MUTASI_STATUS = [
        'OPS' => 'operasi',
        'RSH' => 'standby',
        'MB' => 'standby',
        'FO' => 'gangguan',
    ];

    /**
     * Machine id => the status marked on its logsheet that day (a logsheet not
     * marked counts as OPS); machines without a logsheet are left out.
     *
     * @return array<int, array{code: string, label: string, note: string|null}>
     */
    public function forDate(int $unitId, string $tanggal): array
    {
        return OperatorLogsheet::query()
            ->where('unit_id', $unitId)
            ->whereDate('log_date', $tanggal)
            ->get(['id', 'engine_id', 'machine_status', 'machine_status_note'])
            ->mapWithKeys(fn (OperatorLogsheet $l): array => [(int) $l->engine_id => [
                'code' => $l->currentMachineStatus()->value,
                'label' => $l->currentMachineStatus()->label(),
                'note' => $l->machine_status_note,
            ]])
            ->all();
    }

    /** The Lembar Mutasi status a logsheet status stands for, or null when it has none. */
    public static function mutasiStatusFor(?string $code): ?string
    {
        return $code !== null ? (self::MUTASI_STATUS[$code] ?? null) : null;
    }

    /** "FO — Forced Outage" for a code. */
    public static function describe(string $code): string
    {
        $status = MachineStatus::tryFrom($code);

        return $status !== null ? "{$status->value} — {$status->label()}" : $code;
    }
}
