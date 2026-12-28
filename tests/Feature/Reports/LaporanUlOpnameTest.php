<?php

namespace Tests\Feature\Reports;

use App\Enums\OpnameJenis;
use App\Enums\PersediaanJenis;
use App\Enums\TankFuelType;
use App\Models\FuelTank;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\OperasiJamMesin;
use App\Models\OperasiPemakaianBbm;
use App\Models\OperasiPemakaianPelumas;
use App\Models\OperasiPersediaan;
use App\Models\OperatorOpname;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Dashboard\OperasiDashboard;
use App\Services\Reports\ModuleResume;
use App\Services\Reports\UlReportScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The Operasi figures of the Laporan UL (user, 2026-12-28): BBM, pelumas and
 * kWh nobody typed in come from the operators' Opname, and a sheet the TL
 * files once for the UL (on the induk unit) counts for the mesin of every unit.
 */
class LaporanUlOpnameTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $induk;

    private Unit $lain;

    private Machine $mirrlees;

    private Machine $cummins;

    private LubricantType $aurelia;

    private LubricantType $meditran;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        Carbon::setTestNow('2026-09-10 08:00:00');

        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Poasia']);
        $this->induk = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $this->lain = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Poasia Containerized', 'is_active' => true]);
        foreach ([$this->induk, $this->lain] as $unit) {
            FuelTank::factory()->forUnit($unit)->create(['name' => "Tangki {$unit->id}", 'fuel_type' => TankFuelType::Hsd, 'is_active' => true]);
        }
        $this->mirrlees = $this->mesin($this->induk, 'MIRRLEES #1');
        $this->mesin($this->induk, 'MIRRLEES #2');
        $this->cummins = $this->mesin($this->lain, 'CUMMINS #1');
        $this->aurelia = LubricantType::factory()->forUnit($this->induk)->create(['name' => 'Total Aurelia', 'unit_of_measure' => 'liter']);
        $this->meditran = LubricantType::factory()->forUnit($this->lain)->create(['name' => 'Meditran SX', 'unit_of_measure' => 'liter']);

        // 1 – 2 August: 1.000 + 1.000 kWh and 300 + 200 liter BBM at each of two mesin, pelumas per unit.
        foreach ([[$this->induk, $this->mirrlees, $this->aurelia], [$this->lain, $this->cummins, $this->meditran]] as [$unit, $machine, $lubricant]) {
            foreach ([['2026-08-01', 0, 300, 500], ['2026-08-02', 1000, 200, 440]] as [$tanggal, $kwh, $liter, $stand]) {
                $flow = $tanggal === '2026-08-01' ? 10000 : 10300;
                $this->opname($unit, OpnameJenis::Kwh, $tanggal, ['produksi' => ["m{$machine->id}" => ['awal' => 5000 + $kwh, 'akhir' => 6000 + $kwh]]]);
                $this->opname($unit, OpnameJenis::Bbm, $tanggal, ['administrasi' => ["m{$machine->id}" => ['awal' => $flow, 'akhir' => $flow + $liter]]]);
                $this->opname($unit, OpnameJenis::Pelumas, $tanggal, ['pelumas' => ["l{$lubricant->id}" => ['awal' => $stand, 'akhir' => $stand - 60]]]);
            }
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function mesin(Unit $unit, string $name): Machine
    {
        return Machine::factory()->forUnit($unit)->create(['name' => $name, 'is_active' => true, 'capacity_kw' => 2500, 'kwh_faktor_kali_produksi' => 1, 'kwh_faktor_kali_ps' => 1]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function opname(Unit $unit, OpnameJenis $jenis, string $tanggal, array $data): void
    {
        OperatorOpname::query()->create(['unit_id' => $unit->id, 'jenis' => $jenis, 'tanggal' => $tanggal, 'data' => $data]);
    }

    /**
     * @param  list<Unit>  $units
     * @return array{kpis: array<string, mixed>, tables: array<string, array<string, mixed>>}
     */
    private function figures(array $units, int $month = 8): array
    {
        $data = app(ModuleResume::class)->aggregate('operasi', new Collection($units), $month, 2026);

        return [
            'kpis' => collect($data['raw_kpis'])->pluck('value', 'key')->all(),
            'tables' => collect($data['sections'])->keyBy('title')->all(),
        ];
    }

    public function test_what_nobody_typed_in_comes_from_the_opname(): void
    {
        ['kpis' => $kpis, 'tables' => $tables] = $this->figures([$this->induk, $this->lain]);

        $this->assertEquals(4.0, $kpis['netto']);
        $this->assertEquals(0.25, $kpis['sfc']);
        $this->assertSame('1.000', $tables['Persediaan Bahan Bakar (liter)']['footer'][3]);
        $this->assertSame(['Agu 26', '1,00'], collect($tables['Pemakaian BBM 6 Bulan Terakhir (kL)']['rows'])->last());
        $this->assertSame(['TOTAL PELUMAS', '240,00', '0,00', '240,00'], $tables['Pemakaian Pelumas (liter)']['footer']);

        // The mesin of every unit, with the BBM of the opname.
        $machines = collect($tables['Rincian Kinerja & Jam Operasi per Mesin']['rows'])->keyBy(0);
        $this->assertCount(3, $machines);
        $this->assertSame(['2.000,00', '500,00'], array_slice($machines['CUMMINS #1 (PLTD Poasia Containerized)'], 7, 2));

        // Each unit on its own.
        $this->assertEquals(0.25, $this->figures([$this->lain])['kpis']['sfc']);

        // Read only.
        $this->assertSame(0, OperasiPemakaianBbm::query()->count() + OperasiPemakaianPelumas::query()->count() + OperasiPersediaan::query()->count());
    }

    public function test_a_sheet_filed_on_the_induk_counts_for_the_other_unit_and_wins_over_the_opname(): void
    {
        $period = ['unit_id' => $this->induk->id, 'month' => 8, 'year' => 2026];
        $code = 'HSD';
        // The TL fills the sheets once, for the mesin of both units.
        OperasiPemakaianBbm::query()->create([...$period, 'raw_readings' => ["{$code}_{$this->mirrlees->id}" => [1 => 400], "{$code}_{$this->cummins->id}" => [1 => 700]], 'totals_by_fuel' => [$code => 1100], 'totals_by_machine' => [], 'grand_total_liter' => 1100]);
        OperasiPemakaianPelumas::query()->create([...$period, 'raw_readings' => ["{$this->meditran->id}_{$this->cummins->id}" => [1 => 25, 5 => 10]], 'readings_ganti' => ["{$this->meditran->id}_{$this->cummins->id}" => [5 => 10]]]);
        OperasiJamMesin::query()->create([...$period, 'jenis' => 'operasi', 'readings' => [$this->cummins->id => [1 => 20]]]);

        ['kpis' => $kpis, 'tables' => $tables] = $this->figures([$this->induk, $this->lain]);

        // Typed: 400 + 700 on the 1st; the 2nd (200 + 200) from the opname.
        $this->assertEquals(round(1500 / 4000, 3), $kpis['sfc']);
        $this->assertSame('1.500', $tables['Persediaan Bahan Bakar (liter)']['footer'][3]);
        // Meditran 25 typed + 60 of the 2nd, ganti 10; Aurelia 120 from the opname.
        $this->assertSame(['TOTAL PELUMAS', '205,00', '10,00', '215,00'], $tables['Pemakaian Pelumas (liter)']['footer']);
        $this->assertSame('20,00', collect($tables['Rincian Kinerja & Jam Operasi per Mesin']['rows'])->keyBy(0)['CUMMINS #1 (PLTD Poasia Containerized)'][3]);

        $this->assertEquals(round(900 / 2000, 3), $this->figures([$this->lain])['kpis']['sfc']);
        $this->assertEquals(round(600 / 2000, 3), $this->figures([$this->induk])['kpis']['sfc']);
    }

    public function test_one_persediaan_for_both_units_carries_on_from_the_bbm_of_both(): void
    {
        OperasiPersediaan::query()->create(['unit_id' => $this->induk->id, 'jenis' => PersediaanJenis::Bbm, 'month' => 8, 'year' => 2026, 'opening' => ['HSD' => 9000], 'entries' => []]);

        $august = $this->figures([$this->induk, $this->lain])['tables']['Persediaan Bahan Bakar (liter)']['footer'];
        $september = $this->figures([$this->induk, $this->lain], 9)['tables']['Persediaan Bahan Bakar (liter)']['footer'];

        $this->assertSame(['9.000', '1.000', '8.000'], [$august[1], $august[3], $august[5]]);
        $this->assertSame('8.000', $september[1]);

        // A unit with a Persediaan of its own is read on its own.
        OperasiPersediaan::query()->create(['unit_id' => $this->lain->id, 'jenis' => PersediaanJenis::Bbm, 'month' => 8, 'year' => 2026, 'opening' => ['HSD' => 600], 'entries' => []]);
        $this->assertSame('9.600', $this->figures([$this->induk, $this->lain])['tables']['Persediaan Bahan Bakar (liter)']['footer'][1]);
    }

    public function test_the_dashboard_and_the_resume_keep_what_was_typed(): void
    {
        $units = new Collection([$this->induk, $this->lain]);
        $data = app(OperasiDashboard::class)->build($units, Carbon::parse('2026-08-31'), [['code' => 'HSD', 'name' => 'HSD']], ['Total Aurelia', 'Meditran SX']);

        $this->assertEquals(0.0, collect($data['kpis'])->firstWhere('key', 'sfc')['value']);
        $this->assertEquals(0.0, array_sum(array_column($data['pelumas'], 'tambah')));
        $this->assertEquals(0.0, array_sum($data['fuel_monthly']['series'][0]['values']));

        // Outside the Laporan UL a unit reads only its own sheet.
        OperasiPemakaianBbm::query()->create(['unit_id' => $this->induk->id, 'month' => 8, 'year' => 2026, 'raw_readings' => ["HSD_{$this->cummins->id}" => [1 => 700]], 'totals_by_fuel' => ['HSD' => 700], 'totals_by_machine' => [], 'grand_total_liter' => 700]);
        $own = fn (): ?OperasiPemakaianBbm => UlReportScope::first(OperasiPemakaianBbm::query()->where('unit_id', $this->lain->id)->where('month', 8)->where('year', 2026));
        $this->assertNull($own());
        $this->assertNotNull(UlReportScope::withUlSheets($this->lain, $own));
        $this->assertNull($own());
    }
}
