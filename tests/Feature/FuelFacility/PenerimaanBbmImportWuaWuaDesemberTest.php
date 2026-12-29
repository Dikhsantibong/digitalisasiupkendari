<?php

namespace Tests\Feature\FuelFacility;

use App\Enums\PersediaanJenis;
use App\Enums\RoleName;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\Unit;
use App\Services\Operasi\PersediaanSheet;
use App\Services\Operasi\RekapPenerimaanBbmSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Import of the PLTD Wua-Wua Penerimaan BBM of December 2026 from the unit's
 * rekap (user, 2026-12-29): data rows only, one form per delivery order,
 * nothing duplicated or changed.
 */
class PenerimaanBbmImportWuaWuaDesemberTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_29_144402_import_pltd_wua_wua_penerimaan_bbm_desember_2026.php';

    /** Liters received per day of the month, as in the rekap. */
    private const LITERS = [1 => 110000.0, 3 => 110000.0, 5 => 70000.0, 14 => 120000.0, 17 => 70000.0, 18 => 45000.0, 22 => 50000.0, 26 => 80000.0];

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua', 'is_active' => true]);
    }

    public function test_every_delivery_order_becomes_one_form(): void
    {
        $this->migration()->up();

        $receipts = FuelFacilityBbmReceipt::query()->where('unit_id', $this->unit->id)->orderBy('id')->get();
        $this->assertCount(53, $receipts);
        $this->assertCount(53, $receipts->pluck('no_delivery_order')->unique());

        $first = $receipts->first();
        $this->assertSame('2026-12-01', $first->tanggal->toDateString());
        $this->assertSame('2026-12-01', $first->tanggal_ttd->toDateString());
        $this->assertSame('mobil', $first->transport_mode->value);
        $this->assertSame($first->transport_mode->defaultDocumentNumber(), $first->no_dokumen);
        $this->assertSame(['8147626933', 'FRA', '10.000 L', '0,8450'], [$first->no_delivery_order, $first->transportir, $first->volume_angkut, $first->density]);
        $this->assertSame(['14:05', '14:22', 'DT 9971 LE'], [$first->details['jam_keluar_depot'], $first->details['jam_masuk_pltd'], $first->details['no_pol_transportir']]);
        $this->assertSame(['2026-12-26', '8148632150', '0,8260'], [$receipts->last()->tanggal->toDateString(), $receipts->last()->no_delivery_order, $receipts->last()->density]);

        foreach ($receipts as $receipt) {
            // The form's own structure, every truck arriving after it left.
            $this->assertEquals($receipt->normalizedDetails(), $receipt->details);
            $this->assertLessThan($receipt->details['jam_masuk_pltd'], $receipt->details['jam_keluar_depot']);
            $this->assertNotEmpty($receipt->nama_transportir);
            // Not in the rekap: left for the unit, never made up.
            $this->assertNull($receipt->nama_petugas_penerima);
            $this->assertNull($receipt->tanki_storage);
        }
    }

    public function test_the_liters_reach_the_rekap_and_the_persediaan(): void
    {
        $this->migration()->up();

        $rekap = app(RekapPenerimaanBbmSheet::class);
        $rows = $rekap->rows($rekap->sourceRows([$this->unit->id], 12, 2026), []);
        $this->assertCount(53, $rows);
        $this->assertSame(655000.0, $rekap->totalLiters($rows));

        $received = app(PersediaanSheet::class)->fuelFacilityPenerimaan($this->unit, PersediaanJenis::Bbm, 12, 2026, [['key' => 'HSD', 'name' => 'High Speed Diesel']]);
        $this->assertEquals(['HSD' => self::LITERS], $received);
    }

    public function test_the_unit_can_open_and_complete_an_imported_form(): void
    {
        $this->migration()->up();
        $koordinator = $this->userWithRole(RoleName::KoordinatorFuelFacility, $this->unit);

        $this->actingAs($koordinator)
            ->get(route('fuel-facility.input.penerimaan-bbm.index', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.mobil', 53)
                ->has('receipts', 53)
                ->where('rekap.rows.0.no_do_bl', '8147626933')
                ->where('rekap.rows.0.volume_liter', '10.000 L')
                ->where('rekap.rows.52.no_do_bl', '8148632150'));

        $receipt = FuelFacilityBbmReceipt::query()->where('no_delivery_order', '8147626933')->sole();
        $this->actingAs($koordinator)->get(route('fuel-facility.input.penerimaan-bbm.pdf', $receipt))->assertOk();
        $this->actingAs($koordinator)->put(route('fuel-facility.input.penerimaan-bbm.update', $receipt), [
            ...$receipt->only(['unit_id', 'no_dokumen', 'no_delivery_order', 'transportir', 'volume_angkut', 'density', 'nama_transportir', 'details']),
            'transport_mode' => 'mobil',
            'tanggal' => '2026-12-01',
            'nama_petugas_penerima' => 'Petugas Uji',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Petugas Uji', $receipt->fresh()->nama_petugas_penerima);

        // Rolling back keeps the form the unit has saved.
        $this->migration()->down();
        $this->assertSame([$receipt->id], FuelFacilityBbmReceipt::query()->pluck('id')->all());
    }

    public function test_existing_forms_stay_and_nothing_is_duplicated(): void
    {
        $own = FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->create(['tanggal' => '2026-12-01', 'no_delivery_order' => '8147 626 933']);
        $other = FuelFacilityBbmReceipt::factory()->forUnit(Unit::factory()->create(['code' => 'PLTD-POASIA']))->create(['tanggal' => '2026-12-01', 'no_delivery_order' => '8147626934']);
        $before = $own->fresh()->getAttributes();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(53, FuelFacilityBbmReceipt::query()->where('unit_id', $this->unit->id)->count());
        $this->assertSame($before, $own->fresh()->getAttributes());

        $this->migration()->down();
        $this->assertSame([$own->id, $other->id], FuelFacilityBbmReceipt::query()->orderBy('id')->pluck('id')->all());
    }

    public function test_nothing_happens_without_the_wua_wua_unit(): void
    {
        $this->unit->update(['code' => 'PLTD-LAIN']);

        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame(0, FuelFacilityBbmReceipt::query()->count());
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }
}
