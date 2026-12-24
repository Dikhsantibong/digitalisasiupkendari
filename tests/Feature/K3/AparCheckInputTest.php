<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\FireExtinguisher;
use App\Models\FireExtinguisherCheck;
use App\Models\Unit;
use App\Services\K3\K3InputTables;
use App\Services\K3\PengusahaanProjectPull;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AparCheckInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_a_role_without_k3_permission_is_forbidden(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Operator, Unit::factory()->create()))
            ->get(route('k3.input.apar-check.index'))
            ->assertForbidden();
    }

    public function test_tl_sees_a_row_per_extinguisher(): void
    {
        $unit = Unit::factory()->create();
        FireExtinguisher::factory()->forUnit($unit)->count(3)->create();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))
            ->get(route('k3.input.apar-check.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('k3/input/apar-check/index')
                ->has('rows', 3),
            );
    }

    public function test_saving_upserts_a_check_per_extinguisher(): void
    {
        $unit = Unit::factory()->create();
        $ext = FireExtinguisher::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $this->actingAs($user)->post(route('k3.input.apar-check.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'rows' => [[
                'extinguisher_id' => $ext->id, 'kondisi_tabung' => 'Baik',
                'indikator_tekanan' => 'Hijau', 'exp_date' => '2027-01-31',
            ]],
        ])->assertRedirect();

        $check = FireExtinguisherCheck::query()->where('fire_extinguisher_id', $ext->id)->firstOrFail();
        $this->assertSame('Baik', $check->kondisi_tabung);
        $this->assertSame('2027-01-31', $check->exp_date->toDateString());

        // A second save updates the same row, not a duplicate.
        $this->actingAs($user)->post(route('k3.input.apar-check.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'rows' => [['extinguisher_id' => $ext->id, 'kondisi_tabung' => 'Perlu Isi Ulang']],
        ])->assertRedirect();

        $this->assertSame(1, FireExtinguisherCheck::query()->where('fire_extinguisher_id', $ext->id)->count());
        $this->assertSame('Perlu Isi Ulang', $check->fresh()->kondisi_tabung);
    }

    public function test_saving_cleared_row_deletes_the_record(): void
    {
        $unit = Unit::factory()->create();
        $ext = FireExtinguisher::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        FireExtinguisherCheck::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8,
            'fire_extinguisher_id' => $ext->id, 'kondisi_tabung' => 'Baik',
        ]);

        $this->actingAs($user)->post(route('k3.input.apar-check.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'rows' => [[
                'extinguisher_id' => $ext->id, 'tgl_periksa' => null, 'kondisi_tabung' => null,
                'kondisi_nozzle' => null, 'indikator_tekanan' => null, 'kondisi_pin_segel' => null,
                'exp_date' => null, 'keterangan' => '',
            ]],
        ])->assertRedirect();

        $this->assertDatabaseMissing('fire_extinguisher_checks', ['fire_extinguisher_id' => $ext->id]);
    }

    public function test_the_jenis_column_shows_and_edits_the_master(): void
    {
        $unit = Unit::factory()->create();
        $ext = FireExtinguisher::factory()->forUnit($unit)->create(['rfid' => 'A-01', 'location' => 'CCR', 'jenis' => 'CO2']);
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $this->actingAs($user)
            ->get(route('k3.input.apar-check.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.jenis', 'CO2')
                ->where('rows.0.label', 'A-01 · CCR')
                ->where('options.jenis', fn ($jenis): bool => in_array('Foam', $jenis->all(), true) && in_array('CO2', $jenis->all(), true)),
            );

        $this->actingAs($user)->post(route('k3.input.apar-check.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'rows' => [['extinguisher_id' => $ext->id, 'jenis' => 'Foam']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Foam', $ext->fresh()->jenis);
        // Only the jenis changed: no empty check row is stored.
        $this->assertSame(0, FireExtinguisherCheck::query()->count());

        // Rows sent without the jenis key (older page) keep the master's jenis.
        $this->actingAs($user)->post(route('k3.input.apar-check.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'rows' => [['extinguisher_id' => $ext->id, 'kondisi_tabung' => 'Baik']],
        ])->assertRedirect();
        $this->assertSame('Foam', $ext->fresh()->jenis);
    }

    public function test_the_merek_is_filled_in_the_table_and_follows_to_the_print(): void
    {
        $unit = Unit::factory()->create();
        $ext = FireExtinguisher::factory()->forUnit($unit)->create(['rfid' => 'A-01', 'location' => 'CCR', 'merk' => 'Yamato', 'jenis' => 'CO2', 'sort_order' => 1]);
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $save = fn (array $rows) => $this->actingAs($user)->post(route('k3.input.apar-check.store'), [...$period, 'rows' => $rows]);

        $this->actingAs($user)->get(route('k3.input.apar-check.index', $period))
            ->assertInertia(fn ($page) => $page->where('rows.0.merk', 'Yamato'));

        // The tube's merek is changed, and a new tube comes with its own.
        $save([
            ['extinguisher_id' => $ext->id, 'merk' => ' Servvo '],
            ['extinguisher_id' => null, 'rfid' => 'A-02', 'location' => 'Workshop', 'merk' => 'Fire Venom', 'jenis' => 'Powder'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Servvo', $ext->fresh()->merk);
        $this->assertSame('CO2', $ext->fresh()->jenis);
        $this->assertSame('Fire Venom', FireExtinguisher::query()->where('rfid', 'A-02')->value('merk'));
        $this->assertSame(0, FireExtinguisherCheck::query()->count());

        $table = app(K3InputTables::class)->tables('apar-checks', $unit, 8, 2026);
        $this->assertStringContainsString('Merek', json_encode($table));
        $this->assertStringContainsString('Fire Venom', json_encode($table));

        // A page opened before this column keeps the merek; an emptied cell clears it.
        $save([['extinguisher_id' => $ext->id, 'kondisi_tabung' => 'Baik']])->assertSessionHasNoErrors();
        $this->assertSame('Servvo', $ext->fresh()->merk);
        $save([['extinguisher_id' => $ext->id, 'merk' => str_repeat('a', 101)]])->assertSessionHasErrors('rows.0.merk');
        $save([['extinguisher_id' => $ext->id, 'merk' => null]])->assertSessionHasNoErrors();
        $this->assertNull($ext->fresh()->merk);
    }

    public function test_the_berat_is_filled_in_the_table_and_follows_to_the_print_and_pengusahaan(): void
    {
        $unit = Unit::factory()->create();
        $ext = FireExtinguisher::factory()->forUnit($unit)->create(['rfid' => 'A-01', 'location' => 'CCR', 'merk' => 'Yamato', 'jenis' => 'CO2', 'berat_kg' => 6, 'sort_order' => 1]);
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $save = fn (array $rows) => $this->actingAs($user)->post(route('k3.input.apar-check.store'), [...$period, 'rows' => $rows]);

        // The berat already in the list is shown as typed, without ".00".
        $this->actingAs($user)->get(route('k3.input.apar-check.index', $period))
            ->assertInertia(fn ($page) => $page->where('rows.0.berat_kg', '6'));

        $save([
            ['extinguisher_id' => $ext->id, 'berat_kg' => '3.5'],
            ['extinguisher_id' => null, 'rfid' => 'A-02', 'location' => 'Workshop', 'jenis' => 'Powder', 'berat_kg' => '9'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(3.5, (float) $ext->fresh()->berat_kg);
        $this->assertSame(['Yamato', 'CO2'], [$ext->fresh()->merk, $ext->fresh()->jenis]);
        $this->assertSame(9.0, (float) FireExtinguisher::query()->where('rfid', 'A-02')->sole()->berat_kg);
        $this->assertSame(0, FireExtinguisherCheck::query()->count());

        // The PDF / Excel / Laporan K3 table carries the same figure.
        $this->assertStringContainsString('3.5', json_encode(app(K3InputTables::class)->tables('apar-checks', $unit, 8, 2026)));

        // A page opened before this column keeps the berat; an emptied cell clears it.
        $save([['extinguisher_id' => $ext->id, 'kondisi_tabung' => 'Baik']])->assertSessionHasNoErrors();
        $this->assertSame(3.5, (float) $ext->fresh()->berat_kg);
        // Once the month has a check, the Pengusahaan sheet is filled with the berat too.
        $this->assertSame([3.5, 9.0], array_column(app(PengusahaanProjectPull::class)->for('apar-apab', $unit, 2026, 8)['items'], 'berat_kg'));
        foreach (['enam', '-1', '10000'] as $invalid) {
            $save([['extinguisher_id' => $ext->id, 'berat_kg' => $invalid]])->assertSessionHasErrors('rows.0.berat_kg');
        }
        $save([['extinguisher_id' => $ext->id, 'berat_kg' => null]])->assertSessionHasNoErrors();
        $this->assertNull($ext->fresh()->berat_kg);
    }

    public function test_hapus_takes_the_extinguisher_off_the_list_and_keeps_past_months(): void
    {
        $unit = Unit::factory()->create();
        $removed = FireExtinguisher::factory()->forUnit($unit)->create();
        $kept = FireExtinguisher::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $check = fn (FireExtinguisher $ext, int $month): FireExtinguisherCheck => FireExtinguisherCheck::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => $month, 'fire_extinguisher_id' => $ext->id, 'kondisi_tabung' => 'Baik',
        ]);
        $july = $check($removed, 7);
        $check($removed, 8);

        $this->actingAs($user)->post(route('k3.input.apar-check.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'removed' => [$removed->id],
            'rows' => [['extinguisher_id' => $kept->id, 'kondisi_tabung' => 'Baik']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertFalse($removed->fresh()->is_active);
        $this->assertTrue($kept->fresh()->is_active);
        $this->assertNotNull($july->fresh());
        $this->assertSame(0, FireExtinguisherCheck::query()->where('fire_extinguisher_id', $removed->id)->where('month', 8)->count());

        $this->actingAs($user)
            ->get(route('k3.input.apar-check.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.extinguisher_id', $kept->id));
    }

    public function test_hapus_rejects_an_extinguisher_of_another_unit(): void
    {
        $unit = Unit::factory()->create();
        $foreign = FireExtinguisher::factory()->forUnit(Unit::factory()->create())->create();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))
            ->post(route('k3.input.apar-check.store'), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'rows' => [], 'removed' => [$foreign->id],
            ])
            ->assertSessionHasErrors('removed.0');

        $this->assertTrue($foreign->fresh()->is_active);
    }

    public function test_a_user_cannot_save_for_a_foreign_unit(): void
    {
        $ownUnit = Unit::factory()->create();
        $foreignUnit = Unit::factory()->create();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $ownUnit))
            ->post(route('k3.input.apar-check.store'), [
                'unit_id' => $foreignUnit->id, 'month' => 8, 'year' => 2026, 'rows' => [],
            ])
            ->assertForbidden();
    }

    public function test_the_table_edits_adds_and_removes_tubes_of_the_list(): void
    {
        $unit = Unit::factory()->create();
        $edited = FireExtinguisher::factory()->forUnit($unit)->create(['rfid' => 'A-01', 'location' => 'Lama']);
        $removed = FireExtinguisher::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $this->actingAs($user)->post(route('k3.input.apar-check.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'removed' => [$removed->id],
            'rows' => [
                ['extinguisher_id' => $edited->id, 'rfid' => 'A-01', 'location' => 'Ruang Kontrol', 'jenis' => 'CO2'],
                ['extinguisher_id' => null, 'rfid' => 'A-99', 'location' => 'Gudang Baru', 'jenis' => 'Powder', 'kondisi_tabung' => 'Baik'],
                ['extinguisher_id' => null, 'rfid' => '', 'location' => ''],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Ruang Kontrol', $edited->fresh()->location);
        $this->assertSame('CO2', $edited->fresh()->jenis);
        $this->assertFalse($removed->fresh()->is_active);

        $new = FireExtinguisher::query()->where('unit_id', $unit->id)->where('rfid', 'A-99')->firstOrFail();
        $this->assertTrue($new->is_active);
        $this->assertSame('Gudang Baru', $new->location);
        $this->assertSame('Baik', FireExtinguisherCheck::query()->where('fire_extinguisher_id', $new->id)->value('kondisi_tabung'));
        $this->assertSame(3, FireExtinguisher::query()->where('unit_id', $unit->id)->count());

        $this->actingAs($user)
            ->get(route('k3.input.apar-check.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->has('rows', 2)->where('rows.1.rfid', 'A-99')->where('rows.1.location', 'Gudang Baru'));
    }
}
