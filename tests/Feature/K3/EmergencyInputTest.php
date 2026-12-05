<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\EmergencyEquipment;
use App\Models\EmergencyFacilityCheck;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class EmergencyInputTest extends TestCase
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
            ->get(route('k3.input.emergency.index'))
            ->assertForbidden();
    }

    public function test_tl_sees_a_row_per_equipment_with_computed_readiness(): void
    {
        $unit = Unit::factory()->create();
        $equipment = EmergencyEquipment::factory()->forUnit($unit)->create();
        EmergencyFacilityCheck::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'week' => null,
            'emergency_equipment_id' => $equipment->id, 'jml_total' => 4, 'jml_ready' => 3, 'jml_not_ready' => 1,
        ]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))
            ->get(route('k3.input.emergency.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('k3/input/emergency/index')
                ->where('filters.week', 'bulanan')
                ->has('rows', 1)
                ->where('rows.0.persen_kesiapan', '75%'),
            );
    }

    public function test_saving_stores_monthly_and_weekly_separately(): void
    {
        $unit = Unit::factory()->create();
        $equipment = EmergencyEquipment::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);
        $base = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'rows' => [['equipment_id' => $equipment->id, 'jml_total' => 2, 'jml_ready' => 2, 'jml_not_ready' => 0]]];

        $this->actingAs($user)->post(route('k3.input.emergency.store'), [...$base, 'week' => 'bulanan'])->assertRedirect();
        $this->actingAs($user)->post(route('k3.input.emergency.store'), [...$base, 'week' => '2'])->assertRedirect();

        $this->assertSame(2, EmergencyFacilityCheck::query()->where('unit_id', $unit->id)->count());
        $this->assertDatabaseHas('emergency_facility_checks', ['emergency_equipment_id' => $equipment->id, 'week' => null]);
        $this->assertDatabaseHas('emergency_facility_checks', ['emergency_equipment_id' => $equipment->id, 'week' => 2]);
    }

    public function test_saving_cleared_row_deletes_the_record(): void
    {
        $unit = Unit::factory()->create();
        $equipment = EmergencyEquipment::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        EmergencyFacilityCheck::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'week' => null,
            'emergency_equipment_id' => $equipment->id, 'jml_total' => 5, 'jml_ready' => 5, 'jml_not_ready' => 0,
        ]);
        EmergencyFacilityCheck::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'week' => 2,
            'emergency_equipment_id' => $equipment->id, 'jml_total' => 5, 'jml_ready' => 4, 'jml_not_ready' => 1,
        ]);

        $cleared = ['equipment_id' => $equipment->id, 'jml_total' => 0, 'jml_ready' => 0, 'jml_not_ready' => 0, 'kendala' => '', 'tindak_lanjut' => ''];

        $this->actingAs($user)->post(route('k3.input.emergency.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'week' => 'bulanan', 'rows' => [$cleared],
        ])->assertRedirect();
        $this->actingAs($user)->post(route('k3.input.emergency.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'week' => '2', 'rows' => [$cleared],
        ])->assertRedirect();

        $this->assertDatabaseMissing('emergency_facility_checks', ['emergency_equipment_id' => $equipment->id, 'week' => null]);
        $this->assertDatabaseMissing('emergency_facility_checks', ['emergency_equipment_id' => $equipment->id, 'week' => 2]);
    }

    public function test_hapus_takes_the_equipment_off_the_list_and_keeps_other_periods(): void
    {
        $unit = Unit::factory()->create();
        $removed = EmergencyEquipment::factory()->forUnit($unit)->create();
        $kept = EmergencyEquipment::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $check = fn (int $month, ?int $week): EmergencyFacilityCheck => EmergencyFacilityCheck::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => $month, 'week' => $week,
            'emergency_equipment_id' => $removed->id, 'jml_total' => 2, 'jml_ready' => 2, 'jml_not_ready' => 0,
        ]);
        $july = $check(7, null);
        $week2 = $check(8, 2);
        $check(8, 1);

        $this->actingAs($user)->post(route('k3.input.emergency.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'week' => '1',
            'removed' => [$removed->id],
            'rows' => [['equipment_id' => $kept->id, 'jml_total' => 1, 'jml_ready' => 1, 'jml_not_ready' => 0]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertFalse($removed->fresh()->is_active);
        $this->assertTrue($kept->fresh()->is_active);
        $this->assertNotNull($july->fresh());
        $this->assertNotNull($week2->fresh());
        $this->assertDatabaseMissing('emergency_facility_checks', ['emergency_equipment_id' => $removed->id, 'month' => 8, 'week' => 1]);

        $this->actingAs($user)
            ->get(route('k3.input.emergency.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'week' => '1']))
            ->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.equipment_id', $kept->id));
    }

    public function test_hapus_rejects_equipment_of_another_unit(): void
    {
        $unit = Unit::factory()->create();
        $foreign = EmergencyEquipment::factory()->forUnit(Unit::factory()->create())->create();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))
            ->post(route('k3.input.emergency.store'), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'week' => 'bulanan', 'rows' => [], 'removed' => [$foreign->id],
            ])
            ->assertSessionHasErrors('removed.0');

        $this->assertTrue($foreign->fresh()->is_active);
    }

    public function test_a_user_cannot_save_for_a_foreign_unit(): void
    {
        $ownUnit = Unit::factory()->create();
        $foreignUnit = Unit::factory()->create();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $ownUnit))
            ->post(route('k3.input.emergency.store'), [
                'unit_id' => $foreignUnit->id, 'month' => 8, 'year' => 2026, 'week' => 'bulanan', 'rows' => [],
            ])
            ->assertForbidden();
    }

    public function test_the_table_edits_and_adds_equipment_of_the_list(): void
    {
        $unit = Unit::factory()->create();
        $edited = EmergencyEquipment::factory()->forUnit($unit)->create(['group_name' => 'Pompa', 'name' => 'Fire Pump']);
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $this->actingAs($user)->post(route('k3.input.emergency.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'week' => 'bulanan',
            'rows' => [
                ['equipment_id' => $edited->id, 'group_name' => 'Pompa', 'name' => 'Fire Pump Diesel', 'jml_total' => 1, 'jml_ready' => 1],
                ['equipment_id' => null, 'group_name' => 'Kendaraan', 'name' => 'Ambulance', 'jml_total' => 2, 'jml_ready' => 1, 'jml_not_ready' => 1],
                ['equipment_id' => null, 'group_name' => 'Kendaraan', 'name' => ''],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Fire Pump Diesel', $edited->fresh()->name);
        $new = EmergencyEquipment::query()->where('unit_id', $unit->id)->where('name', 'Ambulance')->firstOrFail();
        $this->assertSame('Kendaraan', $new->group_name);
        $this->assertTrue($new->is_active);
        $this->assertSame(2, EmergencyEquipment::query()->where('unit_id', $unit->id)->count());
        $this->assertSame(2, (int) EmergencyFacilityCheck::query()->where('emergency_equipment_id', $new->id)->whereNull('week')->value('jml_total'));
    }
}
