<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Grants `monitoring.view` to Project Leader, Koordinator bidang and
     * Team Leader bidang without overwriting any custom Role & Akses setup.
     */
    public function up(): void
    {
        $permission = Permission::query()->updateOrCreate(
            ['name' => PermissionName::MonitoringView->value],
            [
                'group' => PermissionName::MonitoringView->group(),
                'display_name' => PermissionName::MonitoringView->label(),
            ],
        );

        Role::query()
            ->whereIn('name', [
                RoleName::ProjectLeaderOperasi->value,
                RoleName::KoordinatorOperasi->value,
                RoleName::KoordinatorPemeliharaan->value,
                RoleName::KoordinatorK3->value,
                RoleName::KoordinatorLogistik->value,
                RoleName::KoordinatorPdm->value,
                RoleName::KoordinatorFuelFacility->value,
                RoleName::TeamLeaderOperasi->value,
                RoleName::TeamLeaderPemeliharaan->value,
                RoleName::TeamLeaderK3->value,
                RoleName::TeamLeaderOphar->value,
            ])
            ->get()
            ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->getKey()]));
    }

    public function down(): void
    {
        $permission = Permission::query()->where('name', PermissionName::MonitoringView->value)->first();

        if ($permission === null) {
            return;
        }

        Role::query()
            ->whereIn('name', [
                RoleName::ProjectLeaderOperasi->value,
                RoleName::KoordinatorOperasi->value,
                RoleName::KoordinatorPemeliharaan->value,
                RoleName::KoordinatorK3->value,
                RoleName::KoordinatorLogistik->value,
                RoleName::KoordinatorPdm->value,
                RoleName::KoordinatorFuelFacility->value,
                RoleName::TeamLeaderOperasi->value,
                RoleName::TeamLeaderPemeliharaan->value,
                RoleName::TeamLeaderK3->value,
                RoleName::TeamLeaderOphar->value,
            ])
            ->get()
            ->each(fn (Role $role) => $role->permissions()->detach($permission->getKey()));
    }
};
