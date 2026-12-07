<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Sync all catalogue permissions onto the Super Admin role without touching
     * any other role's customized permissions, so Role & Akses reflects every
     * permission added by earlier migrations (including fuel_facility.*).
     */
    public function up(): void
    {
        foreach (PermissionName::cases() as $permission) {
            Permission::query()->firstOrCreate(
                ['name' => $permission->value],
                [
                    'group' => $permission->group(),
                    'display_name' => $permission->label(),
                ],
            );
        }

        $superAdmin = Role::query()->where('name', RoleName::SuperAdmin->value)->first();

        if ($superAdmin !== null) {
            $superAdmin->permissions()->syncWithoutDetaching(
                Permission::query()->pluck('id')->all(),
            );
        }
    }

    public function down(): void
    {
        // Intentionally left empty: non-destructive permission sync.
    }
};
