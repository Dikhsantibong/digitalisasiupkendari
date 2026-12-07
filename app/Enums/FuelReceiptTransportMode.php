<?php

namespace App\Enums;

/**
 * Transport mode of a Fuel Facility BBM receipt form (PRD.md §8.15).
 */
enum FuelReceiptTransportMode: string
{
    case Mobil = 'mobil';
    case Kapal = 'kapal';

    public function label(): string
    {
        return match ($this) {
            self::Mobil => 'Via Mobil Transportir',
            self::Kapal => 'Via Kapal Pengangkut BBM',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Mobil => 'Via Mobil',
            self::Kapal => 'Via Kapal',
        };
    }

    public function formTitle(): string
    {
        return match ($this) {
            self::Mobil => 'FORMULIR PENERIMAAN BBM VIA MOBIL TRANSPORTIR',
            self::Kapal => 'FORMULIR PENERIMAAN BBM VIA KAPAL PENGANGKUT BBM',
        };
    }

    public function defaultDocumentNumber(): string
    {
        return match ($this) {
            self::Mobil => 'FMKD-309-4.1.3.c.d.a.001',
            self::Kapal => 'FMKD-309-4.1.3.c.d.a.002',
        };
    }
}
