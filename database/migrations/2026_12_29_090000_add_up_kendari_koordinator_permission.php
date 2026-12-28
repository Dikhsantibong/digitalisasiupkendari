<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * Menu Koordinator Project of UP Kendari (user, 2026-12-29): its permission, for
 * the role Project Koordinator only. What Role & Akses holds stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::query()->firstOrCreate(
            ['name' => PermissionName::UpKendariKoordinatorView->value],
            ['group' => PermissionName::UpKendariKoordinatorView->group(), 'display_name' => PermissionName::UpKendariKoordinatorView->label()],
        );

        Role::query()->where('name', RoleName::ProjectKoordinatorUp->value)->first()?->permissions()->syncWithoutDetaching([$permission->getKey()]);
    }

    public function down(): void
    {
        Permission::query()->where('name', PermissionName::UpKendariKoordinatorView->value)->delete();
    }
};
