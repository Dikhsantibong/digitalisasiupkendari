<?php

namespace App\Support;

/**
 * The CBM/PDM measurement formulir of UP Kendari (user, 2026-12-24), typed and
 * printed like the Excel of the user: "FORMULIR PENGUKURAN DAN PENGAMBILAN DATA
 * (CBM/PDM)". All share one table, page and PDF; a new formulir is one entry
 * here plus its thin page and menu.
 *
 * - `identity`: the lines above the table besides Unit, Engine and Tanggal;
 * - `column_group`: a title over every column ("Bar");
 * - `rows`: the measured lines. `no` is printed on the first row of a number,
 *   `group` is the upright text left of the rows that share it, `defaults` are
 *   the values a new formulir starts with (the standards of the user);
 * - `text_no`: the number of the Analisa line; Rekomendasi and Keterangan follow.
 *
 * GAP and STATUS are typed, not computed: the filled samples of the user follow
 * no single formula.
 */
final class UpKendariFormulir
{
    public const HEADING = ['LAPORAN CBM & PDM UP KENDARI', 'FORMULIR PENGUKURAN DAN PENGAMBILAN DATA (CBM/PDM)'];

    /** @var array<string, string> */
    public const IDENTITY_LABELS = [
        'nomor_seri' => 'Nomor Seri',
        'titik_ambil_data' => 'Titik Ambil Data',
        'merk_tipe_oli' => 'Merk & Type Oli',
    ];

    /** @var array<string, string> */
    public const TEXTS = ['analisa' => 'Analisa', 'rekomendasi' => 'Rekomendasi', 'keterangan' => 'Keterangan'];

    private const STANDARD = ['key' => 'standard', 'no' => 1, 'label' => 'Standard', 'group' => null, 'defaults' => []];

    private const HASIL = ['key' => 'hasil', 'no' => 2, 'label' => 'HASIL UKUR', 'group' => null, 'defaults' => []];

    private const GAP = ['key' => 'gap', 'no' => 3, 'label' => 'GAP', 'group' => null, 'defaults' => []];

    private const STATUS = ['key' => 'status', 'no' => 4, 'label' => 'STATUS', 'group' => null, 'defaults' => []];

    /**
     * @var array<string, array{
     *     title: string,
     *     identity: list<string>,
     *     column_group: string|null,
     *     columns: list<array{key: string, label: string, unit: string|null}>,
     *     rows: list<array{key: string, no: int, label: string, group: string|null, defaults: array<string, string>}>,
     *     text_no: int
     * }>
     */
    public const FORMS = [
        'kualitas-oli' => [
            'title' => 'Formulir Pengukuran Kualitas Oli',
            'identity' => ['nomor_seri', 'titik_ambil_data', 'merk_tipe_oli'],
            'column_group' => null,
            'columns' => [
                ['key' => 'aw_additive', 'label' => 'AW ADDITIVE', 'unit' => '%'],
                ['key' => 'viscosity_40', 'label' => 'VISKOSITAS 40°C', 'unit' => 'cSt'],
                ['key' => 'viscosity_100', 'label' => 'VISKOSITAS 100°C', 'unit' => 'cSt'],
                ['key' => 'tbn', 'label' => 'TBN', 'unit' => 'mgKOH/g'],
                ['key' => 'water_content', 'label' => 'WATER CONTENT', 'unit' => 'ppm'],
                ['key' => 'glycol', 'label' => 'GLYCOL', 'unit' => '%'],
                ['key' => 'nitration', 'label' => 'NITRATION', 'unit' => 'abs/0,1m'],
                ['key' => 'oxidation', 'label' => 'OXIDATION', 'unit' => 'abs/0,1m'],
                ['key' => 'soot', 'label' => 'SOOT', 'unit' => '%/wt'],
                ['key' => 'sulfation', 'label' => 'SULFATION', 'unit' => 'abs/0,1m'],
            ],
            'rows' => [self::STANDARD, self::HASIL, self::GAP, self::STATUS],
            'text_no' => 5,
        ],
        'kualitas-air' => [
            'title' => 'Formulir Pengukuran Kualitas Air',
            'identity' => ['nomor_seri', 'titik_ambil_data'],
            'column_group' => null,
            'columns' => [
                ['key' => 'conductivity', 'label' => 'Conductivity', 'unit' => 'µS/cm'],
                ['key' => 'tds', 'label' => 'TDS', 'unit' => 'ppm'],
                ['key' => 'ph', 'label' => 'PH', 'unit' => null],
                ['key' => 'caco3', 'label' => 'CaCO3', 'unit' => 'ppm'],
                ['key' => 'temperatur', 'label' => 'Temperatur', 'unit' => '°C'],
            ],
            'rows' => [
                [...self::STANDARD, 'defaults' => ['conductivity' => '200-500', 'tds' => '150-200', 'ph' => '6,5 - 8', 'caco3' => '0-60', 'temperatur' => '0°C-35°C']],
                ['key' => 'raw_water', 'no' => 2, 'label' => 'Raw Water', 'group' => 'TITIK AMBIL DATA', 'defaults' => []],
                ['key' => 'make_up', 'no' => 2, 'label' => 'Make Up', 'group' => 'TITIK AMBIL DATA', 'defaults' => []],
                self::GAP,
                self::STATUS,
            ],
            'text_no' => 5,
        ],
        'tekanan-pembakaran' => [
            'title' => 'Formulir Pengukuran Tekanan Pembakaran',
            'identity' => ['nomor_seri', 'titik_ambil_data'],
            'column_group' => 'Bar',
            'columns' => [
                ['key' => 'cyl_1', 'label' => 'Cyl Head 1', 'unit' => null],
                ['key' => 'cyl_2', 'label' => 'Cyl Head 2', 'unit' => null],
                ['key' => 'cyl_3', 'label' => 'Cyl Head 3', 'unit' => null],
                ['key' => 'cyl_4', 'label' => 'Cyl Head 4', 'unit' => null],
                ['key' => 'cyl_5', 'label' => 'Cyl Head 5', 'unit' => null],
                ['key' => 'cyl_6', 'label' => 'Cyl Head 6', 'unit' => null],
                ['key' => 'cyl_7', 'label' => 'Cyl Head 7', 'unit' => null],
                ['key' => 'cyl_8', 'label' => 'Cyl Head 8', 'unit' => null],
                ['key' => 'cyl_9', 'label' => 'Cyl Head 9', 'unit' => null],
                ['key' => 'cyl_10', 'label' => 'Cyl Head 10', 'unit' => null],
            ],
            'rows' => [self::STANDARD, self::HASIL, self::GAP, self::STATUS],
            'text_no' => 5,
        ],
        'vibrasi-rotation' => [
            'title' => 'Formulir Pengukuran Vibrasi Rotation',
            'identity' => ['nomor_seri', 'titik_ambil_data'],
            'column_group' => 'RMS (mm/s)',
            'columns' => [
                ['key' => 'mesin', 'label' => 'Mesin', 'unit' => null],
                ['key' => 'generator', 'label' => 'Generator', 'unit' => null],
            ],
            'rows' => [self::STANDARD, self::HASIL, self::GAP, self::STATUS],
            'text_no' => 5,
        ],
        'kebisingan' => [
            'title' => 'Formulir Pengukuran Kebisingan',
            'identity' => ['nomor_seri'],
            'column_group' => null,
            'columns' => [['key' => 'db', 'label' => 'dB(A)', 'unit' => null]],
            // The numbers (2, then 5) are those of the user's sheet.
            'rows' => [
                ['key' => 'standard', 'no' => 1, 'label' => 'NILAI AMBANG BATAS (NAB)', 'group' => null, 'defaults' => ['db' => '85 dB(A)']],
                ['key' => 'kantor_utama', 'no' => 2, 'label' => 'Kantor Utama', 'group' => 'TITIK AMBIL DATA', 'defaults' => []],
                ['key' => 'pos_security', 'no' => 2, 'label' => 'Pos Security', 'group' => 'TITIK AMBIL DATA', 'defaults' => []],
                ['key' => 'control_room', 'no' => 2, 'label' => 'Lokal Control Room', 'group' => 'TITIK AMBIL DATA', 'defaults' => []],
                ['key' => 'workshop', 'no' => 2, 'label' => 'Workshop', 'group' => 'TITIK AMBIL DATA', 'defaults' => []],
                ['key' => 'ruang_mesin', 'no' => 2, 'label' => 'Ruang Mesin (Lokal)', 'group' => 'TITIK AMBIL DATA', 'defaults' => []],
                ['key' => 'penerimaan_bbm', 'no' => 2, 'label' => 'Penerimaan Bahan Bakar', 'group' => 'TITIK AMBIL DATA', 'defaults' => []],
                ['key' => 'gap', 'no' => 5, 'label' => 'GAP', 'group' => null, 'defaults' => []],
                ['key' => 'status', 'no' => 6, 'label' => 'STATUS', 'group' => null, 'defaults' => []],
            ],
            'text_no' => 7,
        ],
    ];

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::FORMS);
    }

    /**
     * The rows that hold a measured value (not the standard, GAP or STATUS).
     *
     * @return list<string>
     */
    public static function measuredRows(string $formulir): array
    {
        return array_values(array_diff(array_column(self::FORMS[$formulir]['rows'], 'key'), ['standard', 'gap', 'status']));
    }

    /**
     * Every cell of the table: what was saved, or the standards of a new formulir.
     *
     * @param  array<string, array<string, mixed>>|null  $saved
     * @return array<string, array<string, string>>
     */
    public static function values(string $formulir, ?array $saved = null): array
    {
        $definition = self::FORMS[$formulir];
        $values = [];
        foreach ($definition['rows'] as $row) {
            foreach (array_column($definition['columns'], 'key') as $column) {
                $value = $saved === null ? ($row['defaults'][$column] ?? '') : ($saved[$row['key']][$column] ?? '');
                $values[$row['key']][$column] = trim((string) $value);
            }
        }

        return $values;
    }
}
