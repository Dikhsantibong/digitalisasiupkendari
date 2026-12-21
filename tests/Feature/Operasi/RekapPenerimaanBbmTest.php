<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\OperasiRekap;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Operasi\RekapPenerimaanBbmSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Rekap Penerimaan BBM in Akses 2 — Input Operasi (user, 2026-12-22): Fuel
 * Facility's receipts of the UL, correctable without changing the receipts.
 */
class RekapPenerimaanBbmTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Unit $subUnit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Wua Wua']);
        $this->unit = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Wua-Wua', 'is_active' => true]);
        $this->subUnit = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Langara', 'is_active' => true]);
    }

    /**
     * @return array<string, int>
     */
    private function period(): array
    {
        return ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026];
    }

    public function test_the_rows_are_the_fuel_facility_receipts_of_the_ul_and_month(): void
    {
        $mobil = FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->create(['tanggal' => '2026-09-10', 'volume_angkut' => '16.000']);
        $kapal = FuelFacilityBbmReceipt::factory()->kapal()->forUnit($this->subUnit)->create(['tanggal' => '2026-09-03', 'volume_angkut' => '5 KL', 'transportir' => 'PT LAUT BIRU', 'no_delivery_order' => 'DO-9']);
        FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->create(['tanggal' => '2026-10-01']);
        FuelFacilityBbmReceipt::factory()->create(['tanggal' => '2026-09-05']);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);

        $this->actingAs($tl)->get(route('operasi.pengusahaan.rekap-penerimaan-bbm.index', $this->period()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pengusahaan/operasi/rekap-penerimaan-bbm/index')
                ->where('can_write', true)
                ->has('rows', 2)
                // By tanggal: the kapal receipt of Langara first.
                ->where('rows.0.key', 'ff-'.$kapal->id)
                ->where('rows.0.unit', 'PLTD Langara')
                ->where('rows.0.transportir_laut', 'PT LAUT BIRU')
                ->where('rows.0.transportir', '')
                ->where('rows.0.no_do_bl', 'DO-9 / BL-001/2026')
                ->where('rows.1.key', 'ff-'.$mobil->id)
                ->where('rows.1.transportir', 'PT. ANS JAYA ENERGI')
                ->where('rows.1.no_polisi', 'DT. 9872 LE')
                ->where('rows.1.jam', '09:17')
                ->where('rows.1.penerima_nama', 'RISKI')
                ->where('rows.1.edited', [])
                ->where('total_liters', fn ($total): bool => (float) $total === 21000.0)
                ->where('unit_names', ['PLTD Wua-Wua', 'PLTD Langara']));
    }

    public function test_a_correction_is_stored_apart_and_the_receipt_never_changes(): void
    {
        $receipt = FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->create(['tanggal' => '2026-09-10', 'volume_angkut' => '16.000']);
        $before = $receipt->fresh()->getAttributes();
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
        $key = 'ff-'.$receipt->id;
        $source = app(RekapPenerimaanBbmSheet::class)->sourceRows([$this->unit->id], 9, 2026)[$key];
        $row = array_intersect_key($source, array_flip(RekapPenerimaanBbmSheet::FIELDS));

        $this->actingAs($tl)->post(route('operasi.pengusahaan.rekap-penerimaan-bbm.store'), [...$this->period(), 'rows' => [
            ['key' => $key, ...$row, 'volume_liter' => '15.950', 'penerima_nama' => 'RISKI A.'],
            ['key' => 'm-baru', ...array_fill_keys(RekapPenerimaanBbmSheet::FIELDS, ''), 'tanggal' => '2026-09-20', 'unit' => 'PLTD Langara', 'transportir' => 'CV MANUAL', 'volume_liter' => '4.000'],
            // An empty added row is dropped; a key of an unknown receipt is ignored.
            ['key' => 'm-kosong', ...array_fill_keys(RekapPenerimaanBbmSheet::FIELDS, '')],
            ['key' => 'ff-999999', ...$row, 'transportir' => 'X'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame($before, $receipt->fresh()->getAttributes());
        $this->assertSame([
            $key => ['penerima_nama' => 'RISKI A.', 'volume_liter' => '15.950'],
            'm-baru' => ['tanggal' => '2026-09-20', 'unit' => 'PLTD Langara', 'transportir_laut' => '', 'transportir' => 'CV MANUAL', 'no_polisi' => '', 'no_do_bl' => '', 'jam' => '', 'penerima_nama' => '', 'volume_liter' => '4.000', 'jenis_bbm' => '', 'pemasok' => '', 'nilai_kalor' => '', 'harga_per_liter' => '', 'ongkos_angkut' => '', 'biaya_surveyor' => '', 'keterangan' => ''],
        ], OperasiRekap::query()->where('jenis', RekapPenerimaanBbmSheet::JENIS)->sole()->overrides);

        $this->actingAs($tl)->get(route('operasi.pengusahaan.rekap-penerimaan-bbm.index', $this->period()))
            ->assertInertia(fn ($page) => $page
                ->has('rows', 2)
                ->where('rows.0.volume_liter', '15.950')
                ->where('rows.0.source.volume_liter', '16.000')
                ->where('rows.0.edited', ['penerima_nama', 'volume_liter'])
                ->where('rows.1.is_manual', true)
                ->where('rows.1.transportir', 'CV MANUAL')
                ->where('total_liters', fn ($total): bool => (float) $total === 19950.0));

        // A later change in Fuel Facility shows through where no correction exists.
        $receipt->update(['transportir' => 'PT BARU']);
        $this->actingAs($tl)->get(route('operasi.pengusahaan.rekap-penerimaan-bbm.index', $this->period()))
            ->assertInertia(fn ($page) => $page->where('rows.0.transportir', 'PT BARU')->where('rows.0.volume_liter', '15.950'));

        // Back to the receipt's values: nothing left to store.
        $this->actingAs($tl)->post(route('operasi.pengusahaan.rekap-penerimaan-bbm.store'), [...$this->period(), 'rows' => [
            ['key' => $key, ...$row, 'transportir' => 'PT BARU'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame([], OperasiRekap::query()->where('jenis', RekapPenerimaanBbmSheet::JENIS)->sole()->overrides);
    }

    public function test_a_tanggal_outside_the_month_is_refused(): void
    {
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);

        $this->actingAs($tl)->post(route('operasi.pengusahaan.rekap-penerimaan-bbm.store'), [...$this->period(), 'rows' => [
            ['key' => 'm-a', ...array_fill_keys(RekapPenerimaanBbmSheet::FIELDS, ''), 'tanggal' => '2026-10-02', 'volume_liter' => '1.000'],
        ]])->assertSessionHasErrors('rows.0.tanggal');
        $this->assertSame(0, OperasiRekap::query()->count());
    }

    public function test_access_follows_the_operasi_pengusahaan_permissions(): void
    {
        $otherUl = ServiceUnit::factory()->create();
        $other = Unit::factory()->forServiceUnit($otherUl)->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::Operator, $this->unit))
            ->get(route('operasi.pengusahaan.rekap-penerimaan-bbm.index', $this->period()))
            ->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $other))
            ->post(route('operasi.pengusahaan.rekap-penerimaan-bbm.store'), [...$this->period(), 'rows' => []])
            ->assertForbidden();
    }

    public function test_the_pdf_prints_the_corrected_rows_on_the_fuel_facility_form(): void
    {
        $receipt = FuelFacilityBbmReceipt::factory()->forUnit($this->unit)->create(['tanggal' => '2026-09-10', 'volume_angkut' => '16.000']);
        OperasiRekap::query()->create(['unit_id' => $this->unit->id, 'jenis' => RekapPenerimaanBbmSheet::JENIS, 'month' => 9, 'year' => 2026, 'overrides' => ['ff-'.$receipt->id => ['volume_liter' => '15.950']]]);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);

        $this->actingAs($tl)->get(route('operasi.pengusahaan.rekap-penerimaan-bbm.pdf', $this->period()))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $layout = $this->actingAs($tl)->get(route('operasi.pengusahaan.rekap-penerimaan-bbm.pdf', [...$this->period(), 'layout' => 1]))->assertOk();
        $text = html_entity_decode(strip_tags((string) $layout->json('html')));
        foreach (['FORMULIR REKAP PENERIMAAN BBM', 'PLTD Wua-Wua', 'PT. ANS JAYA ENERGI', 'DT. 9872 LE', '15.950', 'RISKI'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertStringNotContainsString('16.000', $text);
        $this->assertSame('landscape', $layout->json('orientation'));
    }
}
