<?php

namespace Tests\Feature\Operasi;

use App\Enums\JamMesinJenis;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Machine;
use App\Models\OperasiJamMesin;
use App\Models\OperasiRekap;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operasi\FjkSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * FJK — Realisasi Jam Kerja Bulanan Mesin (user, 2026-12-22): JK from the Jam
 * Operasi, JSMO / JSI / JSB computed with the TO / SO / MO resets.
 */
class FjkTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $mak1;

    private User $tl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $this->unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $this->mak1 = Machine::factory()->forUnit($this->unit)->create(['name' => 'MIRRLEES #1', 'merk' => 'Mirrlees', 'type' => 'ESL 16 MK 2', 'is_active' => true]);
        $this->tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
    }

    /**
     * Jam operasi of mak1 in a month: `$hours` on the 1st.
     */
    private function jamOperasi(int $month, float $hours, int $year = 2026): void
    {
        $this->actingAs($this->tl)->post(route('operasi.pengusahaan.jam-operasi.store'), ['unit_id' => $this->unit->id, 'month' => $month, 'year' => $year, 'readings' => [$this->mak1->id => ['1' => $hours]]])
            ->assertSessionHasNoErrors();
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function save(int $month, array $fields, int $year = 2026): void
    {
        $this->actingAs($this->tl)->post(route('operasi.pengusahaan.fjk.store'), ['unit_id' => $this->unit->id, 'month' => $month, 'year' => $year, 'machines' => [$this->mak1->id => $fields]])
            ->assertSessionHasNoErrors();
    }

    /**
     * @return array<string, mixed>
     */
    private function column(int $month, int $year = 2026): array
    {
        $column = null;
        $this->actingAs($this->tl)->get(route('operasi.pengusahaan.fjk.index', ['unit_id' => $this->unit->id, 'month' => $month, 'year' => $year]))
            ->assertOk()
            ->assertInertia(function ($page) use (&$column): void {
                $page->component('pengusahaan/operasi/fjk/index')->where('can_write', true)->has('columns', 1);
                $column = $page->toArray()['props']['columns'][0];
            });

        return $column;
    }

    public function test_jk_comes_from_the_jam_operasi_and_the_counters_reset_after_an_overhaul(): void
    {
        $this->jamOperasi(1, 10);
        $this->jamOperasi(2, 20);
        $this->jamOperasi(3, 15);
        $this->save(3, ['no_sektor' => '20', 'no_sentral' => '1', 'jsmo_awal' => 1000, 'jsi_awal' => 300, 'jsb_awal' => 5000, 'mo_bulan' => '2026-02', 'mo_jsmo' => 1030, 'to_bulan' => '2025-04', 'to_jsmo' => 900, 'jk' => [1 => 10, 2 => 20, 3 => 15]]);

        $column = $this->column(3);
        $this->assertEquals([1 => 10, 2 => 20, 3 => 15], $column['jk']);
        // JSMO from 0 again in the month after the MO (Februari).
        $this->assertEquals([1 => 1010, 2 => 1030, 3 => 15], $column['jsmo']);
        $this->assertEquals(['jsmo' => 15, 'jsi' => 15, 'jsb' => 5045], $column['closing']);
        $this->assertEquals(15, $column['jk_rata']);
        $this->assertSame(['20', '1'], [$column['no_sektor'], $column['no_sentral']]);
        // An event of another year (TO April 2025) does not reset this year.
        $this->assertSame('2025-04', $column['events']['to']['bulan']);
        // Matching JK is not stored as a correction.
        $this->assertArrayNotHasKey('jk', OperasiRekap::query()->where('jenis', FjkSheet::JENIS)->sole()->overrides[$this->mak1->id]);
        $this->assertSame('Apr-25', FjkSheet::monthYear('2025-04'));
    }

    public function test_a_corrected_jk_is_stored_apart_and_the_jam_operasi_never_changes(): void
    {
        $this->jamOperasi(1, 10);
        $this->jamOperasi(2, 20);
        $before = OperasiJamMesin::query()->where('jenis', JamMesinJenis::Operasi)->orderBy('month')->get()->map->getAttributes()->all();

        $this->save(2, ['jk' => [1 => 12.5, 2 => 20]]);
        // Saving an earlier month keeps the corrections of the later months.
        $this->save(1, ['jk' => [1 => 12.5]]);
        $this->save(2, ['jk' => [1 => 12.5, 2 => 21]]);
        $this->save(1, ['jk' => [1 => 12.5]]);

        $this->assertEquals([1 => 12.5, 2 => 21], OperasiRekap::query()->where('jenis', FjkSheet::JENIS)->sole()->overrides[$this->mak1->id]['jk']);
        $this->assertSame($before, OperasiJamMesin::query()->where('jenis', JamMesinJenis::Operasi)->orderBy('month')->get()->map->getAttributes()->all());

        $column = $this->column(2);
        $this->assertEquals([1 => 12.5, 2 => 21], $column['jk']);
        $this->assertEquals([1 => 10, 2 => 20], $column['jk_source']);
    }

    public function test_the_openings_carry_the_previous_year_closing(): void
    {
        $this->jamOperasi(12, 20, 2025);
        $this->save(12, ['jsmo_awal' => 100, 'jsi_awal' => 50, 'jsb_awal' => 900], 2025);

        $column = $this->column(1, 2026);
        $this->assertEquals(['jsmo_awal' => 120, 'jsi_awal' => 70, 'jsb_awal' => 920], $column['openings']);
        $this->assertSame(['jsmo_awal' => true, 'jsi_awal' => true, 'jsb_awal' => true], $column['carried']);

        // A typed opening wins.
        $this->save(1, ['jsmo_awal' => 0]);
        $this->assertEquals(0, $this->column(1, 2026)['openings']['jsmo_awal']);
    }

    public function test_operators_holding_the_operasi_input_permission_cannot_open_fjk(): void
    {
        // As in production (migration 2026_10_24_083235): the Operator role holds operasi.pengusahaan.input.
        $permission = Permission::query()->firstOrCreate(
            ['name' => PermissionName::OperasiPengusahaanInput->value],
            ['group' => PermissionName::OperasiPengusahaanInput->group(), 'display_name' => PermissionName::OperasiPengusahaanInput->label()],
        );
        Role::query()->where('name', RoleName::Operator->value)->first()->permissions()->syncWithoutDetaching([$permission->getKey()]);
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->assertTrue($operator->hasPermissionTo(PermissionName::OperasiPengusahaanInput));

        $this->actingAs($operator)
            ->get(route('operasi.pengusahaan.fjk.index', ['unit_id' => $this->unit->id]))
            ->assertForbidden();
        $this->actingAs($operator)
            ->post(route('operasi.pengusahaan.fjk.store'), ['unit_id' => $this->unit->id, 'month' => 1, 'year' => 2026, 'machines' => []])
            ->assertForbidden();
    }

    public function test_access_and_the_pdf(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Operator, $this->unit))
            ->get(route('operasi.pengusahaan.fjk.index', ['unit_id' => $this->unit->id]))
            ->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create(['is_active' => true])))
            ->post(route('operasi.pengusahaan.fjk.store'), ['unit_id' => $this->unit->id, 'month' => 1, 'year' => 2026, 'machines' => []])
            ->assertForbidden();

        $this->jamOperasi(1, 10);
        $this->save(1, ['no_sektor' => '20', 'jsmo_awal' => 10982.55, 'mo_bulan' => '2017-07', 'mo_jsmo' => 27992.34]);
        $query = ['unit_id' => $this->unit->id, 'month' => 1, 'year' => 2026];

        $this->actingAs($this->tl)->get(route('operasi.pengusahaan.fjk.pdf', $query))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $layout = $this->actingAs($this->tl)->get(route('operasi.pengusahaan.fjk.pdf', [...$query, 'layout' => 1]))->assertOk();
        $text = html_entity_decode(strip_tags((string) $layout->json('html')));
        foreach (['REALISASI JAM KERJA BULANAN MESIN PEMBANGKIT', 'BULAN JANUARI 2026', 'MIRRLEES', 'ESL 16 MK 2', '10.982,55', '10.992,55', 'Jul-17', '27.992,34', 'JAM SEJAK MESIN BEROPERASI'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertSame('landscape', $layout->json('orientation'));
    }
}
