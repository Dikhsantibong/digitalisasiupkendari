<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * Input & laporan of the Project Leader (user, 2026-12-24): its permissions,
 * given to the Project Leader role (other roles are not re-synced).
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = collect([PermissionName::ProjectLeaderView, PermissionName::ProjectLeaderWrite])
            ->map(fn (PermissionName $permission): int => Permission::query()->firstOrCreate(
                ['name' => $permission->value],
                ['group' => $permission->group(), 'display_name' => $permission->label()],
            )->getKey())
            ->all();

        Role::query()->where('name', RoleName::ProjectLeaderOperasi->value)->first()?->permissions()->syncWithoutDetaching($ids);
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', [
            PermissionName::ProjectLeaderView->value,
            PermissionName::ProjectLeaderWrite->value,
        ])->delete();
    }
};
