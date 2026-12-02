<?php

namespace App\Support;

use App\Models\Unit;

/**
 * Jenis pemeriksaan / bersihkan of the Laporan Pemeliharaan P0 - P5 (user
 * 2026-12-02): PLTD Poasia (Mirrlees) has its own 14 items; PLTD Poasia
 * Containerized and the other units use the 12-item form.
 */
final class HarP0P5Items
{
    /** Unit codes with the PLTD Poasia form. */
    public const POASIA_UNIT_CODES = ['PLTD-POASIA'];

    public const CONTAINERIZED = [
        'Oil Engine Level (Batas Permukaan Oli Mesin)',
        'Coolant Level (Batas Permukaan Air Radiator)',
        'Kebocoran - Kebocoran',
        'Kemungkinan/Kerusakan Fisik',
        'Ketegangan Tali Kipas',
        'Kelainan pada suara Engine',
        'Kondisi battery',
        'Bahan bakar',
        'Air Filter (filter udara)',
        'Air filter restriction (indikator hambatan udara)',
        'Cleaning Body Engine (Lap-lap Mesin)',
        'Tegangan Battery',
    ];

    public const POASIA = [
        'Oil Engine Level (Batas Permukaan Oli Mesin)',
        'Coolant Level (Batas Permukaan Air Radiator)',
        'Memeriksa kebocoran BBM & Pelumas',
        'Memeriksa kebocoran air pendingin',
        'Memeriksa kebocoran gas buang',
        'Kelainan pada suara Engine',
        'Kondisi battery',
        'Memeriksa temperatur turbocharger',
        'Kebersihan sekitar area mesin',
        'Cleaning Body Engine (Lap-lap Mesin)',
        'Cek level oli kompresor',
        'Memeriksa kondisi kubikel',
        'Memeriksa level oli & kondisi trafo',
        'Tegangan Battery',
    ];

    /**
     * @return list<string>
     */
    public static function forUnit(Unit $unit): array
    {
        return in_array($unit->code, self::POASIA_UNIT_CODES, true) ? self::POASIA : self::CONTAINERIZED;
    }
}
