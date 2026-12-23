<?php

namespace App\Support;

/**
 * The Input Project of UP Kendari (user, 2026-12-24): what the Laporan CBM, PDM
 * & Maturity Level prints besides the Jadwal and the Formulir. All share one
 * table, list and form; a new input is one entry here plus its thin page and menu.
 *
 * - `noun`: one record in words ("Tambah Peralatan", "Hapus peralatan ini?");
 * - `heading`: the title above the table on paper;
 * - `fields`: text, textarea, date or select. `options` of a select is a list,
 *   or the name of a list the controller fills in ("area", "peralatan").
 *   `list` = shown in the table of the list page;
 * - `title_field`: the field that names a record;
 * - `date_field`: the field that places a record in a semester (null = always
 *   printed, whatever the period);
 * - `files`: the uploads of a record (null = none), `pdf` = PDF next to photos;
 * - `specs`: the record has a table of specifications.
 *
 * @phpstan-type ProjectField array{key: string, label: string, type: string, required?: bool, options?: list<string>|string, list?: bool, max?: int, placeholder?: string}
 */
final class UpKendariProject
{
    public const HEADING = 'LAPORAN CBM, PDM & MATURITY LEVEL UPDK KENDARI';

    /** The kinds of Dokumentasi & Lampiran: the attachments the report closes with. */
    public const LAMPIRAN = [
        'Dokumentasi Kegiatan',
        'Hasil Pengukuran Oli',
        'Hasil Pengukuran Air Pendingin',
        'Hasil Pengukuran BBM',
        'Hasil Pengukuran Tekanan Bahan Bakar',
        'Hasil Pengukuran Vibrasi',
        'Hasil Pengukuran Ultrasound',
    ];

    private const CERTIFICATE_FIELDS = [
        ['key' => 'nomor', 'label' => 'Nomor Sertifikat', 'type' => 'text', 'list' => true],
        ['key' => 'penerbit', 'label' => 'Lembaga Penerbit', 'type' => 'text', 'list' => true],
        ['key' => 'tanggal_terbit', 'label' => 'Tanggal Terbit', 'type' => 'date', 'list' => true],
        ['key' => 'berlaku_sampai', 'label' => 'Berlaku Sampai', 'type' => 'date', 'list' => true],
        ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'textarea', 'list' => true],
    ];

    /**
     * @var array<string, array{title: string, noun: string, heading: string, fields: list<array<string, mixed>>, title_field: string, date_field: string|null, files: array{label: string, pdf: bool}|null, specs: bool}>
     */
    public const INPUTS = [
        'tim-maturity-level' => [
            'title' => 'Tim Maturity Level',
            'noun' => 'Anggota',
            'heading' => 'TEAM MATURITY LEVEL',
            'fields' => [
                ['key' => 'nama', 'label' => 'Nama', 'type' => 'text', 'required' => true, 'list' => true],
                ['key' => 'jabatan', 'label' => 'Jabatan', 'type' => 'text', 'list' => true],
                ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'textarea', 'list' => true],
            ],
            'title_field' => 'nama',
            'date_field' => null,
            'files' => null,
            'specs' => false,
        ],
        'data-teknis' => [
            'title' => 'Data Teknis & Peralatan',
            'noun' => 'Peralatan',
            'heading' => 'DATA TEKNIS',
            'fields' => [
                ['key' => 'nama', 'label' => 'Nama Peralatan', 'type' => 'text', 'required' => true, 'list' => true],
                ['key' => 'area', 'label' => 'Area/Unit', 'type' => 'select', 'options' => 'area', 'required' => true, 'list' => true],
                ['key' => 'tipe', 'label' => 'Type/Model', 'type' => 'text', 'list' => true],
                ['key' => 'jumlah', 'label' => 'Jumlah', 'type' => 'text', 'max' => 30, 'list' => true],
                ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text', 'list' => true, 'placeholder' => 'Baik'],
            ],
            'title_field' => 'nama',
            'date_field' => null,
            'files' => ['label' => 'Dokumentasi Alat', 'pdf' => false],
            'specs' => true,
        ],
        'daftar-ik' => [
            'title' => 'Daftar IK',
            'noun' => 'Instruksi Kerja',
            'heading' => 'DAFTAR INSTRUKSI KERJA (IK)',
            'fields' => [
                ['key' => 'judul', 'label' => 'Judul IK', 'type' => 'text', 'required' => true, 'list' => true],
                ['key' => 'nomor', 'label' => 'Nomor Dokumen', 'type' => 'text', 'list' => true],
                ['key' => 'tanggal_terbit', 'label' => 'Tanggal Terbit', 'type' => 'date', 'list' => true],
                ['key' => 'revisi', 'label' => 'Revisi', 'type' => 'text', 'max' => 30, 'list' => true],
                ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'textarea', 'list' => true],
            ],
            'title_field' => 'judul',
            'date_field' => null,
            'files' => ['label' => 'Dokumen IK', 'pdf' => true],
            'specs' => false,
        ],
        'sertifikat-kompetensi' => [
            'title' => 'Sertifikat Kompetensi',
            'noun' => 'Sertifikat',
            'heading' => 'DAFTAR SERTIFIKAT KOMPETENSI',
            'fields' => [
                ['key' => 'nama', 'label' => 'Nama Pegawai', 'type' => 'text', 'required' => true, 'list' => true],
                ['key' => 'judul', 'label' => 'Kompetensi', 'type' => 'text', 'required' => true, 'list' => true],
                ...self::CERTIFICATE_FIELDS,
            ],
            'title_field' => 'nama',
            'date_field' => null,
            'files' => ['label' => 'Berkas Sertifikat', 'pdf' => true],
            'specs' => false,
        ],
        'sertifikat-peralatan' => [
            'title' => 'Sertifikat Peralatan',
            'noun' => 'Sertifikat',
            'heading' => 'DAFTAR SERTIFIKAT PERALATAN',
            'fields' => [
                ['key' => 'nama', 'label' => 'Nama Peralatan', 'type' => 'select', 'options' => 'peralatan', 'required' => true, 'list' => true],
                ['key' => 'judul', 'label' => 'Jenis Sertifikat', 'type' => 'text', 'required' => true, 'list' => true, 'placeholder' => 'Kalibrasi'],
                ...self::CERTIFICATE_FIELDS,
            ],
            'title_field' => 'nama',
            'date_field' => null,
            'files' => ['label' => 'Berkas Sertifikat', 'pdf' => true],
            'specs' => false,
        ],
        'lampiran' => [
            'title' => 'Dokumentasi & Lampiran',
            'noun' => 'Lampiran',
            'heading' => 'DOKUMENTASI & LAMPIRAN',
            'fields' => [
                ['key' => 'jenis', 'label' => 'Jenis Lampiran', 'type' => 'select', 'options' => self::LAMPIRAN, 'required' => true, 'list' => true],
                ['key' => 'tanggal', 'label' => 'Tanggal', 'type' => 'date', 'required' => true, 'list' => true],
                ['key' => 'lokasi', 'label' => 'Lokasi', 'type' => 'select', 'options' => 'area', 'list' => true],
                ['key' => 'judul', 'label' => 'Uraian', 'type' => 'text', 'required' => true, 'list' => true],
                ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'textarea', 'list' => true],
            ],
            'title_field' => 'judul',
            'date_field' => 'tanggal',
            'files' => ['label' => 'Foto & Berkas', 'pdf' => true],
            'specs' => false,
        ],
    ];

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::INPUTS);
    }

    /**
     * Every field of the input as text, "" where nothing is filled in.
     *
     * @param  array<string, mixed>|null  $data
     * @return array<string, string>
     */
    public static function data(string $input, ?array $data = null): array
    {
        return collect(self::INPUTS[$input]['fields'])
            ->mapWithKeys(fn (array $field): array => [$field['key'] => trim((string) ($data[$field['key']] ?? ''))])
            ->all();
    }

    /**
     * The specification table, without empty lines.
     *
     * @param  array<string, mixed>|null  $specs
     * @return array{judul: string, items: list<array{label: string, isi: string}>}
     */
    public static function specs(?array $specs = null): array
    {
        return [
            'judul' => trim((string) ($specs['judul'] ?? '')),
            'items' => collect((array) ($specs['items'] ?? []))
                ->map(fn (mixed $item): array => [
                    'label' => trim((string) (((array) $item)['label'] ?? '')),
                    'isi' => trim(str_replace("\r\n", "\n", (string) (((array) $item)['isi'] ?? ''))),
                ])
                ->reject(fn (array $item): bool => $item['label'] === '' && $item['isi'] === '')
                ->values()->all(),
        ];
    }
}
