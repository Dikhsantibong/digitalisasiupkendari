<?php

namespace App\Enums;

/**
 * The official Berita Acara documents produced by the operasi module. The two
 * fuel documents share a layout; the lubricant, feeder and energy-transaction
 * documents each use their own table.
 */
enum BeritaAcaraType: string
{
    case Hsd = 'hsd';
    case Mfo = 'mfo';
    case Pelumas = 'pelumas';
    case Feeder = 'feeder';
    case TransaksiEnergi = 'transaksi-energi';

    public function label(): string
    {
        return match ($this) {
            self::Hsd => 'BA BBM HSD',
            self::Mfo => 'BA BBM MFO',
            self::Pelumas => 'BA Opname Pelumas',
            self::Feeder => 'BA kWh Feeder',
            self::TransaksiEnergi => 'BA Transaksi Energi',
        };
    }

    /** The document title printed on the letterhead. */
    public function documentTitle(): string
    {
        return match ($this) {
            self::Hsd => 'BERITA ACARA PEMERIKSAAN BAHAN BAKAR MINYAK : HSD (B35)',
            self::Mfo => 'BERITA ACARA PEMERIKSAAN BAHAN BAKAR MINYAK : MFO',
            self::Pelumas => 'BERITA ACARA INVENTARISASI PEMERIKSAAN FISIK PELUMAS',
            self::Feeder => 'BERITA ACARA PEMERIKSAAN KWH METER TERSALUR FEEDER',
            self::TransaksiEnergi => 'BERITA ACARA PENGIRIMAN/TRANSAKSI ENERGI LISTRIK',
        };
    }

    public function title(): string
    {
        return $this->documentTitle();
    }

    public function isFuel(): bool
    {
        return $this === self::Hsd || $this === self::Mfo;
    }

    public function isLubricant(): bool
    {
        return $this === self::Pelumas;
    }

    public function isFeeder(): bool
    {
        return $this === self::Feeder;
    }

    /** BA Pengiriman/Transaksi Energi Listrik: the month's kWh meter stands per mesin. */
    public function isEnergyTransaction(): bool
    {
        return $this === self::TransaksiEnergi;
    }

    /** The tank fuel type for a fuel document, or null for the lubricant/feeder one. */
    public function tankFuelType(): ?TankFuelType
    {
        return match ($this) {
            self::Hsd => TankFuelType::Hsd,
            self::Mfo => TankFuelType::Mfo,
            self::Pelumas, self::Feeder, self::TransaksiEnergi => null,
        };
    }

    /** The default example letter number (editable per template + per unit). */
    public function defaultDocumentNumber(): string
    {
        return match ($this) {
            self::Hsd => '021/OPS/BA-HSD',
            self::Mfo => '022/OPS/BA-MFO',
            self::Pelumas => '023/OPS/BA-PELUMAS',
            self::Feeder => '024/OPS/BA-FEEDER',
            self::TransaksiEnergi => '025/OPS/BA-TRANSAKSI-ENERGI',
        };
    }

    /** The revision a new global template starts with (the printed form's own revision). */
    public function defaultRevision(): string
    {
        return $this === self::TransaksiEnergi ? '02' : '00';
    }

    /** The revision date a new global template starts with, or null. */
    public function defaultRevisionDate(): ?string
    {
        return $this === self::TransaksiEnergi ? '2023-01-20' : null;
    }
}
