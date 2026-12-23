<?php

namespace App\Enums;

/**
 * Status kontrak of an employee (Master Pegawai; user, 2026-12-23).
 */
enum ContractStatus: string
{
    case Pkwtt = 'pkwtt';
    case Pkwt = 'pkwt';
    case AlihDaya = 'alih_daya';
    case HarianLepas = 'harian_lepas';
    case Magang = 'magang';

    public function label(): string
    {
        return match ($this) {
            self::Pkwtt => 'PKWTT (Tetap)',
            self::Pkwt => 'PKWT (Kontrak)',
            self::AlihDaya => 'Alih Daya (Outsourcing)',
            self::HarianLepas => 'Harian Lepas',
            self::Magang => 'Magang',
        };
    }
}
