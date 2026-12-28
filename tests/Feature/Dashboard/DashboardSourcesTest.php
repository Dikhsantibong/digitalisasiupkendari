<?php

namespace Tests\Feature\Dashboard;

use App\Enums\OpnameJenis;
use App\Enums\PersediaanJenis;
use App\Enums\RoleName;
use App\Enums\TankFuelType;
use App\Enums\UnitTlStructure;
use App\Enums\UnitType;
use App\Models\EquipmentCertificate;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\FuelTank;
use App\Models\K3ActivityPlan;
use App\Models\K3ActivityType;
use App\Models\K3PengusahaanCertificate;
use App\Models\K3PengusahaanTimeFrame;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\OperasiJamMesin;
use App\Models\OperasiPemakaianBbm;
use App\Models\OperasiPersediaan;
use App\Models\OperatorOpname;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Dashboard\K3Dashboard;
use App\Services\Monitoring\InputCompleteness;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The dashboard reads the data the reports read (user, 2026-12-29): what nobody
 * typed in comes from the operators' Opname and Fuel Facility, a sheet filed
 * once for several units counts for each, and a wrong stand is left out.
 */
class DashboardSourcesTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $induk;

    private Unit $lain;

    private Unit $kantor;

    private Machine $mirrlees;

    private Machine $cummins;

    private FuelTank $tangki;

    private User $admin;

    /** @var array<string, mixed> the module last loaded by {@see self::module()} */
    private array $props = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        Carbon::setTestNow('2026-09-10 08:00:00');

        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Uji']);
        $this->induk = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Uji', 'is_active' => true, 'tl_structure' => UnitTlStructure::Terpisah]);
        $this->lain = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Uji Containerized', 'is_active' => true, 'tl_structure' => UnitTlStructure::Terpisah]);
        $this->kantor = Unit::factory()->create(['name' => 'UP Uji', 'type' => UnitType::Up, 'is_active' => true]);
        $this->tangki = FuelTank::factory()->forUnit($this->induk)->create(['name' => 'Tangki 1', 'fuel_type' => TankFuelType::Hsd, 'capacity_liter' => 20000, 'is_active' => true]);
        FuelTank::factory()->forUnit($this->lain)->create(['name' => 'Tangki 2', 'fuel_type' => TankFuelType::Hsd, 'capacity_liter' => 10000, 'is_active' => true]);
        // Data Master holds the kapasitas in MW.
        $this->mirrlees = $this->mesin($this->induk, 'MIRRLEES #1');
        $this->cummins = $this->mesin($this->lain, 'CUMMINS #1');
        $pelumas = LubricantType::factory()->forUnit($this->induk)->create(['name' => 'Total Aurelia', 'unit_of_measure' => 'liter']);

        // 1 – 2 September: 1.000 + 1.000 kWh and 300 + 200 liter BBM at each mesin, 60 + 60 liter pelumas at the induk.
        foreach ([[$this->induk, $this->mirrlees], [$this->lain, $this->cummins]] as [$unit, $machine]) {
            foreach ([['2026-09-01', 0, 10000, 300], ['2026-09-02', 1000, 10300, 200]] as [$tanggal, $kwh, $stand, $liter]) {
                $this->opname($unit, OpnameJenis::Kwh, $tanggal, ['produksi' => ["m{$machine->id}" => ['awal' => 5000 + $kwh, 'akhir' => 6000 + $kwh]]]);
                $this->opname($unit, OpnameJenis::Bbm, $tanggal, [
                    'fisik' => $unit->is($this->induk) ? ["t{$this->tangki->id}" => ['cm' => 100, 'liter' => 5000]] : [],
                    'administrasi' => ["m{$machine->id}" => ['awal' => $stand, 'akhir' => $stand + $liter]],
                ]);
            }
        }
        foreach ([['2026-09-01', 500], ['2026-09-02', 440]] as [$tanggal, $stand]) {
            $this->opname($this->induk, OpnameJenis::Pelumas, $tanggal, ['pelumas' => ["l{$pelumas->id}" => ['awal' => $stand, 'akhir' => $stand - 60]]]);
        }
        FuelFacilityBbmReceipt::factory()->forUnit($this->induk)->create(['tanggal' => '2026-09-03', 'volume_angkut' => '16.000', 'tanki_storage' => 'Tangki 1']);

        $this->admin = $this->userWithRole(RoleName::SuperAdmin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function mesin(Unit $unit, string $name): Machine
    {
        return Machine::factory()->forUnit($unit)->create(['name' => $name, 'is_active' => true, 'capacity_kw' => 2.5, 'kwh_faktor_kali_produksi' => 1, 'kwh_faktor_kali_ps' => 1]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function opname(Unit $unit, OpnameJenis $jenis, string $tanggal, array $data): void
    {
        OperatorOpname::query()->create(['unit_id' => $unit->id, 'jenis' => $jenis, 'tanggal' => $tanggal, 'data' => $data]);
    }

    /**
     * @return array<string, mixed>
     */
    private function module(string $module): array
    {
        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->loadDeferredProps($module, fn ($reload) => $reload->where($module, function ($props): bool {
                $this->props = $props->toArray();

                return true;
            })));

        return $this->props;
    }

    /**
     * @param  list<array<string, mixed>>  $kpis
     */
    private function kpi(array $kpis, string $key): float|int|null
    {
        return collect($kpis)->firstWhere('key', $key)['value'];
    }

    public function test_the_operasi_figures_come_from_the_opname_and_the_fuel_facility(): void
    {
        $operasi = $this->module('operasi');

        $this->assertEquals(0.25, $this->kpi($operasi['kpis'], 'sfc'));
        $this->assertGreaterThan(0, $this->kpi($operasi['kpis'], 'tara_kalor'));
        $hsd = collect($operasi['fuels'])->firstWhere('code', 'HSD');
        $this->assertEquals([0, 16000, 1000, 15000], [$hsd['awal'], $hsd['penerimaan'], $hsd['pemakaian'], $hsd['sisa']]);
        $this->assertEquals(1.0, last(collect($operasi['fuel_monthly']['series'])->firstWhere('name', 'HSD (kL)')['values']));
        $this->assertEquals(120.0, collect($operasi['pelumas'])->firstWhere('label', 'Total Aurelia')['tambah']);
        $this->assertSame([], $operasi['left_out']);

        // The UP office runs no mesin: no row of the plant figures.
        $this->assertSame(['PLTD Uji', 'PLTD Uji Containerized'], array_column($operasi['units'], 'unit'));

        // Read only.
        $this->assertSame(0, OperasiPemakaianBbm::query()->count() + OperasiPersediaan::query()->count());
    }

    public function test_a_daya_in_mw_does_not_multiply_the_cf_and_the_daya_mampu(): void
    {
        foreach ([[$this->induk, $this->mirrlees], [$this->lain, $this->cummins]] as [$unit, $machine]) {
            OperasiJamMesin::query()->create(['unit_id' => $unit->id, 'month' => 9, 'year' => 2026, 'jenis' => 'operasi', 'readings' => [$machine->id => [1 => 24, 2 => 24]]]);
        }

        $cf = collect($this->module('operasi')['gauges'])->firstWhere('label', 'CF')['value'];
        $this->assertGreaterThan(0, $cf);
        $this->assertLessThan(1, $cf);

        // The same mesin in kW gives the same figure.
        Machine::query()->update(['capacity_kw' => 2500]);
        $this->assertEquals($cf, collect($this->module('operasi')['gauges'])->firstWhere('label', 'CF')['value']);
    }

    public function test_a_stand_typed_wrong_is_named_and_left_out(): void
    {
        $this->opname($this->lain, OpnameJenis::Bbm, '2026-09-04', ['administrasi' => ["m{$this->cummins->id}" => ['awal' => 10500, 'akhir' => 225030500]]]);

        $operasi = $this->module('operasi');
        $hsd = collect($operasi['fuels'])->firstWhere('code', 'HSD');
        $this->assertEquals([1000, 15000], [$hsd['pemakaian'], $hsd['sisa']]);
        $this->assertEquals(0.25, $this->kpi($operasi['kpis'], 'sfc'));
        $this->assertCount(1, $operasi['left_out']);
        $this->assertSame(['PLTD Uji Containerized', 'CUMMINS #1', '2026-09-04'], [$operasi['left_out'][0]['unit'], $operasi['left_out'][0]['machine'], $operasi['left_out'][0]['date']]);
        $this->assertEquals(225020000, $operasi['left_out'][0]['liter']);

        $flow = collect($this->module('logistik')['fuel_flow']['series'])->firstWhere('name', 'Pemakaian (kL)')['values'];
        $this->assertEquals(1.0, last($flow));

        // The opname keeps what was typed.
        $this->assertSame(225030500, OperatorOpname::query()->whereDate('tanggal', '2026-09-04')->first()->data['administrasi']["m{$this->cummins->id}"]['akhir']);
    }

    public function test_the_wrong_stand_does_not_carry_on_into_the_next_month(): void
    {
        OperasiPersediaan::query()->create(['unit_id' => $this->induk->id, 'jenis' => PersediaanJenis::Bbm, 'month' => 9, 'year' => 2026, 'opening' => ['HSD' => 4000], 'entries' => []]);
        $this->opname($this->induk, OpnameJenis::Bbm, '2026-09-04', ['administrasi' => ["m{$this->mirrlees->id}" => ['awal' => 10500, 'akhir' => 225030500]]]);
        Carbon::setTestNow('2026-10-05 08:00:00');

        $hsd = collect($this->module('operasi')['fuels'])->firstWhere('code', 'HSD');
        $this->assertEquals(19000, $hsd['awal']);
    }

    public function test_logistik_reads_the_receipts_the_opname_and_the_measured_tanks(): void
    {
        $logistik = $this->module('logistik');

        $this->assertEquals(16.0, $this->kpi($logistik['kpis'], 'bbm'));
        $this->assertEquals(1.0, last(collect($logistik['fuel_flow']['series'])->firstWhere('name', 'Pemakaian (kL)')['values']));
        // 5.000 of 20.000 liter measured; the other unit measured no tank and has no Persediaan.
        $this->assertEquals([['label' => 'PLTD Uji', 'value' => 25, 'capacity' => 20], ['label' => 'PLTD Uji Containerized', 'value' => 0, 'capacity' => 10]], $logistik['tanks']);
    }

    public function test_the_cost_of_the_work_orders_is_no_data_while_none_was_entered(): void
    {
        $this->assertNull($this->kpi($this->module('har')['kpis'], 'cost'));
    }

    public function test_a_sheet_the_report_fills_itself_counts_as_filled(): void
    {
        // Typed once by the TL, on the first unit of the lingkup.
        OperasiJamMesin::query()->create(['unit_id' => $this->induk->id, 'month' => 9, 'year' => 2026, 'jenis' => 'pemeliharaan', 'readings' => [$this->cummins->id => [1 => 2]]]);

        $units = new Collection([$this->induk, $this->lain, $this->kantor]);
        $result = app(InputCompleteness::class)->build($units, 9, 2026);
        $percent = fn (Unit $unit, string $key): ?int => collect($result['units'])->firstWhere('id', $unit->id)['cells']["operasi_pengusahaan:{$key}"]['percent'];

        foreach (['operasi_stand_meters', 'operasi_pemakaian_bbm', 'operasi_persediaan:bbm', 'operasi_mesin_harian:tara-kalor', 'operasi_jam_mesin:pemeliharaan'] as $key) {
            $this->assertSame([100, 100, null], [$percent($this->induk, $key), $percent($this->lain, $key), $percent($this->kantor, $key)], $key);
        }
        foreach (['operasi_pemakaian_pelumas', 'operasi_persediaan:pelumas', 'operasi_rekaps:ba-fisik-pelumas'] as $key) {
            $this->assertSame([100, 0, null], [$percent($this->induk, $key), $percent($this->lain, $key), $percent($this->kantor, $key)], $key);
        }
        // BA BBM, Pelumas and Transaksi Energi have their data, BA Feeder has none.
        $this->assertSame([75, 50], [$percent($this->induk, 'document_records'), $percent($this->lain, 'document_records')]);
        // Nothing was entered for these.
        $this->assertSame(0, $percent($this->induk, 'operasi_mesin_harian:kali-gangguan'));
    }

    public function test_the_k3_curve_reads_the_time_frame_of_the_ul(): void
    {
        $units = new Collection([$this->induk, $this->lain, $this->kantor]);
        K3PengusahaanTimeFrame::factory()->create(['unit_id' => $this->induk->id, 'year' => 2026, 'month' => 9, 'rencana' => [1, 5, 9], 'realisasi' => [1, 5]]);
        // A listed activity without days, and the older plan of a page that is gone.
        K3PengusahaanTimeFrame::factory()->create(['unit_id' => $this->induk->id, 'year' => 2026, 'month' => 9, 'no_urut' => 2, 'rencana' => [], 'realisasi' => []]);
        K3ActivityPlan::query()->create(['unit_id' => $this->lain->id, 'k3_activity_type_id' => K3ActivityType::factory()->create()->id, 'year' => 2026, 'month' => 9, 'plan_days' => [2], 'real_days' => [2]]);
        K3PengusahaanCertificate::factory()->create(['unit_id' => $this->induk->id, 'uji_ulang_tanggal' => '2026-08-01']);

        $k3 = app(K3Dashboard::class)->build($units, Carbon::now());

        $points = collect($k3['s_curve']['points'])->keyBy('day');
        $this->assertSame([3, 2], [$points[9]['plan'], $points[9]['real']]);
        $this->assertSame([['label' => 'PLTD Uji', 'values' => [100, 0]]], array_map(fn (array $row): array => [...$row, 'values' => array_slice($row['values'], 0, 2)], $k3['compliance']['rows']));
        $this->assertSame(1, $this->kpi($k3['kpis'], 'cert'));

        // Once the UL keeps its certificates in Input K3, those count.
        EquipmentCertificate::factory()->create(['unit_id' => $this->lain->id, 'uji_ulang_tanggal' => '2028-01-01']);
        $this->assertSame(0, $this->kpi(app(K3Dashboard::class)->build($units, Carbon::now())['kpis'], 'cert'));
    }
}
