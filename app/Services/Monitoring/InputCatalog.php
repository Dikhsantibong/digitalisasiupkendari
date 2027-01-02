<?php

namespace App\Services\Monitoring;

use App\Http\Controllers\Pdm\FormulirHubController;
use App\Support\HarLembar\HarLembars;
use App\Support\HarTabel\HarTabels;
use App\Support\K3FormulirRegistry;
use App\Support\LogistikForms\LogistikForms;
use App\Support\LogistikJadwal;
use App\Support\PdmForms\PdmForms;

/**
 * Every input of every module the Monitoring checks for completeness, read
 * straight from its table (no model needed): how a unit fills it in a month
 * and the page that opens it.
 *
 * Kinds:
 * - month   — rows with year & month (jadwal, monthly forms): filled or not;
 * - year    — yearly plans (year only): filled or not;
 * - date    — rows dated inside the month (`date` column): filled or not;
 * - daily   — one entry per day (`date` column): days filled ÷ days due;
 * - daily_day — like daily, but the day is an integer `day` column with year & month;
 * - daily_engine — one entry per machine per day: (machine, day) filled ÷ machines × days due;
 * - period  — rows of a report period (report_period_id → report_periods);
 * - count   — distinct values of `distinct` with year & month ÷ `expected` (e.g. 3 Berita Acara).
 * `unit` names a column holding the pembangkit of a row filed under its UL's head unit (null = unit_id).
 * `where` adds equality filters (e.g. a form key in a shared table).
 *
 * `sources` are what the page and the report fill the sheet from on their own
 * (user, 2026-12-29: data already in the report must not read as 0%). A source
 * is a table read as above, a `derived` figure of {@see InputCompleteness}, or
 * `parts`: lists of sources of which each one filled counts for 1 (with
 * `every`: 1 once all of them are filled). `filled` names columns of which at
 * least one must hold a value.
 */
class InputCatalog
{
    /** Group key => label, in display order. */
    public const GROUPS = [
        'operasi' => 'Operasi — Project',
        'operasi_pengusahaan' => 'Operasi',
        'operator' => 'Operator',
        'har' => 'Pemeliharaan — Project',
        'har_pengusahaan' => 'Pemeliharaan',
        'k3' => 'K3 & Keamanan — Project',
        'k3_pengusahaan' => 'K3 & Keamanan',
        'logistik' => 'Logistik & Gudang',
        'pdm' => 'PdM & Maturity Level',
    ];

    /** Stand flow meter BBM of the operators: Opname BBM, else Ikhtisar Sentral. */
    private const STAND_BBM = [
        ['table' => 'operator_opnames', 'kind' => 'date', 'date' => 'tanggal', 'where' => ['jenis' => 'bbm']],
        ['table' => 'daily_engine_reports', 'kind' => 'date', 'date' => 'report_date', 'filled' => ['flowmeter_hsd_stand_akhir', 'flowmeter_mfo_stand_akhir']],
    ];

    /** Everything Pemakaian Bahan Bakar can hold or be filled from. */
    private const PEMAKAIAN_BBM = [
        ['table' => 'operasi_pemakaian_bbm', 'kind' => 'month'],
        ['table' => 'operasi_stand_meters', 'kind' => 'month'],
        ...self::STAND_BBM,
    ];

    /** PdM and Logistik show the Permit to Work of Operasi (user, 2027-01-02). */
    private const PTW_OPERASI = [['table' => 'operasi_permit_to_works', 'kind' => 'month']];

    private const OPNAME_PELUMAS = ['table' => 'operator_opnames', 'kind' => 'date', 'date' => 'tanggal', 'where' => ['jenis' => 'pelumas']];

    private const PEMAKAIAN_PELUMAS = [['table' => 'operasi_pemakaian_pelumas', 'kind' => 'month'], self::OPNAME_PELUMAS];

    /** Stand kWh Harian: Ikhtisar Sentral, else Opname kWh. */
    private const KWH_PRODUKSI = [
        ['table' => 'operator_opnames', 'kind' => 'date', 'date' => 'tanggal', 'where' => ['jenis' => 'kwh']],
        ['table' => 'daily_engine_reports', 'kind' => 'date', 'date' => 'report_date', 'filled' => ['kwh_produksi_stand_akhir']],
    ];

    /**
     * @return list<array{key: string, group: string, label: string, table: string, kind: string, date?: string, day?: string, distinct?: string, unit?: string, expected?: int, where?: array<string, int|string>, sources?: list<array<string, mixed>>, route: string, params?: array<string, string>, period: 'harian'|'bulanan'|'tahunan'}>
     */
    public function entries(): array
    {
        $entries = [
            // Operasi — Akses 1 (Koordinator Operasi): jadwal & input.
            ...$this->monthly('operasi', [
                ['operasi_flm_jadwals', 'Jadwal FLM', 'operasi.jadwal.flm.index'],
                ['operasi_5s5r_jadwals', 'Jadwal Program 5S 5R', 'operasi.jadwal.program-5s-5r.index'],
                ['operasi_meeting_shift_jadwals', 'Jadwal Meeting Shift', 'operasi.jadwal.meeting-shift.index'],
                ['operasi_inventaris_jadwals', 'Jadwal Inventarisasi Tools', 'operasi.jadwal.inventarisasi-tools.index'],
                ['kondisi_abnormals', 'Kondisi Abnormal & Gangguan', 'operasi.input.kondisi-abnormal.index'],
                ['operasi_material_peralatans', 'Material & Peralatan', 'operasi.input.material-peralatan.index'],
                ['operasi_permit_to_works', 'Permit to Work', 'operasi.input.permit-to-work.index'],
                ['operasi_flm_monitorings', 'Monitoring FLM', 'operasi.input.flm-monitoring.index'],
                ['operasi_patrol_check_mesins', 'Patrol Check Mesin', 'operasi.input.patrol-check-mesin.index'],
                ['operasi_program_5s5r_items', 'Program 5S 5R Pengoperasian', 'operasi.input.program-5s5r.index'],
            ]),
            ...$this->yearly('operasi', [
                ['operasi_pembuatan_iks', 'Jadwal Pembuatan IK', 'operasi.jadwal.pembuatan-ik.index'],
                ['operasi_data_tekniss', 'Jadwal Pembuatan Data Teknis', 'operasi.jadwal.pembuatan-data-teknis.index'],
                ['operasi_blackstart_jadwals', 'Jadwal Pemeriksaan Blackstart', 'operasi.jadwal.blackstart.index'],
                ['operasi_commissioning_tests', 'Jadwal Commissioning Test Mesin', 'operasi.jadwal.commissioning-test.index'],
                ['operasi_comm_peralatans', 'Jadwal Commissioning Peralatan', 'operasi.jadwal.commissioning-test-peralatan.index'],
                ['operasi_performance_test_mesins', 'Jadwal Performance Test Mesin', 'operasi.jadwal.performance-test.index'],
            ]),
            $this->entry('operasi', 'input_aplikasis', 'Input Data Aplikasi Pembangkit', 'operasi.input.input-aplikasi.index', 'month', ['where' => ['module' => 'operasi']]),
            $this->entry('operasi', 'operasi_checklist_commissioning_mesins', 'Checklist Commissioning Mesin', 'operasi.input.checklist-commissioning-mesin.index', 'date', ['date' => 'tanggal']),
            $this->entry('operasi', 'operasi_instruksi_kerjas', 'Instruksi Kerja (IK)', 'operasi.input.instruksi-kerja.index', 'date', ['date' => 'tanggal']),

            // Operasi — Pengusahaan (TL & Staf Operasi).
            $this->entry('operasi_pengusahaan', 'daily_engine_reports', 'Ikhtisar Sentral', 'operasi.pengusahaan.daily-report.index', 'daily_engine', [
                'date' => 'report_date',
                'sources' => [['derived' => 'ikhtisar_sentral']],
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_stand_meters', 'Stand Flow Meter BBM', 'operasi.pengusahaan.stand-meter.index', 'month', [
                'sources' => self::STAND_BBM,
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_pemakaian_pelumas', 'Pemakaian Pelumas', 'operasi.pengusahaan.pemakaian-pelumas.index', 'month', [
                'sources' => [self::OPNAME_PELUMAS],
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_pemakaian_bbm', 'Pemakaian Bahan Bakar', 'operasi.pengusahaan.pemakaian-bbm.index', 'month', [
                'sources' => [['table' => 'operasi_stand_meters', 'kind' => 'month'], ...self::STAND_BBM],
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_persediaan', 'Persediaan Bahan Bakar', 'operasi.pengusahaan.persediaan-bbm.index', 'month', [
                'where' => ['jenis' => 'bbm'],
                'sources' => [
                    ...self::PEMAKAIAN_BBM,
                    ['table' => 'fuel_receipts', 'kind' => 'date', 'date' => 'report_date'],
                    ['table' => 'fuel_facility_bbm_receipts', 'kind' => 'date', 'date' => 'tanggal'],
                ],
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_persediaan', 'Persediaan Pelumas', 'operasi.pengusahaan.persediaan-pelumas.index', 'month', [
                'where' => ['jenis' => 'pelumas'],
                'sources' => [
                    ...self::PEMAKAIAN_PELUMAS,
                    ['table' => 'lubricant_receipts', 'kind' => 'date', 'date' => 'report_date'],
                ],
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_jam_mesin', 'Jam Operasi', 'operasi.pengusahaan.jam-operasi.index', 'month', [
                'where' => ['jenis' => 'operasi'],
                'sources' => [
                    ['derived' => 'logsheet_hours', 'jenis' => 'operasi'],
                    ['derived' => 'star_stop_hours', 'category' => 'operasi', 'require_duration' => true],
                ],
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_jam_mesin', 'Jam Pemeliharaan', 'operasi.pengusahaan.jam-pemeliharaan.index', 'month', [
                'where' => ['jenis' => 'pemeliharaan'],
                'sources' => [
                    ['derived' => 'logsheet_hours', 'jenis' => 'pemeliharaan'],
                    ['derived' => 'star_stop_hours', 'category' => 'har', 'require_duration' => true],
                ],
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_jam_mesin', 'Jam Gangguan', 'operasi.pengusahaan.jam-gangguan.index', 'month', [
                'where' => ['jenis' => 'gangguan'],
                'sources' => [
                    ['derived' => 'logsheet_hours', 'jenis' => 'gangguan'],
                    ['derived' => 'star_stop_hours', 'category' => 'gangguan', 'require_duration' => true],
                ],
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_mesin_harian', 'Beban Tertinggi', 'operasi.pengusahaan.beban-tinggi.index', 'month', [
                'where' => ['jenis' => 'beban-tinggi'],
                'sources' => [['derived' => 'logsheet_peak_load']],
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_mesin_harian', 'Jumlah Kali Gangguan', 'operasi.pengusahaan.kali-gangguan.index', 'month', [
                'where' => ['jenis' => 'kali-gangguan'],
                'sources' => [
                    ['table' => 'operator_start_stops', 'kind' => 'date', 'date' => 'tanggal', 'where' => ['penyebab_stop' => 'gangguan']],
                    ['derived' => 'logsheet_gangguan'],
                    ['derived' => 'star_stop_hours', 'category' => 'gangguan'],
                ],
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_mesin_harian', 'kWh / kCal (Tara Kalor)', 'operasi.pengusahaan.tara-kalor.index', 'month', [
                'where' => ['jenis' => 'tara-kalor'],
                // Computed: liter BBM × kalor ÷ kWh, so it needs both.
                'sources' => [['parts' => [self::PEMAKAIAN_BBM, self::KWH_PRODUKSI], 'every' => true]],
            ]),
            $this->entry('operasi_pengusahaan', 'operasi_rekaps', 'BA Pemeriksaan Fisik Pelumas', 'operasi.pengusahaan.ba-fisik-pelumas.index', 'month', [
                'where' => ['jenis' => 'ba-fisik-pelumas'],
                'sources' => [...self::PEMAKAIAN_PELUMAS, ['table' => 'operasi_persediaan', 'kind' => 'month', 'where' => ['jenis' => 'pelumas']]],
            ]),
            // The documents write themselves from the sheets: BBM, pelumas, feeder and transaksi energi.
            $this->entry('operasi_pengusahaan', 'document_records', 'Berita Acara (BBM, Pelumas & Feeder)', 'operasi.pengusahaan.berita-acara.index', 'count', [
                'distinct' => 'type',
                'expected' => 4,
                'sources' => [['parts' => [
                    [$this->beritaAcara('hsd'), $this->beritaAcara('mfo'), ...self::PEMAKAIAN_BBM],
                    [$this->beritaAcara('pelumas'), ...self::PEMAKAIAN_PELUMAS],
                    [$this->beritaAcara('feeder'), ['table' => 'daily_feeder_readings', 'kind' => 'date', 'date' => 'report_date', 'filled' => ['stand_akhir']]],
                    [$this->beritaAcara('transaksi-energi'), ...self::KWH_PRODUKSI],
                ]]],
            ]),

            // Operator.
            $this->entry('operator', 'operator_logsheets', 'Logsheet Operator (per mesin)', 'operator.logsheet.index', 'daily_engine', ['date' => 'log_date']),
            $this->entry('operator', 'operator_mutasis', 'Lembar Mutasi Operator', 'operator.mutasi.index', 'daily', ['date' => 'tanggal']),
            $this->entry('operator', 'employee_presences', 'Presensi (hari ada absen)', 'operator.absensi.index', 'daily', ['date' => 'work_date']),
            $this->entry('operator', 'work_schedules', 'Jadwal Shift', 'operator.absensi.index', 'month'),

            // Pemeliharaan — Akses 1.
            ...$this->monthly('har', [
                ['har_jadwal_harians', 'Jadwal Kegiatan Harian', 'har.jadwal.harian.index'],
                ['har_jadwal_p0_p5s', 'Jadwal P0 - P5', 'har.jadwal.p0-p5.index'],
                ['har_jadwal_piket_on_calls', 'Jadwal Piket On Call', 'har.jadwal.piket-on-call.index'],
                ['har_jadwal_patrol_checks', 'Jadwal Patrol Check', 'har.jadwal.patrol-check.index'],
                ['har_jadwal_meeting_pemeliharaans', 'Jadwal Meeting Pemeliharaan', 'har.jadwal.meeting-pemeliharaan.index'],
                ['har_jadwal_5s5rs', 'Jadwal 5S 5R Pemeliharaan', 'har.jadwal.program-5s-5r.index'],
                ['kondisi_abnormals', 'Laporan Kondisi Abnormal dan Gangguan Pembangkit', 'har.input.abnormal-gangguan.index'],
                ['har_material_peralatans', 'Material & Peralatan', 'har.input.material-peralatan.index'],
                ['har_program_5s5r_items', 'Program 5S 5R', 'har.input.program-5s5r.index'],
                ['har_daily_meetings', 'Daily Meeting', 'har.formulir.daily-meeting.index'],
                ['har_logbook_mutasis', 'Logbook Mutasi', 'har.formulir.logbook-mutasi.index'],
            ]),
            ...$this->yearly('har', [['har_jadwal_pembuatan_iks', 'Jadwal Pembuatan IK', 'har.jadwal.pembuatan-ik.index']]),
            ...array_map(fn ($lembar): array => $this->entry('har', 'har_lembar_rows', $lembar->title(), "har.{$lembar->menu()}.lembar.index", $lembar->yearly() ? 'year' : 'month', ['where' => ['lembar' => $lembar->key()], 'params' => ['lembar' => $lembar->key()]]), HarLembars::all()),
            ...array_map(fn ($tabel): array => $this->entry('har', 'har_tabel_rows', $tabel->title(), "har.input.{$tabel->key()}.index", 'month', ['where' => ['tabel' => $tabel->key()]]), HarTabels::all()),
            $this->entry('har', 'input_aplikasis', 'Input Data Aplikasi Online Pemeliharaan', 'har.input.input-aplikasi.index', 'month', ['where' => ['module' => 'har']]),
            $this->entry('har', 'work_orders', 'Work Order', 'har.input.work-order.index', 'period'),
            $this->entry('har', 'service_requests', 'Service Request', 'har.input.service-request.index', 'period'),
            $this->entry('har', 'har_instruksi_kerjas', 'Instruksi Kerja (IK)', 'har.input.instruksi-kerja.index', 'date', ['date' => 'tanggal']),
            $this->entry('har', 'har_laporan_gangguans', 'Formulir Laporan Gangguan', 'har.formulir.laporan-gangguan.index', 'date', ['date' => 'tanggal_laporan']),

            // Pemeliharaan — Pengusahaan (TL & Staf): laporan kegiatan.
            $this->entry('har_pengusahaan', 'har_laporan_kegiatans', 'Laporan Kegiatan', 'har.pengusahaan.laporan-kegiatan.index', 'month', ['unit' => 'source_unit_id']),
            $this->entry('har_pengusahaan', 'maintenance_schedules', 'Rencana & Realisasi', 'har.pengusahaan.rencana-realisasi.index', 'month'),

            // K3 & Keamanan — Akses 1.
            ...$this->monthly('k3', [
                ['k3_patrol_check_jadwals', 'Jadwal Patrol Check', 'k3.jadwal.patrol-check.index'],
                ['k3_kegiatan_rutins', 'Jadwal Harian, Mingguan, Bulanan K3L', 'k3.jadwal.kegiatan-rutin.index'],
                ['accident_reports', 'Laporan Kecelakaan', 'k3.input.accident.index'],
                ['k3_air_limbahs', 'Air Limbah', 'k3.input.air-limbah.index'],
                ['fire_extinguisher_checks', 'Pemeriksaan APAR', 'k3.input.apar-check.index'],
                ['k3_cctv_lists', 'CCTV', 'k3.input.cctv.index'],
                ['k3_dokumen_iks', 'Dokumen IK', 'k3.input.dokumen-ik.index'],
                ['k3_emergency_facility_checks', 'Emergency Facility', 'k3.input.emergency-facility.index'],
                ['k3_fire_alarm_inspections', 'Fire Alarm', 'k3.input.fire-alarm.index'],
                ['k3_hydrant_inspections', 'Hydrant', 'k3.input.hydrant.index'],
                ['inspections', 'Inspeksi', 'k3.input.inspection.index'],
                ['k3_kesiapan_apds', 'Kesiapan APD', 'k3.input.kesiapan-apd.index'],
                ['k3_kondisi_k3s', 'Kondisi K3 (Unsafe Action & Condition)', 'k3.input.kondisi-k3.index'],
                ['k3_program_5s5r_items', 'Program 5S 5R K3', 'k3.input.program-5s5r.index'],
                ['k3_rambu_inspections', 'Inspeksi Rambu', 'k3.input.rambu.index'],
                ['k3_metode_pengujian_peralatans', 'Formulir Metode Pengujian', 'k3.formulir.metode-pengujian.index'],
            ]),
            ...$this->yearly('k3', [['k3_jadwal_pembuatan_iks', 'Jadwal Pembuatan IK', 'k3.jadwal.pembuatan-ik.index']]),
            $this->entry('k3', 'security_patrols', 'Patrol Keamanan', 'k3.input.patrol.index', 'date', ['date' => 'patrol_date']),
            ...array_map(fn (string $form): array => $this->entry('k3', 'k3_formulir_records', 'Formulir '.K3FormulirRegistry::get($form)['title'], 'k3.formulir.record.index', 'month', ['where' => ['form' => $form], 'params' => ['form' => $form]]), K3FormulirRegistry::keys()),

            // K3 & Keamanan — Pengusahaan (juga menghitung sumber otomatis dari Input Project K3 & Jam Kerja).
            ...$this->monthly('k3_pengusahaan', [
                ['k3_pengusahaan_time_frames', 'Time Frame Kinerja', 'k3.pengusahaan.time-frame.index'],
                ['k3_pengusahaan_kecelakaan_instalasis', 'Kecelakaan Instalasi', 'k3.pengusahaan.kecelakaan-instalasi.index', [
                    ['table' => 'accident_reports', 'kind' => 'month', 'where' => ['category' => 'instalasi']],
                ]],
                ['k3_pengusahaan_kecelakaan_masyarakats', 'Kecelakaan Masyarakat', 'k3.pengusahaan.kecelakaan-masyarakat.index', [
                    ['table' => 'accident_reports', 'kind' => 'month', 'where' => ['category' => 'masyarakat']],
                ]],
                ['k3_pengusahaan_jam_kerjas', 'Jam Kerja', 'k3.pengusahaan.jam-kerja.index'],
                ['k3_pengusahaan_jam_kerja_bulanans', 'Jam Kerja Bulanan', 'k3.pengusahaan.jam-kerja-bulanan.index', [
                    ['table' => 'k3_pengusahaan_jam_kerjas', 'kind' => 'month'],
                ]],
                ['k3_pengusahaan_apar_apabs', 'APAR & APAB', 'k3.pengusahaan.apar-apab.index', [
                    ['table' => 'fire_extinguisher_checks', 'kind' => 'month'],
                ]],
                ['k3_pengusahaan_apats', 'APAT', 'k3.pengusahaan.apat.index'],
                ['k3_pengusahaan_hydrants', 'Hydrant', 'k3.pengusahaan.hydrant.index', [
                    ['table' => 'k3_hydrant_inspections', 'kind' => 'month'],
                ]],
                ['k3_pengusahaan_fire_alarms', 'Fire Alarm', 'k3.pengusahaan.fire-alarm.index', [
                    ['table' => 'k3_fire_alarm_inspections', 'kind' => 'month'],
                ]],
                ['k3_pengusahaan_alat_tanggap_darurats', 'Alat Tanggap Darurat', 'k3.pengusahaan.alat-tanggap-darurat.index'],
                ['k3_pengusahaan_emergency_facilities', 'Emergency Facility', 'k3.pengusahaan.emergency-facility.index', [
                    ['table' => 'k3_emergency_facility_checks', 'kind' => 'month'],
                    ['table' => 'emergency_facility_checks', 'kind' => 'month'],
                    ['table' => 'fire_extinguisher_checks', 'kind' => 'month'],
                    ['table' => 'k3_hydrant_inspections', 'kind' => 'month'],
                    ['table' => 'k3_fire_alarm_inspections', 'kind' => 'month'],
                ]],
                ['k3_pengusahaan_pemeriksaan_p3ks', 'Pemeriksaan P3K', 'k3.pengusahaan.pemeriksaan-p3k.index', [
                    ['derived' => 'k3_inspection', 'form_code' => 'isi-p3k'],
                ]],
                ['k3_pengusahaan_inventaris_apds', 'Inventaris APD', 'k3.pengusahaan.inventaris-apd.index'],
                ['k3_pengusahaan_inspeksi_rambus', 'Inspeksi Rambu', 'k3.pengusahaan.inspeksi-rambu.index', [
                    ['table' => 'k3_rambu_inspections', 'kind' => 'month'],
                ]],
                ['k3_pengusahaan_inspeksi_tempat_kerjas', 'Inspeksi Tempat Kerja', 'k3.pengusahaan.inspeksi-tempat-kerja.index', [
                    ['derived' => 'k3_inspection', 'form_code' => 'tempat-kerja'],
                ]],
                ['k3_pengusahaan_patrol_securities', 'Patrol Security', 'k3.pengusahaan.patrol-security.index', [
                    ['table' => 'security_patrols', 'kind' => 'date', 'date' => 'patrol_date'],
                ]],
                ['k3_pengusahaan_apel_keamanans', 'Apel Keamanan', 'k3.pengusahaan.apel-keamanan.index'],
                ['k3_pengusahaan_laporan_cctvs', 'Laporan CCTV', 'k3.pengusahaan.laporan-cctv.index', [
                    ['table' => 'k3_cctv_lists', 'kind' => 'month'],
                ]],
                ['k3_pengusahaan_buku_tamus', 'Buku Tamu', 'k3.pengusahaan.buku-tamu.index'],
                ['k3_pengusahaan_metode_pengujians', 'Metode Pengujian', 'k3.pengusahaan.metode-pengujian.index', [
                    ['table' => 'k3_metode_pengujian_peralatans', 'kind' => 'month'],
                ]],
            ]),
            ...$this->yearly('k3_pengusahaan', [['k3_pengusahaan_evaluasi_pengujians', 'Evaluasi Pengujian', 'k3.pengusahaan.evaluasi-pengujian.index']]),

            // Logistik & Gudang: grid sheets, forms and rekomendasi.
            ...array_map(fn (string $sheet): array => $this->entry(
                'logistik', 'logistik_jadwal_rows', LogistikJadwal::SHEETS[$sheet]['title'],
                LogistikJadwal::SHEETS[$sheet]['menu'] === 'jadwal' ? 'logistik.jadwal.sheet.index' : 'logistik.input.sheet.index',
                LogistikJadwal::SHEETS[$sheet]['layout'] === 'ik' ? 'year' : 'month',
                [
                    'where' => ['jadwal' => $sheet],
                    'params' => ['jadwal' => $sheet],
                    ...($sheet === 'shift' ? ['sources' => [['derived' => 'logistik_shift_attendance']]] : []),
                ],
            ), array_keys(LogistikJadwal::SHEETS)),
            ...array_map(fn ($form): array => $this->entry('logistik', 'logistik_form_rows', $form->title(), 'logistik.input.form.index', 'month', ['where' => ['form' => $form->key()], 'params' => ['form' => $form->key()], ...($form->fromOperasi() ? ['sources' => self::PTW_OPERASI] : [])]), LogistikForms::all()),
            $this->entry('logistik', 'logistik_rekomendasis', 'Rekomendasi', 'logistik.input.rekomendasi.index', 'month'),

            // PdM & Maturity Level.
            ...$this->monthly('pdm', [
                ['pdm_jadwal_harians', 'Jadwal Kegiatan PdM', 'pdm.jadwal.harian.index'],
                ['pdm_jadwal_patrol_checks', 'Jadwal Patrol Check PdM', 'pdm.jadwal.patrol-check.index'],
                ['pdm_jadwal_5s5rs', 'Jadwal Program 5S 5R', 'pdm.jadwal.program-5s-5r.index'],
                ['pdm_jadwal_meetings', 'Jadwal Meeting PdM', 'pdm.jadwal.meeting.index'],
                ['pdm_jadwal_piket_on_calls', 'Jadwal Piket On Call PdM', 'pdm.jadwal.piket-on-call.index'],
                ['pdm_kesiapan_apds', 'Kesiapan APD', 'pdm.input.kesiapan-apd.index'],
                ['pdm_sample_monitorings', 'Monitoring Sample', 'pdm.input.sample-monitoring.index'],
                ['pdm_permit_to_works', 'Permit to Work', 'pdm.input.permit-to-work.index', self::PTW_OPERASI],
                ['pdm_realisasi_prediktifs', 'Realisasi Prediktif', 'pdm.input.realisasi-prediktif.index'],
                ['pdm_laporan_kegiatans', 'Laporan Kegiatan PdM', 'pdm.input.laporan-kegiatan.index'],
            ]),
            $this->entry('pdm', 'input_aplikasis', 'Input Data Aplikasi PdM Pembangkit', 'pdm.input.input-aplikasi.index', 'month', ['where' => ['module' => 'pdm']]),
            ...$this->yearly('pdm', [['pdm_jadwal_pembuatan_iks', 'Jadwal Pembuatan IK PdM', 'pdm.jadwal.pembuatan-ik.index']]),
            ...array_map(fn ($form): array => $this->entry('pdm', 'pdm_form_documents', $form->title(), 'pdm.input.forms.index', 'month', ['where' => ['form' => $form->key()], 'params' => ['form' => $form->key()]]), array_values(array_filter(PdmForms::all(), fn ($form): bool => $form->recapOf() === null))),
            // Formulir PdM (pindahan dari Pemeliharaan, 2026-12-03): pengukuran per mesin & tanggal uji.
            ...array_map(fn (array $m): array => $this->entry('pdm', $m[0], $m[1], FormulirHubController::routePrefix($m[2]).".{$m[2]}.index", 'date', ['date' => 'test_date']), [
                ['har_prelube_tests', 'Checklist Prelube Test', 'prelube-test'],
                ['har_hydrotests', 'Checklist Hydrotest', 'hydrotest'],
                ['har_timing_injection_pumps', 'Timing Injection Pump', 'timing-injection-pump'],
                ['har_crankshaft_deflections', 'Defleksi Crankshaft', 'crankshaft-deflection'],
                ['har_counter_weights', 'Baut Counter Weight', 'counter-weight'],
                ['har_axial_conrods', 'Axial Conrod & Baut Conrod', 'axial-conrod'],
                ['har_clearance_valves', 'Clearance Valve', 'clearance-valve'],
                ['har_combustion_pressures', 'Tekanan Pembakaran', 'combustion-pressure'],
                ['har_injector_pressures', 'Tekanan Pengabutan Injektor', 'injector-pressure'],
                ['har_motor_currents', 'Arus Kerja Elektro Motor', 'motor-current'],
                ['har_vibrations', 'Vibrasi', 'vibration'],
                ['har_lube_qualities', 'Kualitas Pelumas', 'lube-quality'],
                ['har_battery_voltages', 'Tegangan Baterai', 'battery-voltage'],
            ]),
        ];

        return array_values($entries);
    }

    /**
     * A saved Berita Acara of one jenis, as a source.
     *
     * @return array<string, mixed>
     */
    private function beritaAcara(string $type): array
    {
        return ['table' => 'document_records', 'kind' => 'month', 'where' => ['type' => $type]];
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3?: list<array<string, mixed>>}>  $items  table, label, route, sources
     * @return list<array<string, mixed>>
     */
    private function monthly(string $group, array $items): array
    {
        return array_map(
            fn (array $i): array => $this->entry($group, $i[0], $i[1], $i[2], 'month', isset($i[3]) ? ['sources' => $i[3]] : []),
            $items,
        );
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $items  table, label, route
     * @return list<array<string, mixed>>
     */
    private function yearly(string $group, array $items): array
    {
        return array_map(fn (array $i): array => $this->entry($group, $i[0], $i[1], $i[2], 'year'), $items);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function entry(string $group, string $table, string $label, string $route, string $kind, array $options = []): array
    {
        $where = $options['where'] ?? [];

        return [
            'key' => $group.':'.$table.($where === [] ? '' : ':'.implode(',', $where)),
            'group' => $group,
            'label' => $label,
            'table' => $table,
            'kind' => $kind,
            'route' => $route,
            'period' => match ($kind) {
                'daily', 'daily_day', 'daily_engine' => 'harian',
                'year' => 'tahunan',
                default => 'bulanan',
            },
            ...$options,
        ];
    }
}
