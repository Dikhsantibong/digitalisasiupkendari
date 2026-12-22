<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Kegiatan Pemeliharaan PLTD Wua-Wua, Desember 2026, from the unit's
 * daily "Rencana Kerja" (user, 2026-12-22): tanggal 1–4 and 7–10 (5–6 Des is
 * the weekend). Data only — no schema change.
 *
 * One entry per tanggal and report (Mesin / Listrik & Kontrol). Its groups
 * follow the message: a machine block (MAK #n, with its HAR P1 / P5 and the
 * team as judul) or UMUM / PdM, each task one uraian line. Hasil, material
 * and the keterangan numbers stay empty: the source is a work plan.
 *
 * Entries are filed like the page saves them: unit_id = the induk unit of the
 * PLTD Wua-Wua TL group, source_unit_id = PLTD Wua-Wua, appended after the
 * month's existing entries. An entry already there (same tanggal, report and
 * groups) is not added again; nothing is changed or deleted.
 */
return new class extends Migration
{
    private const UNIT_CODE = 'PLTD-WUAWUA';

    private const YEAR = 2026;

    private const MONTH = 12;

    /**
     * @var list<array{0: string, 1: string, 2: list<array{mesin: string, judul: string, jenis_har: string, uraian: list<string>}>}>
     */
    private const ENTRIES = [
        // Selasa, 1 Desember 2026
        ['2026-12-01', 'mesin', [
            ['mesin' => 'MAK #4', 'judul' => 'Rencana HAR P1', 'jenis_har' => 'P1', 'uraian' => [
                'Pembenahan kebocoran pelumas di sisi IN Rocker Arm Cyl. 7',
                'Pembenahan kebocoran pelumas di sisi pipa Push Rod Cyl. 6',
                'Pembenahan kebocoran BBM Over Flow Injection Pump Cyl. 2',
                'Perbaikan solenoid shutdown',
                'Perbaikan baut dudukan servo',
            ]],
            ['mesin' => 'UMUM', 'judul' => '', 'jenis_har' => '', 'uraian' => [
                'Pekerjaan bearing generator oleh Bermarks telah selesai',
                'Lanjut instal shaft bearing generator',
                'Pasang cover bearing generator',
            ]],
        ]],
        // Rabu, 2 Desember 2026
        ['2026-12-02', 'mesin', [
            ['mesin' => 'MAK #3', 'judul' => 'Rencana HAR P1 (Kulle & Aris)', 'jenis_har' => 'P1', 'uraian' => [
                'Cek tekanan kompresi semua cyl. head',
                'Cek timing fuel pump',
                'Cek kekencangan baut semua sistem di mesin',
                'Cek visual kondisi liner dan conrod',
                'Hydrotest dan prelube',
                'Bersihkan filter COC, BBM dan pelumas yang kecil',
                'Bersihkan body mesin dan lantai sekitaran mesin',
                'Benahi gland packing COC',
                'Benahi pipa in pelumas rocker arm cyl. 1',
            ]],
            ['mesin' => 'MAK #3', 'judul' => 'Jamain, Callu, Dangker, Kamrin & anak PKL', 'jenis_har' => 'P1', 'uraian' => [
                'Turunkan element radiator air yang bocor',
                'Pasang element radiator yang standby',
            ]],
        ]],
        ['2026-12-02', 'listrik', [
            ['mesin' => 'MAK #1', 'judul' => 'Tim Listrik', 'jenis_har' => 'P1', 'uraian' => [
                'Mengikuti skup P1 MAK #1',
                'Jika pengecekan sudah normal, pemasangan bearing generator',
                'Pemasangan cover exciter generator',
            ]],
        ]],
        // Kamis, 3 Desember 2026
        ['2026-12-03', 'mesin', [
            ['mesin' => 'MAK #5', 'judul' => 'Rencana HAR P1 (Callu, Jamain & Kulle)', 'jenis_har' => 'P1', 'uraian' => [
                'Cek tekanan kompresi semua cyl. head',
                'Cek timing fuel pump',
                'Cek kekencangan baut semua sistem di mesin',
                'Cek visual kondisi liner dan conrod',
                'Hydrotest dan prelube',
                'Bersihkan filter COC, BBM dan pelumas yang kecil',
                'Bersihkan body mesin dan lantai sekitaran mesin',
                'Cek baut cover double gear',
                'Pengecekan RPM',
            ]],
            ['mesin' => 'MAK #3', 'judul' => 'Aris', 'jenis_har' => '', 'uraian' => [
                'Cek visual kondisi liner cyl. 4',
            ]],
            ['mesin' => 'UMUM', 'judul' => '', 'jenis_har' => '', 'uraian' => [
                'Lanjut pekerjaan pengecatan lantai workshop',
                'Instal panel instalasi workshop',
            ]],
            ['mesin' => 'UMUM', 'judul' => 'PdM', 'jenis_har' => '', 'uraian' => [
                'Pengecekan minyak pelumas',
            ]],
        ]],
        // Jumat, 4 Desember 2026
        ['2026-12-04', 'mesin', [
            ['mesin' => 'MAK #3', 'judul' => '', 'jenis_har' => '', 'uraian' => [
                'Pengecekan solenoid shutdown',
                'Pengecekan liner cyl. 4',
                'Pembersihan lantai area mesin dan generator MAK #1 – MAK #5',
            ]],
            ['mesin' => 'UMUM', 'judul' => '', 'jenis_har' => '', 'uraian' => [
                'Pembersihan area pencucian filter',
                'Pengecatan lantai workshop',
                'Regen water softener, backwash air RO',
            ]],
        ]],
        // Senin, 7 Desember 2026
        ['2026-12-07', 'mesin', [
            ['mesin' => 'UMUM', 'judul' => '', 'jenis_har' => '', 'uraian' => [
                'Pembersihan area engine MAK #1 – MAK #5',
                'Pembersihan area workshop',
                'Penggantian filter air RO',
                'Pengambilan sampel pelumas all engine',
                'Lanjut perakitan instalasi panel workshop',
                'Lanjut pengecatan jalur pejalan kaki ruang workshop',
            ]],
        ]],
        // Selasa, 8 Desember 2026
        ['2026-12-08', 'mesin', [
            ['mesin' => 'UMUM', 'judul' => '', 'jenis_har' => '', 'uraian' => [
                'Perbaikan pompa RO',
                'Lanjut pemasangan radiator oli MAK #3',
                'Siapkan piston untuk MAK #3 cyl. no. 4',
                'Pembersihan area lantai MAK #1 – #5',
                'Pengambilan data vibrasi MAK #1 – #5',
            ]],
        ]],
        // Rabu, 9 Desember 2026
        ['2026-12-09', 'mesin', [
            ['mesin' => 'MAK #4', 'judul' => 'Rencana HAR P5 (Rahmat & Aris)', 'jenis_har' => 'P5', 'uraian' => [
                'Cabut, bersihkan dan adjusting tekanan injektor cyl. 1–8',
                'Adjusting clearance valve',
                'Cek timing fuel pump',
                'Nolkan rack injection pump',
            ]],
            ['mesin' => 'MAK #4', 'judul' => 'Rahmat & Kamrin', 'jenis_har' => 'P5', 'uraian' => [
                'Pengambilan data defleksi',
                'Cek kekencangan baut counter weight dan conrod',
                'Cek visual kondisi liner dan conrod',
                'Backlash gear camshaft dan gear crankshaft',
            ]],
            ['mesin' => 'MAK #4', 'judul' => 'Jamain, Callu, Kulle & anak PKL', 'jenis_har' => 'P5', 'uraian' => [
                'Turunkan oil bath',
                'Semprot oil bath lalu jemur',
                'Bersihkan filter Kanagawa',
                'Bersihkan COC dan filter pelumas kecil',
                'Bersihkan filter BBM',
                'Semprot sirip-sirip radiator',
            ]],
        ]],
        ['2026-12-09', 'listrik', [
            ['mesin' => 'MAK #4', 'judul' => 'Tim Listrik', 'jenis_har' => 'P5', 'uraian' => [
                'Sesuaikan dengan skup pekerjaan P5',
            ]],
        ]],
        // Kamis, 10 Desember 2026
        ['2026-12-10', 'mesin', [
            ['mesin' => 'UMUM', 'judul' => '', 'jenis_har' => '', 'uraian' => [
                'Sosialisasi digitalisasi laporan pembangkit',
                'Pembersihan area MAK #1 – #5',
                'Siapkan intercooler type C',
                'Pengambilan data vibrasi engine MAK #4 & #5',
                'Rapikan material di area samping MAK #5',
                'Selesaikan instalasi workshop',
            ]],
        ]],
    ];

    public function up(): void
    {
        $unit = DB::table('units')->where('code', self::UNIT_CODE)->first(['id', 'service_unit_id']);
        if ($unit === null) {
            return;
        }

        $indukId = $this->indukId($unit);
        $now = now();

        DB::transaction(function () use ($unit, $indukId, $now): void {
            foreach (self::ENTRIES as [$tanggal, $category, $groups]) {
                if ($this->imported((int) $unit->id, $tanggal, $category, $groups) !== null) {
                    continue;
                }

                $last = DB::table('har_laporan_kegiatans')
                    ->where('unit_id', $indukId)->where('category', $category)
                    ->where('year', self::YEAR)->where('month', self::MONTH)
                    ->max('sort_order');

                DB::table('har_laporan_kegiatans')->insert([
                    'unit_id' => $indukId,
                    'source_unit_id' => $unit->id,
                    'category' => $category,
                    'year' => self::YEAR,
                    'month' => self::MONTH,
                    'sort_order' => $last === null ? 0 : (int) $last + 1,
                    'activity_date' => $tanggal,
                    'groups' => json_encode($groups, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    /**
     * Removes exactly the entries this import added (same tanggal, report and
     * groups, nothing filled in on the page since).
     */
    public function down(): void
    {
        $unitId = DB::table('units')->where('code', self::UNIT_CODE)->value('id');
        if ($unitId === null) {
            return;
        }

        foreach (self::ENTRIES as [$tanggal, $category, $groups]) {
            $id = $this->imported((int) $unitId, $tanggal, $category, $groups, untouched: true);
            if ($id !== null) {
                DB::table('har_laporan_kegiatans')->where('id', $id)->delete();
            }
        }
    }

    /**
     * The induk unit the Laporan Kegiatan page files PLTD Wua-Wua under: the
     * first active unit (by id) of its UL that is not led by its own TL Ophar,
     * else PLTD Wua-Wua itself.
     */
    private function indukId(object $unit): int
    {
        if ($unit->service_unit_id === null) {
            return (int) $unit->id;
        }

        $first = DB::table('units')
            ->where('service_unit_id', $unit->service_unit_id)
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('tl_structure')->orWhere('tl_structure', '!=', 'ophar'))
            ->orderBy('id')
            ->value('id');

        return (int) ($first ?? $unit->id);
    }

    /**
     * The id of an entry of PLTD Wua-Wua with this tanggal, report and groups.
     *
     * @param  list<array{mesin: string, judul: string, jenis_har: string, uraian: list<string>}>  $groups
     */
    private function imported(int $unitId, string $tanggal, string $category, array $groups, bool $untouched = false): ?int
    {
        $candidates = DB::table('har_laporan_kegiatans')
            ->where('source_unit_id', $unitId)->where('category', $category)
            ->where('year', self::YEAR)->where('month', self::MONTH)
            ->whereDate('activity_date', $tanggal)
            ->when($untouched, fn ($query) => $query
                ->whereNull('input_by')->whereNull('hasil_pekerjaan')->whereNull('photos')
                ->whereNull('material_nama')->whereNull('no_sr_ba')->whereNull('no_wo_spki'))
            ->orderBy('id')
            ->get(['id', 'groups']);

        $wanted = $this->normalized($groups);
        foreach ($candidates as $candidate) {
            if ($this->normalized(json_decode((string) $candidate->groups, true)) === $wanted) {
                return (int) $candidate->id;
            }
        }

        return null;
    }

    /**
     * The groups with every key sorted: MySQL stores a JSON object's keys in
     * its own order, so two equal entries may come back differently ordered.
     */
    private function normalized(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn (mixed $item): mixed => $this->normalized($item), $value);
    }
};
