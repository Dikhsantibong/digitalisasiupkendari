<?php

namespace Tests\Feature\Operasi;

use App\Enums\JamMesinJenis;
use App\Enums\OpnameJenis;
use App\Enums\TankFuelType;
use App\Models\BbmType;
use App\Models\Feeder;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\FuelTank;
use App\Models\KondisiAbnormal;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\OperasiJamMesin;
use App\Models\OperasiPemakaianBbm;
use App\Models\OperasiPemakaianPelumas;
use App\Models\OperasiRekap;
use App\Models\OperatorMutasi;
use App\Models\OperatorOpname;
use App\Models\OperatorStartStop;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Operasi\LaporanPembangkitPages;
use App\Services\Operasi\RekapPenerimaanBbmSheet;
use App\Services\Reports\UlReportScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\Concerns\RecordsLogsheetLoad;
use Tests\TestCase;

/**
 * The data pages of the Laporan Operasi (user, 2026-12-22) are filled from
 * the Akses Pengusahaan inputs and the master mesin.
 */
class LaporanPembangkitPagesTest extends TestCase
{
    use InteractsWithAccessControl, RecordsLogsheetLoad, RefreshDatabase;

    private Unit $unit;

    private Machine $mesin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $this->unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $this->mesin = Machine::factory()->forUnit($this->unit)->create([
            'name' => 'MIRRLEES #4', 'merk' => 'MIRRLEES', 'type' => 'KV 16 MAJOR', 'serial_number' => '83912', 'is_active' => true,
            'capacity_kw' => 2000, 'daya_mampu_gross_kw' => 1300, 'daya_mampu_netto_kw' => 1250, 'tahun_operasi' => 1984,
            'trafo_merk' => 'UNINDO', 'trafo_tegangan' => '20/6,3', 'trafo_kapasitas_kva' => 2500, 'sistem' => 'SUB SISTEM KENDARI',
            'tegangan_jaringan' => 'TM', 'slo_expired_at' => '2027-03-31',
        ]);
        $hsd = BbmType::factory()->forUnit($this->unit)->create(['code' => 'HSD', 'name' => 'Bio Solar', 'sort_order' => 0]);
        FuelTank::factory()->create(['unit_id' => $this->unit->id, 'bbm_type_id' => $hsd->id, 'fuel_type' => TankFuelType::Hsd, 'is_active' => true, 'name' => 'TANKI 1']);
    }

    /**
     * @param  array<int, float>  $byDay
     */
    private function jam(JamMesinJenis $jenis, array $byDay): void
    {
        OperasiJamMesin::query()->create([
            'unit_id' => $this->unit->id, 'jenis' => $jenis, 'month' => 8, 'year' => 2026,
            'readings' => [$this->mesin->id => $byDay], 'totals_by_machine' => [$this->mesin->id => array_sum($byDay)], 'grand_total' => array_sum($byDay),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function build(string $method): array
    {
        return UlReportScope::run($this->unit, fn (): array => app(LaporanPembangkitPages::class)->{$method}($this->unit, 8, 2026));
    }

    public function test_data_pembangkit_comes_from_the_master_mesin(): void
    {
        $this->jam(JamMesinJenis::MaintenanceOutage, [3 => 24]);

        $page = $this->build('dataPembangkit');
        $row = $page['rows'][0];

        $this->assertSame(['MIRRLEES #4', '83912', 'MIRRLEES', 'KV 16 MAJOR', 1984], [$row['name'], $row['serial_number'], $row['merk'], $row['type'], $row['tahun_operasi']]);
        $this->assertSame(['UNINDO', '20/6,3', 2500.0, 'SUB SISTEM KENDARI', 'TM'], [$row['trafo_merk'], $row['trafo_tegangan'], $row['trafo_kapasitas_kva'], $row['sistem'], $row['tegangan_jaringan']]);
        $this->assertSame([2000.0, 1300.0, 1250.0], [$row['terpasang'], $row['gross'], $row['netto']]);
        // No status in the master: the month's MO hours make it MOH.
        $this->assertSame('MOH', $row['status']);
        $this->assertSame('31-03-2027', $row['slo_expired_at']);
        $this->assertSame(['jumlah' => 1.0, 'trafo_kapasitas_kva' => 2500.0, 'terpasang' => 2000.0, 'gross' => 1300.0, 'netto' => 1250.0], $page['totals']);

        $this->mesin->update(['status_pembangkit' => 'mb']);
        $this->assertSame('MB', $this->build('dataPembangkit')['rows'][0]['status']);
    }

    public function test_nerc_gads_takes_the_hours_starts_and_gangguan_of_the_inputs(): void
    {
        $this->jam(JamMesinJenis::Operasi, [1 => 20, 2 => 10]);
        $this->jam(JamMesinJenis::Pemeliharaan, [5 => 8]);
        $this->jam(JamMesinJenis::MaintenanceOutage, [6 => 24]);
        $this->jam(JamMesinJenis::Gangguan, [2 => 4]);
        OperatorStartStop::factory()->create(['engine_id' => $this->mesin->id, 'tanggal' => '2026-08-01']);
        OperatorStartStop::factory()->gangguan()->create(['engine_id' => $this->mesin->id, 'tanggal' => '2026-08-02']);

        $row = $this->build('nercGads')['rows'][0];

        $this->assertSame([744.0, 30.0, 8.0, 24.0, 4.0], [$row['ph'], $row['sh'], $row['poh'], $row['moh'], $row['foh']]);
        // Standby not recorded: the rest of the period.
        $this->assertSame(678.0, $row['rsh']);
        $this->assertSame(708.0, $row['ah']);
        $this->assertSame(2.0, $row['start_total']);
        $this->assertSame([2000.0, 1300.0, 1250.0], [$row['terpasang'], $row['gross_kw'], $row['netto_kw']]);
        $this->assertSame('PLTD', $row['jenis']);
    }

    public function test_heat_rate_uses_the_liters_and_the_kalor_of_rekap_penerimaan(): void
    {
        OperasiPemakaianBbm::query()->create(['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026, 'raw_readings' => ['HSD_'.$this->mesin->id => [1 => 600, 2 => 400]]]);
        $receipt = FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->create(['tanggal' => '2026-08-12', 'volume_angkut' => '10.000', 'tanki_storage' => 'Tanki 1']);
        OperasiRekap::query()->create(['unit_id' => $this->unit->id, 'jenis' => RekapPenerimaanBbmSheet::JENIS, 'month' => 8, 'year' => 2026,
            'overrides' => ['ff-'.$receipt->id => ['nilai_kalor' => '9.100', 'harga_per_liter' => '17.782']]]);

        $page = $this->build('heatRate');

        $this->assertSame('HSD', $page['fuels'][0]['code']);
        $this->assertSame(9100.0, $page['fuels'][0]['kalor']);
        $this->assertTrue($page['fuels'][0]['kalor_from_receipts']);
        $this->assertSame(1000.0, $page['rows'][0]['liters']['HSD']);
        $this->assertSame(9100000.0, $page['rows'][0]['kalori']);
        $this->assertSame(1000.0, $page['totals']['total_liter']);
        // No kWh: no rate is divided by zero.
        $this->assertSame([0.0, 0.0, 0.0], [$page['rows'][0]['gphr'], $page['rows'][0]['efisiensi'], $page['rows'][0]['sfc']]);

        // The Rekap Penerimaan Bahan Bakar Minyak: every day, the receipt on the 12th with its price.
        $penerimaan = $this->build('penerimaanBbm');
        $this->assertCount(31, $penerimaan['days']);
        $day = $penerimaan['days'][11];
        $this->assertSame(['HSD' => 10000.0], $day['volumes']);
        $this->assertSame(9100.0, $day['nilai_kalor']);
        $this->assertSame('Truck Tangki', $day['dikirim']);
        $this->assertSame('PT. PERTAMINA', $day['pemasok']);
        $this->assertSame(177820000.0, $day['total_harga']);
        $this->assertSame(177820000.0, $penerimaan['totals']['total_harga']);
    }

    public function test_pemeliharaan_groups_the_outage_days(): void
    {
        $this->jam(JamMesinJenis::Pemeliharaan, [5 => 6, 6 => 24, 7 => 3, 20 => 2]);

        $page = $this->build('pemeliharaan');
        $events = $page['groups'][0]['events'];

        $this->assertCount(2, $events);
        // 5th 18:00 → 7th 03:00, 33 hours.
        $this->assertSame(['PO', '05-08-2026', '18:00', '07-08-2026', '03:00', 33.0], [$events[0]['status'], $events[0]['lepas']->format('d-m-Y'), $events[0]['lepas_jam'], $events[0]['masuk']->format('d-m-Y'), $events[0]['masuk_jam'], $events[0]['po']]);
        $this->assertSame(1.3, $events[0]['mw']);
        $this->assertSame(42.9, $events[0]['produksi_hilang']);
        // A single day shows the hours only.
        $this->assertNull($events[1]['lepas_jam']);
        $this->assertSame(35.0, $page['totals']['po']);
    }

    public function test_gangguan_comes_from_kondisi_abnormal(): void
    {
        KondisiAbnormal::query()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 1, 'tanggal' => '2026-08-25', 'is_gangguan' => 1,
            'durasi_gangguan' => 0, 'jam_mulai' => '20:01', 'jam_selesai' => '23:20', 'machine_id' => $this->mesin->id, 'peralatan' => 'AKTUATOR',
            'uraian_kondisi' => '24 VDC TRIP', 'tl_pendek_keterangan' => 'Penggantian aktuator']);
        KondisiAbnormal::query()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 2, 'tanggal' => '2026-08-29', 'is_gangguan' => 1,
            'durasi_gangguan' => 0, 'jam_mulai' => '15:09', 'machine_id' => $this->mesin->id, 'peralatan' => 'ENGINE BLOCK', 'uraian_kondisi' => 'BLOK LINER RETAK']);
        // An abnormal that is not a gangguan stays out.
        KondisiAbnormal::query()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 3, 'tanggal' => '2026-08-10', 'is_abnormal' => 1, 'is_gangguan' => 0]);

        $page = $this->build('gangguan');
        $events = $page['groups'][0]['events'];

        $this->assertSame('MIRRLEES #4', $page['groups'][0]['name']);
        $this->assertCount(2, $events);
        $this->assertSame(['20:01', '25-08-2026 23:20', 3.32, 'ELEKTRIK', 'Penggantian aktuator', 'CLOSE'], [$events[0]['start_time'], $events[0]['finish']->format('d-m-Y H:i'), $events[0]['fo'], $events[0]['kategori'], $events[0]['penanggulangan'], $events[0]['target']]);
        $this->assertSame(4.316, $events[0]['produksi_hilang']);
        $this->assertSame(['MEKANIK', 'OPEN', null], [$events[1]['kategori'], $events[1]['target'], $events[1]['finish']]);
        $this->assertSame(2.0, $page['totals']['kali']);
    }

    public function test_the_daily_rekap_of_bbm_and_pelumas(): void
    {
        OperasiPemakaianBbm::query()->create(['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026, 'raw_readings' => ['HSD_'.$this->mesin->id => [1 => 600, 31 => 400]]]);
        $oli = LubricantType::factory()->forUnit($this->unit)->create(['name' => 'Meditran SX', 'unit_of_measure' => 'liter']);
        OperasiPemakaianPelumas::query()->create(['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026, 'raw_readings' => [$oli->id.'_'.$this->mesin->id => [12 => 45]], 'readings_ganti' => []]);

        $bbm = $this->build('pemakaianBbm');
        $this->assertCount(31, $bbm['days']);
        $this->assertSame(600.0, $bbm['days'][0]['total']);
        $this->assertSame(['HSD' => 1000.0], $bbm['totals']['by_block']);
        $this->assertSame(1000.0, $bbm['totals']['total']);

        $pelumas = $this->build('pemakaianPelumas');
        $this->assertSame(45.0, $pelumas['days'][11]['total']);
        $this->assertSame(45.0, $pelumas['totals']['total']);

        // The pages still print, also those the report does not hold now.
        $params = ['unit' => $this->unit, 'period_label' => 'AGUSTUS 2026'];
        $harian = 'operasi.laporan.pembangkit.pemakaian-harian';
        $this->assertStringContainsString('MEDITRAN SX (LITER)', view($harian, [...$pelumas, ...$params, 'title' => 'REKAP PEMAKAIAN PELUMAS', 'source' => ''])->render());
        $this->assertStringContainsString('1.000,00', view($harian, [...$bbm, ...$params, 'title' => 'REKAP PEMAKAIAN BAHAN BAKAR MINYAK', 'source' => ''])->render());
        $this->assertStringContainsString('MIRRLEES #4', view('operasi.laporan.pembangkit.nerc-gads', [...$this->build('nercGads'), ...$params])->render());
        $this->assertStringContainsString('Ns. 83912', view('operasi.laporan.pembangkit.data-pembangkit', [...$this->build('dataPembangkit'), ...$params])->render());
    }

    public function test_neraca_daya_sets_the_dmp_of_the_master_against_the_highest_load(): void
    {
        $this->mesin->update(['daya_mampu_slo_kw' => 1260, 'daya_mampu_pasok_kw' => 1200]);
        $kedua = Machine::factory()->forUnit($this->unit)->create(['name' => 'MIRRLEES #5', 'is_active' => true, 'capacity_kw' => 2000, 'daya_mampu_netto_kw' => 1100, 'daya_mampu_slo_kw' => null, 'daya_mampu_pasok_kw' => null]);
        $this->logsheetLoad($this->mesin, '2026-08-03', [700, 900]);
        $this->logsheetLoad($kedua, '2026-08-03', [800, 500]);

        $page = $this->build('neracaDaya');

        $this->assertSame([
            ['name' => 'MIRRLEES #4', 'terpasang' => 2000.0, 'dmn' => 1250.0, 'dmn_slo' => 1260.0, 'dmp' => 1200.0, 'beban' => 900.0],
            // No DMP in the master: the same as the DMN.
            ['name' => 'MIRRLEES #5', 'terpasang' => 2000.0, 'dmn' => 1100.0, 'dmn_slo' => null, 'dmp' => 1100.0, 'beban' => 800.0],
        ], $page['groups'][0]['rows']);
        $this->assertSame(['terpasang' => 4000.0, 'dmn' => 2350.0, 'dmn_slo' => 1260.0, 'dmp' => 2300.0], $page['totals']);
        $this->assertSame(['DMN/SLO' => ['MIRRLEES #5']], $page['missing']);
        // Both mesin in the same hour: 700 + 800, not 900 + 800.
        $this->assertSame(['day' => 3, 'kw' => 1500.0, 'jam' => '01:00'], $page['peak']);
        $this->assertSame(800.0, $page['reserve']);

        // One DMP unknown: the others are still added up, but there is no cadangan daya.
        $kedua->update(['daya_mampu_netto_kw' => null]);
        $page = $this->build('neracaDaya');
        $this->assertSame([1200.0, null], [$page['totals']['dmp'], $page['reserve']]);
        $body = view('operasi.laporan.pembangkit.neraca-daya', [...$page, 'unit' => $this->unit, 'period_label' => 'AGUSTUS 2026'])->render();
        $this->assertStringContainsString('DMP belum diisi di Master Mesin, tidak masuk jumlah: MIRRLEES #5.', $body);
    }

    public function test_beban_harian_is_the_load_of_all_mesin_in_the_same_hour(): void
    {
        $kedua = Machine::factory()->forUnit($this->unit)->create(['name' => 'MIRRLEES #5', 'is_active' => true]);
        $this->logsheetLoad($this->mesin, '2026-08-01', array_fill(0, 24, 100));
        $this->logsheetLoad($kedua, '2026-08-01', [...array_fill(0, 18, 50), 300]);
        $this->logsheetLoad($this->mesin, '2026-08-02', [250]);

        $page = $this->build('bebanHarian');

        $this->assertSame(['day' => 1, 'kw' => 400.0, 'jam' => '19:00'], $page['peak']);
        // (400 + 250) / 2 days with a logsheet.
        $this->assertSame(325.0, $page['average']);
        $body = view('operasi.laporan.pembangkit.beban-harian', [...$page, 'unit' => $this->unit, 'period_label' => 'AGUSTUS 2026'])->render();
        $this->assertStringContainsString('BEBAN HARIAN TERTINGGI', $body);
    }

    public function test_gangguan_feeder_takes_the_kejadian_of_the_lembar_mutasi_about_a_feeder(): void
    {
        Feeder::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Teluk']);
        OperatorMutasi::factory()->create(['unit_id' => $this->unit->id, 'tanggal' => '2026-08-07', 'shift' => 'malam', 'kejadian' => [
            ['jam' => '23:10', 'uraian' => 'Teluk trip OCR'],
            ['jam' => '22:00', 'uraian' => 'Pindah kapal ke teluk'],
            ['jam' => '21:30', 'uraian' => 'Penyulang Lepo-Lepo lepas'],
        ]]);
        OperatorMutasi::factory()->create(['unit_id' => $this->unit->id, 'tanggal' => '2026-07-31', 'shift' => 'pagi', 'kejadian' => [['jam' => '08:00', 'uraian' => 'Feeder Teluk trip']]]);

        $rows = $this->build('gangguanFeeder')['rows'];

        $this->assertSame([['21:30', null, 'Penyulang Lepo-Lepo lepas'], ['23:10', 'Teluk', 'Teluk trip OCR']], array_map(fn (array $row): array => [$row['jam'], $row['feeder'], $row['uraian']], $rows));
        $body = fn (array $rows): string => view('operasi.laporan.pembangkit.gangguan-feeder', ['rows' => $rows, 'unit' => $this->unit, 'period_label' => 'AGUSTUS 2026'])->render();
        $this->assertStringContainsString('Teluk trip OCR', $body($rows));
        $this->assertStringContainsString('Tidak ada gangguan feeder', $body([]));
    }

    /**
     * @param  array<int, array{0: float|null, 1: float|null}>  $stands  lubricant id → stand awal, stand akhir
     */
    private function opnamePelumas(Unit $unit, string $tanggal, array $stands): void
    {
        OperatorOpname::query()->create([
            'unit_id' => $unit->id, 'jenis' => OpnameJenis::Pelumas, 'tanggal' => $tanggal,
            'data' => ['pelumas' => collect($stands)->mapWithKeys(fn (array $stand, int $id): array => ["l{$id}" => array_filter(['awal' => $stand[0], 'akhir' => $stand[1]], fn (?float $value): bool => $value !== null)])->all()],
        ]);
    }

    public function test_the_rekap_pelumas_takes_the_operators_opname(): void
    {
        $kedua = Machine::factory()->forUnit($this->unit)->create(['name' => 'MIRRLEES #5', 'is_active' => true]);
        $aurelia = LubricantType::factory()->forUnit($this->unit)->create(['name' => 'Total Aurelia', 'unit_of_measure' => 'drum']);
        $trafo = LubricantType::factory()->forUnit($this->unit)->create(['name' => 'Trafolube A', 'unit_of_measure' => 'liter']);
        $trafo->machines()->attach($this->mesin->id);

        // Stock: 40 → 38 → 37; the empty stand awal of the 2nd is the stand akhir of the 1st; a delivery on the 3rd is no pemakaian.
        $this->opnamePelumas($this->unit, '2026-08-01', [$aurelia->id => [40.0, 38.0], $trafo->id => [100.0, 105.5]]);
        $this->opnamePelumas($this->unit, '2026-08-02', [$aurelia->id => [null, 37.0], $trafo->id => [105.5, 105.5]]);
        $this->opnamePelumas($this->unit, '2026-08-03', [$aurelia->id => [37.0, 60.0]]);
        // The months around it stay out.
        $this->opnamePelumas($this->unit, '2026-07-31', [$aurelia->id => [45.0, 40.0]]);
        $this->opnamePelumas($this->unit, '2026-09-01', [$aurelia->id => [60.0, 50.0]]);

        $page = $this->build('pemakaianPelumas');
        $id = (string) $aurelia->id;

        $this->assertTrue($page['from_opname']);
        $this->assertSame([2.0, 1.0, 0.0], array_map(fn (int $day): float => $page['days'][$day]['by_block'][$id], [0, 1, 2]));
        $this->assertSame(3.0, $page['totals']['by_block'][$id]);
        // Two mesin use it: the opname cannot say which, so no mesin gets the amount.
        $this->assertSame([0.0, 0.0], [$page['totals']['values']["{$id}_{$this->mesin->id}"], $page['totals']['values']["{$id}_{$kedua->id}"]]);
        // A stand that only rises is a counter; the jenis has one mesin, which gets the amount.
        $this->assertSame(5.5, $page['totals']['values']["{$trafo->id}_{$this->mesin->id}"]);
        $this->assertSame(5.5, $page['totals']['by_block'][(string) $trafo->id]);

        $body = view('operasi.laporan.pembangkit.pemakaian-harian', [...$page, 'unit' => $this->unit, 'period_label' => 'AGUSTUS 2026', 'title' => 'REKAP PEMAKAIAN PELUMAS', 'source' => 'Pemakaian Pelumas (tambah + ganti)'])->render();
        $this->assertStringContainsString('Sumber: Opname Pelumas (Input Operator)', $body);

        // A delivery alone, in a month without any fall, is still seen as one: the stand fell the month before.
        $september = UlReportScope::run($this->unit, fn (): array => app(LaporanPembangkitPages::class)->pemakaianPelumas($this->unit, 9, 2026));
        $this->assertSame(10.0, $september['totals']['by_block'][$id]);
        $this->opnamePelumas($this->unit, '2026-10-01', [$aurelia->id => [50.0, 80.0]]);
        $oktober = UlReportScope::run($this->unit, fn (): array => app(LaporanPembangkitPages::class)->pemakaianPelumas($this->unit, 10, 2026));
        $this->assertSame(0.0, $oktober['totals']['by_block'][$id]);
        $this->assertFalse($oktober['from_opname']);
    }

    public function test_pemakaian_pelumas_of_operasi_goes_before_the_opname_of_that_day(): void
    {
        Machine::factory()->forUnit($this->unit)->create(['name' => 'MIRRLEES #5', 'is_active' => true]);
        $oli = LubricantType::factory()->forUnit($this->unit)->create(['name' => 'Meditran SX', 'unit_of_measure' => 'liter']);
        OperasiPemakaianPelumas::query()->create(['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026, 'raw_readings' => [$oli->id.'_'.$this->mesin->id => [1 => 45]], 'readings_ganti' => []]);
        $this->opnamePelumas($this->unit, '2026-08-01', [$oli->id => [200.0, 150.0]]);
        $this->opnamePelumas($this->unit, '2026-08-02', [$oli->id => [150.0, 130.0]]);

        $page = $this->build('pemakaianPelumas');

        $this->assertSame([45.0, 20.0], [$page['days'][0]['total'], $page['days'][1]['total']]);
        $this->assertSame(65.0, $page['totals']['total']);
        // Nothing is written back.
        $this->assertSame([$oli->id.'_'.$this->mesin->id => [1 => 45]], OperasiPemakaianPelumas::query()->sole()->raw_readings);
    }

    public function test_the_opname_of_every_unit_of_the_ul_is_read(): void
    {
        $lain = Unit::factory()->forServiceUnit($this->unit->serviceUnit)->create(['name' => 'PLTD Poasia Containerized', 'is_active' => true]);
        Machine::factory()->count(2)->forUnit($lain)->create(['is_active' => true]);
        Machine::factory()->forUnit($this->unit)->create(['name' => 'MIRRLEES #5', 'is_active' => true]);
        $aurelia = LubricantType::factory()->forUnit($this->unit)->create(['name' => 'Total Aurelia', 'unit_of_measure' => 'drum']);
        $meditran = LubricantType::factory()->forUnit($lain)->create(['name' => 'Meditran SX Plus', 'unit_of_measure' => 'drum']);
        $this->opnamePelumas($this->unit, '2026-08-01', [$aurelia->id => [10.0, 9.0]]);
        $this->opnamePelumas($lain, '2026-08-01', [$meditran->id => [20.0, 18.0]]);
        $this->opnamePelumas($this->unit, '2026-08-02', [$aurelia->id => [null, 7.0]]);
        $this->opnamePelumas($lain, '2026-08-02', [$meditran->id => [null, 15.0]]);

        $page = $this->build('pemakaianPelumas');

        $this->assertEquals([(string) $aurelia->id => 3.0, (string) $meditran->id => 5.0], $page['totals']['by_block']);
        $this->assertSame([3.0, 5.0], [$page['days'][0]['total'], $page['days'][1]['total']]);
    }
}
