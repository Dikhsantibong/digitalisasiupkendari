<?php

namespace App\Support\LogistikForms;

/**
 * Laporan Permit To Work Pembangkit: per izin kerja the uraian, tanggal, its
 * status Open or Close (one tick per row) and foto eviden, with the TOTAL of
 * Open and Close under the table — 30 numbered rows like the official sheet.
 * The page is the one of Permit to Work Operasi (user, 2026-12-31), and so are
 * the permits (user, 2027-01-02): Logistik only reads them.
 */
class PermitToWorkForm extends LogistikForm
{
    public const ROWS = 30;

    public function key(): string
    {
        return 'permit-to-work';
    }

    public function title(): string
    {
        return 'Laporan Permit To Work Pembangkit';
    }

    public function kop(): string
    {
        return 'LAPORAN PERMIT TO WORK PEMBANGKIT';
    }

    public function description(): string
    {
        return 'Izin kerja (Permit To Work) yang diisi Operasi: uraian pekerjaan, tanggal, status Open/Close, dan foto eviden dengan total per status.';
    }

    public function orientation(): string
    {
        return 'portrait';
    }

    public function fromOperasi(): bool
    {
        return true;
    }

    public function entryName(): string
    {
        return 'PTW';
    }

    public function columns(): array
    {
        $status = fn (string $key, string $label): array => self::col($key, $label, 'check', ['group' => 'STATUS', 'exclusive' => 'status', 'align' => 'c', 'width' => 80]);

        return [
            self::col('uraian', 'URAIAN', 'text', ['width' => 230]),
            self::col('tanggal', 'TANGGAL', 'date', ['align' => 'c', 'width' => 110]),
            $status('open', 'OPEN'),
            $status('close', 'CLOSE'),
            self::col('eviden', 'EVIDEN FOTO', 'image', ['align' => 'c', 'width' => 105]),
        ];
    }

    public function sections(): array
    {
        return [self::section('ptw', 'LAPORAN PTW PEMBANGKIT', [], self::ROWS, ['open', 'close'])];
    }

    public function notes(): array
    {
        return ['Status diisi salah satu: OPEN (izin kerja masih berjalan) atau CLOSE (pekerjaan selesai & izin ditutup).'];
    }

    public function summary(array $rows): ?array
    {
        $permits = collect($rows)->flatten(1)->filter(fn (array $row): bool => trim((string) ($row['uraian'] ?? '')) !== '' || ! empty($row['tanggal']));
        $open = $permits->filter(fn (array $row): bool => (int) ($row['open'] ?? 0) === 1)->count();
        $close = $permits->filter(fn (array $row): bool => (int) ($row['close'] ?? 0) === 1)->count();

        return [
            'title' => 'REKAP PERMIT TO WORK',
            'columns' => ['TOTAL PTW', 'OPEN', 'CLOSE', 'BELUM ADA STATUS'],
            'rows' => [[$permits->count(), $open, $close, $permits->count() - $open - $close]],
        ];
    }
}
