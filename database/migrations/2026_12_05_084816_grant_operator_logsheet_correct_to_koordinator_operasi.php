<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Opening a late / locked logsheet hour (user, 2026-12-05): Super Admin, TL
     * Operasi and now also Koordinator Operasi hold `operator.logsheet.correct`
     * (TL Ophar & Project Leader kept). Granted without re-syncing what Role &
     * Akses changed.
     */
    public function up(): void
    {
        $permission = Permission::query()->updateOrCreate(
            ['name' => PermissionName::OperatorLogsheetCorrect->value],
            [
                'group' => PermissionName::OperatorLogsheetCorrect->group(),
                'display_name' => PermissionName::OperatorLogsheetCorrect->label(),
            ],
        );

        Role::query()
            ->whereIn('name', [
                RoleName::SuperAdmin->value,
                RoleName::TeamLeaderOperasi->value,
                RoleName::KoordinatorOperasi->value,
            ])
            ->get()
            ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->getKey()]));
    }

    public function down(): void
    {
        $permission = Permission::query()->where('name', PermissionName::OperatorLogsheetCorrect->value)->first();

        Role::query()->where('name', RoleName::KoordinatorOperasi->value)->get()
            ->each(fn (Role $role) => $permission === null ? null : $role->permissions()->detach($permission->getKey()));
    }
};
