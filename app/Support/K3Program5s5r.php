<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Definisi Program 5S 5R K3 & Keamanan (Modul K3): lima program per hari
 * (non-shift) dengan detail & PIC bawaan bidang K3 & Keamanan, pilihan
 * tindakan, progres, kondisi, dan foto eviden per hari.
 */
final class K3Program5s5r
{
    public const DEFAULT_PIC = 'K3 & Keamanan';

    /** Foto eviden maksimal per hari. */
    public const MAX_EVIDENCE = 3;

    /**
     * @var list<string>
     */
    public const SHIFTS = ['Pagi', 'Sore', 'Malam'];

    /**
     * K3 & Keamanan is non-shift: one slot per day, stored under this shift key.
     */
    public const DAILY_SHIFT = 'Pagi';

    /**
     * @var array<string, array{label: string, istilah: string, detail: string}>
     */
    public const PROGRAMS = [
        'ringkas' => ['label' => 'Ringkas', 'istilah' => 'Seiri', 'detail' => 'Memilah dan memisahkan peralatan K3, APD, serta perlengkapan kerja yang diperlukan dan yang tidak diperlukan'],
        'rapi' => ['label' => 'Rapi', 'istilah' => 'Seiton', 'detail' => 'Menata APD, peralatan tanggap darurat, rambu K3, dan dokumen K3L pada tempat/posisi yang tepat dan mudah diakses'],
        'resik' => ['label' => 'Resik', 'istilah' => 'Seiso', 'detail' => 'Membersihkan area kerja, pos keamanan, peralatan K3, serta lingkungan pembangkit secara menyeluruh untuk menghilangkan kotoran dan potensi bahaya'],
        'rawat' => ['label' => 'Rawat', 'istilah' => 'Seiketsu', 'detail' => 'Mempertahankan kondisi yang sudah dicapai pada tiga tahap sebelumnya (Ringkas, Rapi, Resik) melalui standarisasi dan evaluasi rutin K3L'],
        'rajin' => ['label' => 'Rajin', 'istilah' => 'Shitsuke', 'detail' => 'Membangun kedisiplinan dan budaya kerja aman pada setiap individu untuk mematuhi prosedur 5S 5R dan K3L'],
    ];

    /**
     * Kolom tindakan (boolean) => judul kolom.
     *
     * @var array<string, string>
     */
    public const TINDAKAN = [
        'membersihkan' => 'Membersihkan',
        'merapikan' => 'Merapikan',
        'membuang_sampah' => 'Membuang sampah',
        'mengecat' => 'Mengecat',
        'lainnya' => 'Lainnya',
    ];

    /** @var list<string> */
    public const PROGRES = ['0-25', '26-50', '51-75', '76-100'];

    /** @var list<string> */
    public const KONDISI = ['Baik', 'Kurang Baik', 'Rusak'];

    public static function daysInMonth(int $month, int $year): int
    {
        return (int) Carbon::create($year, $month, 1)->daysInMonth;
    }

    public static function weeks(int $month, int $year): int
    {
        return (int) ceil(self::daysInMonth($month, $year) / 7);
    }

    public static function plannedSlots(int $month, int $year): int
    {
        return self::daysInMonth($month, $year);
    }

    public static function slotKey(int $day, string $shift): string
    {
        return "{$day}_{$shift}";
    }

    /**
     * @return array{day: int, shift: string}|null
     */
    public static function parseSlotKey(string|int $key, int $maxDay = 31): ?array
    {
        return OperasiProgram5s5r::parseSlotKey($key, $maxDay);
    }

    /**
     * @return array<string, mixed>
     */
    public static function blankRow(int $day, string $shift, string $program, ?string $defaultPic = null): array
    {
        return [
            'day' => $day,
            'shift' => $shift,
            'minggu' => max(1, (int) ceil($day / 7)),
            'program' => $program,
            'detail' => self::PROGRAMS[$program]['detail'],
            'pic' => $defaultPic ?: self::DEFAULT_PIC,
            'kondisi_awal' => null,
            ...array_fill_keys(array_keys(self::TINDAKAN), false),
            'progres' => null,
            'kondisi_akhir' => null,
            'jumlah' => null,
            'keterangan' => null,
            'saved' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function isFilled(array $row): bool
    {
        foreach (['kondisi_awal', 'progres', 'kondisi_akhir', 'jumlah', 'keterangan'] as $key) {
            if (($row[$key] ?? null) !== null && trim((string) $row[$key]) !== '') {
                return true;
            }
        }

        foreach (array_keys(self::TINDAKAN) as $key) {
            if (! empty($row[$key])) {
                return true;
            }
        }

        return false;
    }
}
