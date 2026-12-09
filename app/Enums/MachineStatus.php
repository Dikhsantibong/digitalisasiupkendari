<?php

namespace App\Enums;

/**
 * Status mesin on an operator logsheet (user, 2026-12-02). The logsheet can
 * only be filled while the machine is OPS; the other statuses lock the
 * readings of that machine for the day (every lembar).
 */
enum MachineStatus: string
{
    case Ops = 'OPS';
    case Rsh = 'RSH';
    case Fo = 'FO';
    case Mo = 'MO';
    case Po = 'PO';
    case Mb = 'MB';

    public function label(): string
    {
        return match ($this) {
            self::Ops => 'Operasi',
            self::Rsh => 'Reserve Shutdown',
            self::Fo => 'Forced Outage',
            self::Mo => 'Maintenance Outage',
            self::Po => 'Planned Outage',
            self::Mb => 'Mothballed',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Ops => 'Mesin beroperasi — logsheet diisi seperti biasa.',
            self::Rsh => 'Mesin siap tetapi tidak dioperasikan (cadangan).',
            self::Fo => 'Mesin keluar karena gangguan.',
            self::Mo => 'Mesin keluar untuk pemeliharaan tidak terencana.',
            self::Po => 'Mesin keluar untuk pemeliharaan terencana.',
            self::Mb => 'Mesin tidak dioperasikan dalam jangka panjang.',
        };
    }

    /**
     * The Jam Pembangkit column the hours of this status count in: OPS → Jam
     * Operasi, PO → Jam Pemeliharaan, MO → Jam MO, FO → Jam Gangguan, RSH and
     * MB (not run, not out for a fault or maintenance) → Jam Standby.
     */
    public function jamMesinJenis(): JamMesinJenis
    {
        return match ($this) {
            self::Ops => JamMesinJenis::Operasi,
            self::Po => JamMesinJenis::Pemeliharaan,
            self::Mo => JamMesinJenis::MaintenanceOutage,
            self::Fo => JamMesinJenis::Gangguan,
            self::Rsh, self::Mb => JamMesinJenis::Standby,
        };
    }

    /** Whether the logsheet readings can be filled in this status. */
    public function allowsReadings(): bool
    {
        return $this === self::Ops;
    }

    /**
     * Options for the page: code, label and description, OPS first.
     *
     * @return list<array{code: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $s): array => [
            'code' => $s->value,
            'label' => $s->label(),
            'description' => $s->description(),
        ], self::cases());
    }
}
