<?php

namespace Tests\Feature\Operasi;

use App\Enums\JamMesinJenis;
use App\Enums\RoleName;
use App\Enums\TankFuelType;
use App\Models\BbmType;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\FuelTank;
use App\Models\KondisiAbnormal;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\OperasiJamMesin;
use App\Models\OperasiPemakaianBbm;
use App\Models\OperasiPemakaianPelumas;
use App\Models\OperasiRekap;
use App\Models\OperatorStartStop;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Operasi\LaporanPembangkitPages;
use App\Services\Operasi\OperasiPengusahaanBook;
use App\Services\Operasi\RekapPenerimaanBbmSheet;
use App\Services\Reports\UlReportScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The data pages of the Laporan Operasi (user, 2026-12-22) are filled from
 * the Akses Pengusahaan inputs and the master mesin.
 */
class LaporanPembangkitPagesTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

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

        // The pages print in the report.
        $chapters = UlReportScope::run($this->unit, fn (): array => app(OperasiPengusahaanBook::class)->chapters($this->unit, 8, 2026, $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit)));
        $byKey = collect($chapters)->keyBy('key');
        $this->assertStringContainsString('MEDITRAN SX (LITER)', $byKey['pemakaian-pelumas']['parts'][0]['body']);
        $this->assertStringContainsString('1.000,00', $byKey['pemakaian-bbm']['parts'][0]['body']);
        $this->assertStringContainsString('MIRRLEES #4', $byKey['nerc-gads']['parts'][0]['body']);
        $this->assertStringContainsString('Ns. 83912', $byKey['data-pembangkit']['parts'][0]['body']);
    }
}
