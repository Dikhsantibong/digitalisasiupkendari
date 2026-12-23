<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * Formulir of UP Kendari (user, 2026-12-24): its permissions, given to the
 * Pegawai UP Kendari role (other roles are not re-synced).
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = collect([PermissionName::UpKendariFormulirView, PermissionName::UpKendariFormulirWrite])
            ->map(fn (PermissionName $permission): int => Permission::query()->firstOrCreate(
                ['name' => $permission->value],
                ['group' => $permission->group(), 'display_name' => $permission->label()],
            )->getKey())
            ->all();

        Role::query()->where('name', RoleName::PegawaiUp->value)->first()?->permissions()->syncWithoutDetaching($ids);
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', [
            PermissionName::UpKendariFormulirView->value,
            PermissionName::UpKendariFormulirWrite->value,
        ])->delete();
    }
};
