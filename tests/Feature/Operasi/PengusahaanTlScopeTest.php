<?php

namespace Tests\Feature\Operasi;

use App\Enums\FuelType;
use App\Enums\RoleName;
use App\Enums\TankFuelType;
use App\Enums\UnitTlStructure;
use App\Models\FuelReceipt;
use App\Models\FuelTank;
use App\Models\HarLaporanKegiatan;
use App\Models\LogistikFormRow;
use App\Models\Machine;
use App\Models\OperasiPemakaianBbm;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Reports\UlReportScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The Akses 2 input pages (Pengusahaan Operasi & Pemeliharaan) per lingkup TL
 * (user, 2026-12-20): PLTD Wua-Wua (TL Operasi, TL Pemeliharaan) and PLTD
 * Langara (TL Ophar) each see and save only their own unit, while the UL's
 * containerized unit goes with the UL's own unit.
 */
class PengusahaanTlScopeTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private ServiceUnit $ul;

    private Unit $wuawua;

    private Unit $langara;

    private Machine $wuawuaMachine;

    private Machine $langaraMachine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $this->ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Wua Wua']);
        $this->wuawua = $this->unit('PLTD Wua-Wua', UnitTlStructure::Terpisah);
        $this->langara = $this->unit('PLTD Langara', UnitTlStructure::Ophar);
        $this->wuawuaMachine = $this->machine($this->wuawua, 'MESIN WUA');
        $this->langaraMachine = $this->machine($this->langara, 'MESIN LANGARA');
    }

    public function test_each_tl_sees_only_the_sheet_of_its_own_unit(): void
    {
        $this->bbmSheet($this->wuawua, $this->wuawuaMachine, 120);
        $this->bbmSheet($this->langara, $this->langaraMachine, 80);

        foreach ([
            [RoleName::TeamLeaderOperasi, $this->wuawua, $this->wuawuaMachine, 120],
            [RoleName::TeamLeaderOphar, $this->langara, $this->langaraMachine, 80],
        ] as [$role, $unit, $machine, $liter]) {
            $this->actingAs($this->userWithRole($role, $unit))
                ->get(route('operasi.pengusahaan.pemakaian-bbm.index', ['month' => 9, 'year' => 2026]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->has('units', 1)
                    ->where('units.0.id', $unit->id)
                    ->where('units.0.name', $unit->name)
                    ->where('filters.unit_id', $unit->id)
                    ->where('fuels', fn ($fuels): bool => collect($fuels)->pluck('machines.*.id')->flatten()->unique()->values()->all() === [$machine->id])
                    ->where("readings.HSD_{$machine->id}.1", $liter));
        }
    }

    public function test_saving_one_unit_keeps_the_sheet_of_the_other_tl(): void
    {
        $this->bbmSheet($this->langara, $this->langaraMachine, 80);

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $this->wuawua))
            ->post(route('operasi.pengusahaan.pemakaian-bbm.store'), $this->bbmPayload($this->wuawua, $this->wuawuaMachine, 130))
            ->assertSessionHasNoErrors();
        $this->assertSame(130.0, $this->bbmTotal($this->wuawua));
        $this->assertSame(80.0, $this->bbmTotal($this->langara));

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOphar, $this->langara))
            ->post(route('operasi.pengusahaan.pemakaian-bbm.store'), $this->bbmPayload($this->langara, $this->langaraMachine, 90))
            ->assertSessionHasNoErrors();
        $this->assertSame(130.0, $this->bbmTotal($this->wuawua));
        $this->assertSame(90.0, $this->bbmTotal($this->langara));
    }

    public function test_a_tl_cannot_open_or_write_the_other_unit(): void
    {
        $wuawuaTl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->wuawua);
        $opharTl = $this->userWithRole(RoleName::TeamLeaderOphar, $this->langara);

        $this->actingAs($wuawuaTl)->post(route('operasi.pengusahaan.pemakaian-bbm.store'), $this->bbmPayload($this->langara, $this->langaraMachine, 1))->assertForbidden();
        $this->actingAs($opharTl)->post(route('operasi.pengusahaan.pemakaian-bbm.store'), $this->bbmPayload($this->wuawua, $this->wuawuaMachine, 1))->assertForbidden();
        $this->assertSame(0, OperasiPemakaianBbm::query()->count());

        // Asking for the other unit in the address falls back to the user's own unit.
        $this->actingAs($opharTl)
            ->get(route('operasi.pengusahaan.pemakaian-bbm.index', ['unit_id' => $this->wuawua->id, 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('filters.unit_id', $this->langara->id));

        $receipt = FuelReceipt::factory()->create(['unit_id' => $this->wuawua->id]);
        $this->actingAs($opharTl)->delete(route('operasi.pengusahaan.fuel-receipt.destroy', $receipt))->assertForbidden();
        $this->assertModelExists($receipt);
    }

    public function test_pemeliharaan_pages_follow_the_same_split(): void
    {
        LogistikFormRow::query()->create(['form' => 'input-logistik', 'unit_id' => $this->langara->id, 'month' => 9, 'year' => 2026, 'section' => 'peralatan', 'position' => 1, 'data' => ['nama' => 'Kunci Langara']]);
        $tl = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->wuawua);

        $this->actingAs($tl)->get(route('har.pengusahaan.input-logistik.index', ['month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('unit.name', 'PLTD Wua-Wua')->where('has_saved', false));

        $this->actingAs($tl)->post(route('har.pengusahaan.input-logistik.store'), [
            'unit_id' => $this->wuawua->id, 'month' => 9, 'year' => 2026,
            'rows' => [['section' => 'peralatan', 'data' => ['nama' => 'Kunci Wua-Wua']]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            [$this->wuawua->id => 'Kunci Wua-Wua', $this->langara->id => 'Kunci Langara'],
            LogistikFormRow::query()->where('form', 'input-logistik')->orderBy('unit_id')->get()->mapWithKeys(fn (LogistikFormRow $row): array => [$row->unit_id => $row->data['nama']])->all(),
        );
    }

    public function test_the_containerized_unit_goes_with_the_unit_of_the_tl_who_leads_it(): void
    {
        $container = $this->unit('PLTD Wua-Wua Containerized', UnitTlStructure::Containerized);
        $machine = $this->machine($container, 'MESIN CONT');

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $this->wuawua))
            ->get(route('operasi.pengusahaan.pemakaian-bbm.index', ['month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('units', 1)
                ->where('fuels', fn ($fuels): bool => collect($fuels)->pluck('machines.*.id')->flatten()->unique()->sort()->values()->all() === [$this->wuawuaMachine->id, $machine->id]));
    }

    public function test_an_account_that_only_reads_the_whole_ul_keeps_the_combined_view(): void
    {
        $this->bbmSheet($this->wuawua, $this->wuawuaMachine, 120);
        $this->bbmSheet($this->langara, $this->langaraMachine, 80);

        $this->actingAs($this->userWithRole(RoleName::ManagerUl, $this->ul))
            ->get(route('operasi.pengusahaan.pemakaian-bbm.index', ['month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('units', 1)
                ->where('units.0.name', 'UL PLTD Wua Wua')
                ->where("readings.HSD_{$this->wuawuaMachine->id}.1", 120)
                ->where("readings.HSD_{$this->langaraMachine->id}.1", 80));
    }

    public function test_an_admin_ul_fills_the_units_one_by_one_without_dropping_the_other(): void
    {
        $this->bbmSheet($this->langara, $this->langaraMachine, 80);
        $admin = $this->userWithRole(RoleName::AdminUl, $this->ul);

        $this->actingAs($admin)->get(route('operasi.pengusahaan.pemakaian-bbm.index', ['month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('units', fn ($units): bool => collect($units)->pluck('name')->all() === ['PLTD Langara', 'PLTD Wua-Wua']));

        $this->actingAs($admin)
            ->post(route('operasi.pengusahaan.pemakaian-bbm.store'), $this->bbmPayload($this->wuawua, $this->wuawuaMachine, 130))
            ->assertSessionHasNoErrors();
        $this->assertSame(80.0, $this->bbmTotal($this->langara));
    }

    public function test_the_migration_moves_log_kegiatan_entries_to_the_unit_with_its_own_tl_ophar(): void
    {
        $container = $this->unit('PLTD Wua-Wua Containerized', UnitTlStructure::Containerized);
        $entry = fn (?Unit $source): HarLaporanKegiatan => HarLaporanKegiatan::factory()->create(['unit_id' => $this->wuawua->id, 'source_unit_id' => $source?->id]);
        [$langara, $own, $contained, $unknown] = [$entry($this->langara), $entry($this->wuawua), $entry($container), $entry(null)];

        $migration = require database_path('migrations/2026_12_20_062511_move_har_laporan_kegiatans_to_tl_ophar_units.php');
        $migration->up();
        $migration->up();

        $this->assertSame($this->langara->id, $langara->refresh()->unit_id);
        foreach ([$own, $contained, $unknown] as $kept) {
            $this->assertSame($this->wuawua->id, $kept->refresh()->unit_id);
        }
    }

    public function test_the_laporan_per_bidang_scope_still_combines_the_whole_ul(): void
    {
        $this->assertEqualsCanonicalizing([$this->wuawua->id, $this->langara->id], UlReportScope::unitIdsFor($this->wuawua->id));
        $this->assertEqualsCanonicalizing(
            ['MESIN WUA', 'MESIN LANGARA'],
            UlReportScope::run($this->wuawua, fn (): array => Machine::query()->where('unit_id', $this->wuawua->id)->pluck('name')->all()),
        );
    }

    private function unit(string $name, UnitTlStructure $structure): Unit
    {
        $unit = Unit::factory()->forServiceUnit($this->ul)->create(['name' => $name, 'tl_structure' => $structure, 'is_active' => true]);
        FuelTank::factory()->forUnit($unit)->create(['fuel_type' => TankFuelType::Hsd, 'is_active' => true]);

        return $unit;
    }

    private function machine(Unit $unit, string $name): Machine
    {
        return Machine::factory()->forUnit($unit)->create(['name' => $name, 'fuel_type' => FuelType::HsdOnly, 'is_active' => true]);
    }

    private function bbmSheet(Unit $unit, Machine $machine, float $liter): void
    {
        OperasiPemakaianBbm::query()->create([
            'unit_id' => $unit->id, 'month' => 9, 'year' => 2026,
            'raw_readings' => ["HSD_{$machine->id}" => [1 => $liter]],
            'totals_by_fuel' => ['HSD' => $liter],
            'totals_by_machine' => ["HSD_{$machine->id}" => $liter],
            'grand_total_liter' => $liter,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function bbmPayload(Unit $unit, Machine $machine, float $liter): array
    {
        return ['unit_id' => $unit->id, 'month' => 9, 'year' => 2026, 'readings' => ["HSD_{$machine->id}" => [1 => $liter]]];
    }

    private function bbmTotal(Unit $unit): float
    {
        return (float) OperasiPemakaianBbm::query()->where('unit_id', $unit->id)->sole()->grand_total_liter;
    }
}
