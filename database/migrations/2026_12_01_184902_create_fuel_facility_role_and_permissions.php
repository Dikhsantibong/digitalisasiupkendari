<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Bagian Fuel Facility (user, 2026-12-02): its permissions, the Koordinator
     * Fuel Facility role with its defaults, and the Fuel Facility menus for the
     * Project Leader & Akun Unit (who hold every module of their unit). Other
     * roles are not re-synced.
     */
    public function up(): void
    {
        $ids = collect([PermissionName::FuelFacilityInputView, PermissionName::FuelFacilityInputWrite])
            ->map(fn (PermissionName $permission): int => $this->permission($permission))
            ->all();

        $role = Role::query()->updateOrCreate(
            ['name' => RoleName::KoordinatorFuelFacility->value],
            [
                'display_name' => RoleName::KoordinatorFuelFacility->label(),
                'scope' => RoleName::KoordinatorFuelFacility->scope(),
                'description' => RoleName::KoordinatorFuelFacility->description(),
                'is_system' => true,
            ],
        );

        $role->permissions()->syncWithoutDetaching(
            collect(RoleName::KoordinatorFuelFacility->defaultPermissions())
                ->map(fn (PermissionName $permission): int => $this->permission($permission))
                ->all(),
        );

        Role::query()
            ->whereIn('name', [RoleName::ProjectLeaderOperasi->value, RoleName::AkunUnit->value])
            ->get()
            ->each(fn (Role $other) => $other->permissions()->syncWithoutDetaching($ids));
    }

    public function down(): void
    {
        Role::query()->where('name', RoleName::KoordinatorFuelFacility->value)->delete();
        Permission::query()->whereIn('name', [
            PermissionName::FuelFacilityInputView->value,
            PermissionName::FuelFacilityInputWrite->value,
        ])->delete();
    }

    private function permission(PermissionName $permission): int
    {
        return Permission::query()->firstOrCreate(
            ['name' => $permission->value],
            ['group' => $permission->group(), 'display_name' => $permission->label()],
        )->getKey();
    }
};
