<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Penerimaan BBM Via Mobil Transportir of PLTD Wua-Wua, 1–26 Desember 2026,
 * from the unit's rekap (user, 2026-12-29): 53 delivery orders, 655.000 liter.
 * Data only — no schema change. Each delivery order becomes one Fuel Facility
 * form; what the rekap does not hold (petugas penerima, tanki storage, segel,
 * sounding, temperatur …) stays empty for the unit to fill in. The produk has
 * no field on the form and is kept in `catatan`.
 *
 * A delivery order the unit already has (however it is spaced) is not added
 * again; nothing is changed or deleted.
 */
return new class extends Migration
{
    private const UNIT_CODE = 'PLTD-WUAWUA';

    private const TRANSPORTIR = 'FRA';

    private const CATATAN = 'Produk: BIOSOLAR B50';

    /**
     * [tanggal, no. DO, no. polisi DT, pengemudi, jam keluar depot, jam tiba PLTD, volume (liter), density], in the order of the rekap.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: string}>
     */
    private const ROWS = [
        ['2026-12-01', '8147626933', '9971 LE', 'SUTAR', '14:05', '14:22', '10.000', '0,8450'],
        ['2026-12-01', '8147626934', '9762 ME', 'PARAWANSA', '14:13', '14:35', '10.000', '0,8450'],
        ['2026-12-01', '8147626935', '9512 LE', 'ASWANDI', '14:18', '14:39', '10.000', '0,8450'],
        ['2026-12-01', '8147626936', '9514 LE', 'ARIFIN', '16:05', '16:30', '10.000', '0,8450'],
        ['2026-12-01', '8147626937', '9514 LE', 'ARIFIN', '18:50', '19:26', '10.000', '0,8450'],
        ['2026-12-01', '8147626973', '8689 UE', 'YOGA', '15:50', '16:30', '15.000', '0,8450'],
        ['2026-12-01', '8147626974', '8366 UA', 'DEDI DORES', '16:40', '17:16', '15.000', '0,8450'],
        ['2026-12-01', '8147626975', '8140 UK', 'AMIRUDDIN', '17:03', '17:34', '15.000', '0,8450'],
        ['2026-12-01', '8147626976', '8689 UE', 'ASRANTO', '19:00', '19:25', '15.000', '0,8450'],
        ['2026-12-03', '8147626977', '8140 UK', 'AMIRUDDIN', '08:50', '09:14', '15.000', '0,8450'],
        ['2026-12-03', '8147626978', '8689 UE', 'ASRANTO', '09:18', '09:38', '15.000', '0,8450'],
        ['2026-12-03', '8147626979', '8366 UA', 'DEDI DORES', '09:00', '09:30', '15.000', '0,8450'],
        ['2026-12-03', '8147626980', '8227 UL', 'AMIRUDDIN', '09:43', '10:03', '15.000', '0,8450'],
        ['2026-12-03', '8147626981', '8140 UK', 'AKHMAD ISRA', '13:41', '14:00', '15.000', '0,8450'],
        ['2026-12-03', '8147626982', '8366 UA', 'DEDI DORES', '13:56', '14:20', '15.000', '0,8450'],
        ['2026-12-03', '8147626938', '9971 LE', 'SUTAR', '10:31', '11:00', '10.000', '0,8450'],
        ['2026-12-03', '8147626939', '9514 LE', 'HENDRA', '13:27', '14:00', '10.000', '0,8450'],
        ['2026-12-05', '8147844264', '9514 LE', 'HENDRA', '12:15', '12:50', '10.000', '0,8450'],
        ['2026-12-05', '8147844265', '9512 LE', 'ASWANDI', '13:42', '14:00', '10.000', '0,8450'],
        ['2026-12-05', '8147844266', '9895 KE', 'MUH. ASRIADI', '14:26', '14:48', '10.000', '0,8450'],
        ['2026-12-05', '8147844267', '9514 LE', 'HENDRA', '15:16', '15:45', '10.000', '0,8450'],
        ['2026-12-05', '8147844279', '8634 UE', 'SULKIFLI', '13:45', '14:03', '15.000', '0,8450'],
        ['2026-12-05', '8147844280', '8689 UE', 'ASRANTO', '14:57', '15:20', '15.000', '0,8450'],
        ['2026-12-14', '8148171046', '9895 KE', 'MUH. ASRIADI', '09:26', '09:55', '10.000', '0,8450'],
        ['2026-12-14', '8148171047', '9512 LE', 'ASWANDI', '08:27', '08:35', '10.000', '0,8450'],
        ['2026-12-14', '8148171048', '9622 ME', 'RUDIANTO', '10:48', '11:19', '10.000', '0,8450'],
        ['2026-12-14', '8148171049', '9971 LE', 'SUTAR', '13:24', '13:44', '10.000', '0,8450'],
        ['2026-12-14', '8148171050', '9512 LE', 'ASWANDI', '15:20', '15:56', '10.000', '0,8450'],
        ['2026-12-14', '8148171051', '9762 ME', 'PARAWANSA', '17:10', '17:37', '10.000', '0,8450'],
        ['2026-12-14', '8148171061', '8689 UE', 'ASRANTO', '09:33', '09:52', '15.000', '0,8450'],
        ['2026-12-14', '8148171062', '8366 UA', 'DEDI DORES', '09:44', '10:04', '15.000', '0,8450'],
        ['2026-12-14', '8148171063', '8689 UE', 'ASRANTO', '17:03', '17:32', '15.000', '0,8450'],
        ['2026-12-14', '8148171064', '8632 UE', 'JUFRI', '16:27', '16:52', '15.000', '0,8450'],
        ['2026-12-17', '8148288223', '9512 LE', 'ASWANDI', '15:26', '15:55', '10.000', '0,8370'],
        ['2026-12-17', '8148288269', '8366 UA', 'DEDI DORES', '14:10', '14:40', '15.000', '0,8370'],
        ['2026-12-17', '8148288222', '9514 LE', 'HENDRA', '12:46', '13:10', '10.000', '0,8370'],
        ['2026-12-17', '8148288220', '9512 LE', 'ASWANDI', '09:18', '09:55', '10.000', '0,8370'],
        ['2026-12-17', '8148288268', '8366 UA', 'DEDI DORES', '09:00', '09:35', '15.000', '0,8370'],
        ['2026-12-17', '8148288221', '9514 LE', 'HENDRA', '08:50', '09:15', '10.000', '0,8450'],
        ['2026-12-18', '8148171052', '9971 LE', 'YOGA', '18:05', '18:33', '10.000', '0,8450'],
        ['2026-12-18', '8148171053', '9622 ME', 'RUDI/BODIWEN', '20:10', '20:40', '10.000', '0,8450'],
        ['2026-12-18', '8148171054', '9512 LE', 'ASWANDI', '21:16', '21:46', '10.000', '0,8450'],
        ['2026-12-18', '8148171065', '8227 UL', 'SURYA', '09:30', '10:04', '15.000', '0,8450'],
        ['2026-12-22', '8148518119', '9514 LE', 'HENDRA', '17:25', '17:40', '10.000', '0,8450'],
        ['2026-12-22', '8148518124', '8632 UE', 'JUFRI', '16:52', '17:20', '15.000', '0,8450'],
        ['2026-12-22', '8148518125', '8366 UA', 'DEDI DORES', '16:08', '16:30', '15.000', '0,8450'],
        ['2026-12-22', '8148519120', '9622 ME', 'RUDI BODIWEN', '18:35', '19:00', '10.000', '0,8450'],
        ['2026-12-26', '8148632173', '8227 UL', 'AMIRUDDIN', '12:28', '12:52', '15.000', '0,8450'],
        ['2026-12-26', '8148632149', '9762 ME', 'SURYA', '13:18', '13:44', '10.000', '0,8450'],
        ['2026-12-26', '8148632174', '8227 UL', 'AMIRUDDIN', '17:20', '17:44', '15.000', '0,8450'],
        ['2026-12-26', '8148632175', '8689 UE', 'MARYANTO', '18:12', '18:22', '15.000', '0,8260'],
        ['2026-12-26', '8148632176', '8366 UA', 'DEDI DORES', '18:40', '19:05', '15.000', '0,8260'],
        ['2026-12-26', '8148632150', '9762 ME', 'SURYA', '18:40', '19:20', '10.000', '0,8260'],
    ];

    public function up(): void
    {
        $unitId = DB::table('units')->where('code', self::UNIT_CODE)->value('id');
        if ($unitId === null) {
            return;
        }

        $digits = fn (?string $number): string => (string) preg_replace('/\D/', '', (string) $number);
        $known = DB::table('fuel_facility_bbm_receipts')
            ->where('unit_id', $unitId)
            ->pluck('no_delivery_order')
            ->mapWithKeys(fn (?string $number): array => [$digits($number) => true]);
        $now = now();

        DB::transaction(function () use ($unitId, $known, $now): void {
            foreach (self::ROWS as [$tanggal, $deliveryOrder, $noPol, $pengemudi, $keluar, $tiba, $volume, $density]) {
                if ($known->has($deliveryOrder)) {
                    continue;
                }

                DB::table('fuel_facility_bbm_receipts')->insert([
                    'unit_id' => $unitId,
                    'transport_mode' => 'mobil',
                    'tanggal' => $tanggal,
                    'no_dokumen' => 'FMKD-309-4.1.3.c.d.a.001',
                    'revisi' => '-',
                    'tanggal_dokumen' => '-',
                    'no_delivery_order' => $deliveryOrder,
                    'transportir' => self::TRANSPORTIR,
                    'volume_angkut' => $volume.' L',
                    'density' => $density,
                    'lokasi_ttd' => 'KENDARI',
                    'tanggal_ttd' => $tanggal,
                    'nama_transportir' => $pengemudi,
                    'catatan' => self::CATATAN,
                    'details' => json_encode([
                        'jam_keluar_depot' => $keluar,
                        'jam_masuk_pltd' => $tiba,
                        'no_pol_transportir' => 'DT '.$noPol,
                        'no_segel' => '',
                        'kompartemen' => array_fill(0, 3, [
                            'kondisi_segel' => '',
                            'sounding_depot' => '',
                            'sounding_pltd' => '',
                            'mutu_bbm' => '',
                            'flowmeter_sebelum' => '',
                            'flowmeter_sesudah' => '',
                            'kondisi_tangki' => '',
                        ]),
                    ]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    /**
     * Removes only the forms this import added that nobody has saved since.
     */
    public function down(): void
    {
        $unitId = DB::table('units')->where('code', self::UNIT_CODE)->value('id');
        if ($unitId === null) {
            return;
        }

        DB::table('fuel_facility_bbm_receipts')
            ->where('unit_id', $unitId)
            ->where('transportir', self::TRANSPORTIR)
            ->where('catatan', self::CATATAN)
            ->whereNull('input_by')
            ->whereColumn('created_at', 'updated_at')
            ->where(function (Builder $query): void {
                foreach (self::ROWS as [$tanggal, $deliveryOrder]) {
                    $query->orWhere(fn (Builder $row): Builder => $row->where('no_delivery_order', $deliveryOrder)->whereDate('tanggal', $tanggal));
                }
            })
            ->delete();
    }
};
