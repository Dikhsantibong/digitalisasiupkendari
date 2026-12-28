<?php

namespace App\Enums;

/**
 * Where an SPKL (form lembur) stands: the Koordinator signs the order, the
 * hasil pekerjaan is written once the work is done, the TL checks it and the
 * Manager UL signs last. The maker may cancel until then.
 */
enum OvertimeOrderStatus: string
{
    case MenungguPenugasan = 'menunggu_penugasan';
    case MenungguHasil = 'menunggu_hasil';
    case MenungguPemeriksaan = 'menunggu_pemeriksaan';
    case MenungguMengetahui = 'menunggu_mengetahui';
    case Selesai = 'selesai';
    case Ditolak = 'ditolak';
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::MenungguPenugasan => 'Menunggu Koordinator',
            self::MenungguHasil => 'Isi Hasil Pekerjaan',
            self::MenungguPemeriksaan => 'Menunggu Team Leader',
            self::MenungguMengetahui => 'Menunggu Manager UL',
            self::Selesai => 'Selesai',
            self::Ditolak => 'Ditolak',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    /** StatusBadge tone. */
    public function tone(): string
    {
        return match ($this) {
            self::MenungguPenugasan, self::MenungguHasil, self::MenungguPemeriksaan, self::MenungguMengetahui => 'warning',
            self::Selesai => 'success',
            self::Ditolak => 'danger',
            self::Dibatalkan => 'neutral',
        };
    }

    /** Whether a signer (not the maker) has to act. */
    public function awaitsSigner(): bool
    {
        return in_array($this, self::awaitingSigner(), true);
    }

    public function isPending(): bool
    {
        return $this === self::MenungguHasil || $this->awaitsSigner();
    }

    /** The hasil pekerjaan stays open until the Team Leader has checked it. */
    public function acceptsResult(): bool
    {
        return in_array($this, [self::MenungguPenugasan, self::MenungguHasil, self::MenungguPemeriksaan], true);
    }

    /**
     * @return list<self>
     */
    public static function awaitingSigner(): array
    {
        return [self::MenungguPenugasan, self::MenungguPemeriksaan, self::MenungguMengetahui];
    }

    /**
     * @return list<self>
     */
    public static function pending(): array
    {
        return [self::MenungguHasil, ...self::awaitingSigner()];
    }

    /**
     * @return list<self>
     */
    public static function void(): array
    {
        return [self::Ditolak, self::Dibatalkan];
    }
}
