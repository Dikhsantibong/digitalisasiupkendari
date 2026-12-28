<?php

namespace App\Enums;

/** The two boxes of the SPKL: overtime on a working day or on a day off. */
enum OvertimeDayType: string
{
    case HariKerja = 'hari_kerja';
    case HariLibur = 'hari_libur';

    public function label(): string
    {
        return match ($this) {
            self::HariKerja => 'Lembur Hari Kerja',
            self::HariLibur => 'Lembur Hari Libur',
        };
    }
}
