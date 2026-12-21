<?php

namespace Tests\Feature\Operasi;

use App\Enums\PersediaanJenis;
use App\Enums\RoleName;
use App\Enums\TankFuelType;
use App\Models\BbmType;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\FuelTank;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\OperasiPersediaan;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Operasi\PersediaanSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Persediaan Bahan Bakar (4 periods) and Persediaan Pelumas (the 3 periods of
 * Pemakaian Pelumas): typed penerimaan / pengiriman, pemakaian from the
 * Pemakaian sheets and an opening stock carried from last month.
 */
class PersediaanTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $mak1;

    private Machine $mak2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $this->unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create();
        $hsd = BbmType::factory()->forUnit($this->unit)->create(['code' => 'HSD', 'name' => 'Bio Solar', 'sort_order' => 0]);
        $mfo = BbmType::factory()->forUnit($this->unit)->create(['code' => 'MFO', 'name' => 'MFO', 'sort_order' => 1]);
        FuelTank::factory()->create(['unit_id' => $this->unit->id, 'name' => 'TANGKI HSD 1', 'bbm_type_id' => $hsd->id, 'fuel_type' => TankFuelType::Hsd, 'is_active' => true]);
        FuelTank::factory()->create(['unit_id' => $this->unit->id, 'name' => 'LFO 2', 'bbm_type_id' => $mfo->id, 'fuel_type' => TankFuelType::Mfo, 'is_active' => true]);
        $this->mak1 = Machine::factory()->forUnit($this->unit)->create(['name' => 'MAK #1', 'is_active' => true]);
        $this->mak2 = Machine::factory()->forUnit($this->unit)->create(['name' => 'MAK #2', 'is_active' => true]);
    }

    private function period(int $month = 9, array $extra = []): array
    {
        return ['unit_id' => $this->unit->id, 'month' => $month, 'year' => 2026] + $extra;
    }

    public function test_persediaan_bbm_runs_the_stock_per_day_with_four_periods(): void
    {
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
        $this->actingAs($tl)->post(route('operasi.pengusahaan.pemakaian-bbm.store'), $this->period(9, ['readings' => [
            "HSD_{$this->mak1->id}" => ['1' => 20000, '15' => 10000],
            "HSD_{$this->mak2->id}" => ['1' => 9669],
        ]]))->assertSessionHasNoErrors();

        $this->actingAs($tl)->post(route('operasi.pengusahaan.persediaan-bbm.store'), $this->period(9, [
            'opening' => ['HSD' => 583058],
            'entries' => [
                'HSD' => ['3' => ['penerimaan' => 30000], '15' => ['kirim_1' => 15000]],
                // Not a BBM of this unit.
                'B30' => ['1' => ['penerimaan' => 5]],
            ],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $record = OperasiPersediaan::query()->sole();
        $this->assertSame(PersediaanJenis::Bbm, $record->jenis);
        $this->assertSame(['HSD'], array_keys($record->entries));
        $this->assertEquals(583058, $record->opening['HSD']);
        // 583058 − 29669 + 30000 − 10000 − 15000
        $this->assertEquals(558389, $record->closing['HSD']);

        $this->actingAs($tl)->get(route('operasi.pengusahaan.persediaan-bbm.index', $this->period()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pengusahaan/operasi/persediaan-bbm/index')
                ->has('items', 2)
                ->where('items.0.key', 'HSD')
                ->where('items.1.key', 'MFO')
                ->has('periods', 4)
                ->where('periods.2.from', 15)
                ->where('periods.2.to', 22)
                ->where('periods.3.to', 30)
                ->where('kirim_columns', ['kirim_1' => 'TUG 8 / Kembali Sewa SMP', 'kirim_2' => 'Pinjam THAS'])
                ->where('pemakaian.HSD.1', 29669)
                ->where('pemakaian.HSD.15', 10000)
                ->where('carried_opening.HSD', null)
                ->where('can_write', true));

        // October carries September's saldo akhir; an unchanged opening is not stored as a correction.
        $this->actingAs($tl)->get(route('operasi.pengusahaan.persediaan-bbm.index', $this->period(10)))
            ->assertInertia(fn ($page) => $page->where('carried_opening.HSD', 558389)->where('carried_opening.MFO', 0));
        $this->actingAs($tl)->post(route('operasi.pengusahaan.persediaan-bbm.store'), $this->period(10, ['opening' => ['HSD' => 558389, 'MFO' => 100]]))
            ->assertSessionHasNoErrors();
        $this->assertSame(['MFO' => 100], array_map('intval', OperasiPersediaan::query()->where('month', 10)->sole()->opening));

        $this->actingAs($tl)->post(route('operasi.pengusahaan.persediaan-bbm.store'), $this->period(9, ['entries' => ['HSD' => ['1' => ['penerimaan' => -1]]]]))
            ->assertSessionHasErrors('entries.*.*.*');
    }

    public function test_persediaan_pelumas_uses_the_periods_of_pemakaian_pelumas(): void
    {
        $oli = LubricantType::factory()->forUnit($this->unit)->create(['name' => 'Sallyx 420', 'is_active' => true]);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
        $this->actingAs($tl)->post(route('operasi.pengusahaan.pemakaian-pelumas.store'), $this->period(9, ['readings' => ["{$oli->id}_{$this->mak1->id}" => ['2' => 418]]]));

        $this->actingAs($tl)->post(route('operasi.pengusahaan.persediaan-pelumas.store'), $this->period(9, [
            'opening' => [(string) $oli->id => 2717],
            'entries' => [(string) $oli->id => ['23' => ['penerimaan' => 9405, 'kirim_3' => 5]]],
        ]))->assertSessionHasNoErrors();

        $this->assertEquals(2717 - 418 + 9405 - 5, OperasiPersediaan::query()->where('jenis', 'pelumas')->sole()->closing[$oli->id]);

        $this->actingAs($tl)->get(route('operasi.pengusahaan.persediaan-pelumas.index', $this->period()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pengusahaan/operasi/persediaan-pelumas/index')
                ->where('items.0.name', 'Sallyx 420')
                ->has('periods', 3)
                ->where('periods.0.to', 10)
                ->where('periods.2.from', 21)
                ->where('kirim_columns', ['kirim_1' => 'TUG 8', 'kirim_2' => 'TUG 10', 'kirim_3' => 'Over Flow'])
                ->where("pemakaian.{$oli->id}.2", 418));
    }

    public function test_readers_view_and_print_but_cannot_save(): void
    {
        $managerUl = $this->userWithRole(RoleName::ManagerUl, $this->unit->serviceUnit);

        foreach (['bbm', 'pelumas'] as $jenis) {
            $this->actingAs($managerUl)->get(route("operasi.pengusahaan.persediaan-{$jenis}.index", $this->period()))->assertOk()
                ->assertInertia(fn ($page) => $page->where('can_write', false));
            $this->actingAs($managerUl)->get(route("operasi.pengusahaan.persediaan-{$jenis}.pdf", $this->period()))->assertOk()
                ->assertHeader('content-type', 'application/pdf');
            $this->actingAs($managerUl)->post(route("operasi.pengusahaan.persediaan-{$jenis}.store"), $this->period())->assertForbidden();
        }
    }

    // Penerimaan BBM from Fuel Facility (user, 2026-12-22)

    private function receipt(string $tanggal, string $volume, ?string $tank): FuelFacilityBbmReceipt
    {
        return FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->create(['tanggal' => $tanggal, 'volume_angkut' => $volume, 'tanki_storage' => $tank]);
    }

    public function test_the_bbm_penerimaan_comes_from_the_fuel_facility_receipts_of_the_month(): void
    {
        $this->receipt('2026-09-03', '16.000', 'Tangki HSD 1');
        $this->receipt('2026-09-03', '8.000 L', 'TANGKI HSD 1');
        $this->receipt('2026-09-10', '5 KL', 'LFO 2');
        // A tank not in the master goes to the jenis named in it.
        $this->receipt('2026-09-12', '1.500', 'Tangki Darurat MFO');
        // Another month, or no volume: not counted.
        $this->receipt('2026-10-01', '9.000', 'TANGKI HSD 1');
        $this->receipt('2026-09-20', '', 'TANGKI HSD 1');
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);

        $this->actingAs($tl)->get(route('operasi.pengusahaan.persediaan-bbm.index', $this->period()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('penerimaan_source.HSD.3', 24000)
                ->where('penerimaan_source.MFO.10', 5000)
                ->where('penerimaan_source.MFO.12', 1500)
                ->missing('penerimaan_source.HSD.20')
                // The sheet already holds them.
                ->where('entries.HSD.3.penerimaan', 24000)
                ->where('entries.MFO.10.penerimaan', 5000));

        // Saved untouched: nothing of Fuel Facility is copied into the sheet, the saldo still counts it.
        $this->actingAs($tl)->post(route('operasi.pengusahaan.persediaan-bbm.store'), $this->period(9, [
            'opening' => ['HSD' => 1000],
            'entries' => ['HSD' => ['3' => ['penerimaan' => 24000]], 'MFO' => ['10' => ['penerimaan' => 5000], '12' => ['penerimaan' => 1500]]],
        ]))->assertSessionHasNoErrors();
        $record = OperasiPersediaan::query()->sole();
        $this->assertSame([], $record->entries);
        $this->assertEquals(25000, $record->closing['HSD']);
        $this->assertEquals(6500, $record->closing['MFO']);

        // A receipt edited later in Fuel Facility shows up at once.
        FuelFacilityBbmReceipt::query()->where('volume_angkut', '5 KL')->update(['volume_angkut' => '6.000']);
        $this->actingAs($tl)->get(route('operasi.pengusahaan.persediaan-bbm.index', $this->period()))
            ->assertInertia(fn ($page) => $page->where('entries.MFO.10.penerimaan', 6000));
        $this->actingAs($tl)->get(route('operasi.pengusahaan.persediaan-bbm.pdf', $this->period()))->assertOk();
        $this->actingAs($tl)->get(route('operasi.pengusahaan.persediaan-bbm.index', $this->period(10)))
            ->assertInertia(fn ($page) => $page->where('carried_opening.HSD', 25000)->where('carried_opening.MFO', 7500)->where('entries.HSD.1.penerimaan', 9000));
    }

    public function test_a_corrected_penerimaan_is_kept_here_and_never_changes_the_fuel_facility_receipt(): void
    {
        $receipt = $this->receipt('2026-09-03', '16.000', 'TANGKI HSD 1');
        $this->receipt('2026-09-04', '2.000', 'TANGKI HSD 1');
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);

        // Day 3 corrected to 15 500, day 4 cleared, day 5 typed without a receipt.
        $this->actingAs($tl)->post(route('operasi.pengusahaan.persediaan-bbm.store'), $this->period(9, [
            'entries' => ['HSD' => ['3' => ['penerimaan' => 15500], '5' => ['penerimaan' => 700]]],
        ]))->assertSessionHasNoErrors();

        $record = OperasiPersediaan::query()->sole();
        $this->assertEquals(['3' => ['penerimaan' => 15500], '4' => ['penerimaan' => 0], '5' => ['penerimaan' => 700]], $record->entries['HSD']);
        $this->assertEquals(16200, $record->closing['HSD']);
        $this->assertSame('16.000', $receipt->fresh()->volume_angkut);
        $this->assertSame(2, FuelFacilityBbmReceipt::query()->count());

        $this->actingAs($tl)->get(route('operasi.pengusahaan.persediaan-bbm.index', $this->period()))
            ->assertInertia(fn ($page) => $page
                ->where('entries.HSD.3.penerimaan', 15500)
                ->where('entries.HSD.4.penerimaan', 0)
                ->where('penerimaan_source.HSD.3', 16000));

        // Back to the Fuel Facility figures: the corrections are dropped again.
        $this->actingAs($tl)->post(route('operasi.pengusahaan.persediaan-bbm.store'), $this->period(9, [
            'entries' => ['HSD' => ['3' => ['penerimaan' => 16000], '4' => ['penerimaan' => 2000]]],
        ]))->assertSessionHasNoErrors();
        $this->assertSame([], OperasiPersediaan::query()->sole()->entries);
    }

    public function test_pelumas_has_no_fuel_facility_source(): void
    {
        $this->receipt('2026-09-03', '16.000', 'TANGKI HSD 1');

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit))
            ->get(route('operasi.pengusahaan.persediaan-pelumas.index', $this->period()))
            ->assertInertia(fn ($page) => $page->where('penerimaan_source', null));
    }

    public function test_volume_texts_are_read_as_liters(): void
    {
        foreach (['16.000' => 16000.0, '16000 L' => 16000.0, '16.000,5' => 16000.5, '16 KL' => 16000.0, '10.000 KL' => 10000.0, '10,5 KL' => 10500.0, '8.500 liter' => 8500.0, '' => 0.0, 'abc' => 0.0] as $text => $liters) {
            $this->assertSame($liters, PersediaanSheet::liters((string) $text), "\"{$text}\"");
        }
    }
}
