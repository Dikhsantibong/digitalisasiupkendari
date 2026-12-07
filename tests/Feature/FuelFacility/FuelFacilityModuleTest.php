<?php

namespace Tests\Feature\FuelFacility;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\RoleScope;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Bagian Fuel Facility (user, 2026-12-02): its own role and the Jadwal &
 * Input Project menus; the pages behind them follow later.
 */
class FuelFacilityModuleTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Poasia']);
    }

    public function test_the_koordinator_fuel_facility_opens_the_jadwal_and_input_hubs_of_its_unit(): void
    {
        $other = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Wua-Wua']);
        $koordinator = $this->userWithRole(RoleName::KoordinatorFuelFacility, $this->unit);

        foreach (['fuel-facility.jadwal.index' => 'fuel-facility/jadwal/index', 'fuel-facility.input.index' => 'fuel-facility/input/index'] as $route => $component) {
            $this->actingAs($koordinator)
                ->get(route($route, ['unit_id' => $other->id, 'month' => 12, 'year' => 2026]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component($component)
                    // Another unit falls back to the account's own unit.
                    ->where('filters.unit_id', $this->unit->id)
                    ->where('filters.month', 12)
                    ->has('options.units', 1)
                    ->where('can_write', true));
        }
    }

    public function test_roles_without_the_fuel_facility_menus_are_refused(): void
    {
        foreach ([RoleName::Operator, RoleName::KoordinatorLogistik, RoleName::KoordinatorOperasi] as $role) {
            $user = $this->userWithRole($role, $this->unit);
            $this->actingAs($user)->get(route('fuel-facility.jadwal.index'))->assertForbidden();
            $this->actingAs($user)->get(route('fuel-facility.input.index'))->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->get(route('fuel-facility.jadwal.index'))->assertRedirect(route('login'));
    }

    public function test_the_project_leader_and_akun_unit_also_hold_the_fuel_facility_menus(): void
    {
        foreach ([RoleName::ProjectLeaderOperasi, RoleName::AkunUnit] as $role) {
            $user = $this->userWithRole($role, $this->unit);
            $this->assertTrue($user->hasPermissionTo(PermissionName::FuelFacilityInputWrite), $role->value);
            $this->actingAs($user)->get(route('fuel-facility.input.index'))->assertOk();
        }

        $this->assertSame(RoleScope::Unit, RoleName::KoordinatorFuelFacility->scope());
        $this->assertSame('Koordinator Fuel Facility', RoleName::KoordinatorFuelFacility->label());
    }

    public function test_the_migration_adds_the_role_and_grants_without_resyncing_other_roles(): void
    {
        // An existing database: no Fuel Facility yet, and a Project Leader customised in Role & Akses.
        Role::query()->where('name', RoleName::KoordinatorFuelFacility->value)->delete();
        Permission::query()->where('name', 'like', 'fuel_facility.%')->delete();
        $pl = Role::query()->where('name', RoleName::ProjectLeaderOperasi->value)->sole();
        $custom = Permission::query()->where('name', 'operasi.laporan.view')->sole();
        $pl->permissions()->detach($custom->id);

        $migration = require database_path('migrations/2026_12_01_184902_create_fuel_facility_role_and_permissions.php');
        $migration->up();
        $migration->up(); // safe to run again

        $role = Role::query()->where('name', RoleName::KoordinatorFuelFacility->value)->sole();
        $this->assertTrue($role->is_system);
        $this->assertTrue($role->permissions()->where('name', 'fuel_facility.input.write')->exists());
        $this->assertTrue($pl->permissions()->where('name', 'fuel_facility.input.view')->exists());
        $this->assertFalse($pl->permissions()->whereKey($custom->id)->exists(), 'Other permissions of the role are not re-synced.');
        $this->assertTrue(Role::query()->where('name', RoleName::AkunUnit->value)->sole()->permissions()->where('name', 'fuel_facility.input.write')->exists());
        $this->assertSame('Fuel Facility', Permission::query()->where('name', 'fuel_facility.input.view')->sole()->group->label());
    }

    public function test_super_admin_opens_fuel_facility_and_penerimaan_bbm_even_when_pivot_lacks_permissions(): void
    {
        $superAdminRole = Role::query()->where('name', RoleName::SuperAdmin->value)->sole();
        $fuelPermissionIds = Permission::query()
            ->whereIn('name', [
                PermissionName::FuelFacilityInputView->value,
                PermissionName::FuelFacilityInputWrite->value,
            ])
            ->pluck('id')
            ->all();
        $superAdminRole->permissions()->detach($fuelPermissionIds);

        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $superAdmin->forgetAccessCache();

        foreach ([
            'fuel-facility.jadwal.index' => 'fuel-facility/jadwal/index',
            'fuel-facility.input.index' => 'fuel-facility/input/index',
        ] as $route => $component) {
            $this->actingAs($superAdmin)
                ->get(route($route, ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component($component)
                    ->where('can_write', true));
        }

        $this->actingAs($superAdmin)
            ->get(route('fuel-facility.input.penerimaan-bbm.index', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('fuel-facility/input/penerimaan-bbm/index')
                ->where('can_write', true));

        $this->actingAs($superAdmin)
            ->get(route('fuel-facility.input.penerimaan-bbm.rekap-pdf', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk();
    }

    public function test_sync_super_admin_permissions_migration_attaches_missing_permissions_without_touching_other_roles(): void
    {
        $superAdminRole = Role::query()->where('name', RoleName::SuperAdmin->value)->sole();
        $fuelPermissionIds = Permission::query()
            ->whereIn('name', [
                PermissionName::FuelFacilityInputView->value,
                PermissionName::FuelFacilityInputWrite->value,
            ])
            ->pluck('id')
            ->all();
        $superAdminRole->permissions()->detach($fuelPermissionIds);

        $pl = Role::query()->where('name', RoleName::ProjectLeaderOperasi->value)->sole();
        $custom = Permission::query()->where('name', 'operasi.laporan.view')->sole();
        $pl->permissions()->detach($custom->id);

        $migration = require database_path('migrations/2026_12_07_120000_sync_super_admin_permissions.php');
        $migration->up();
        $migration->up(); // safe to run again

        $this->assertSame(
            Permission::query()->count(),
            $superAdminRole->permissions()->count(),
        );
        $this->assertTrue($superAdminRole->permissions()->where('name', 'fuel_facility.input.view')->exists());
        $this->assertTrue($superAdminRole->permissions()->where('name', 'fuel_facility.input.write')->exists());
        $this->assertFalse($pl->permissions()->whereKey($custom->id)->exists(), 'Other roles are not touched.');
    }
}
