<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Ensure Project Leader (and Super Admin, Koordinator Operasi, TL Operasi,
     * TL Ophar) hold `operator.logsheet.view` without resetting any other role permissions.
     */
    public function up(): void
    {
        $permission = Permission::query()->updateOrCreate(
            ['name' => PermissionName::OperatorLogsheetView->value],
            [
                'group' => PermissionName::OperatorLogsheetView->group(),
                'display_name' => PermissionName::OperatorLogsheetView->label(),
            ],
        );

        Role::query()
            ->whereIn('name', [
                RoleName::SuperAdmin->value,
                RoleName::ProjectLeaderOperasi->value,
                RoleName::KoordinatorOperasi->value,
                RoleName::TeamLeaderOperasi->value,
                RoleName::TeamLeaderOphar->value,
            ])
            ->get()
            ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->getKey()]));
    }

    public function down(): void
    {
        // Keep existing view permissions intact on rollback.
    }
};
