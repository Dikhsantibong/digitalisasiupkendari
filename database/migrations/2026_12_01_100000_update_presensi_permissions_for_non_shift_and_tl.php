<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Grant `operator.presensi` to all non-shift unit roles (Project Leader,
     * Koordinator/Office/PIC PdM, and Staf) and explicitly detach it from all
     * Team Leader roles without re-syncing other Role & Akses customizations.
     */
    public function up(): void
    {
        $permission = Permission::query()->updateOrCreate(
            ['name' => PermissionName::OperatorPresensi->value],
            [
                'group' => PermissionName::OperatorPresensi->group(),
                'display_name' => PermissionName::OperatorPresensi->label(),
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
                RoleName::StafOperasi->value,
                RoleName::StafPemeliharaan->value,
                RoleName::StafK3->value,
            ])
            ->get()
            ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->getKey()]));

        Role::query()
            ->whereIn('name', array_map(fn (RoleName $role): string => $role->value, RoleName::teamLeaders()))
            ->get()
            ->each(fn (Role $role) => $role->permissions()->detach([$permission->getKey()]));
    }

    public function down(): void
    {
        $permissionId = Permission::query()
            ->where('name', PermissionName::OperatorPresensi->value)
            ->value('id');

        if ($permissionId === null) {
            return;
        }

        Role::query()
            ->whereIn('name', [
                RoleName::KoordinatorOperasi->value,
                RoleName::KoordinatorPemeliharaan->value,
                RoleName::KoordinatorK3->value,
                RoleName::KoordinatorLogistik->value,
                RoleName::KoordinatorPdm->value,
                RoleName::StafOperasi->value,
                RoleName::StafPemeliharaan->value,
                RoleName::StafK3->value,
            ])
            ->get()
            ->each(fn (Role $role) => $role->permissions()->detach([$permissionId]));
    }
};
