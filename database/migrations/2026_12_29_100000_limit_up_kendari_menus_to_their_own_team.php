<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;

/**
 * User (2026-12-29): the menu Tim CBM PDM of UP Kendari is only for the roles of
 * that team, and the Project Koordinator opens only the menu Koordinator
 * Project. Until now every role of UP Kendari held the four CBM/PDM menus.
 * Everybody keeps their own Absensi; no account or record changes.
 */
return new class extends Migration
{
    private const TEAM = [RoleName::KoordinatorCbmPdmUp, RoleName::OfficerCbmPdmUp];

    private const FORMER = [RoleName::PegawaiUp, RoleName::ProjectKoordinatorUp, RoleName::AdminProjectUp];

    private const PERMISSIONS = [
        PermissionName::UpKendariJadwalView,
        PermissionName::UpKendariJadwalWrite,
        PermissionName::UpKendariFormulirView,
        PermissionName::UpKendariFormulirWrite,
        PermissionName::UpKendariProjectView,
        PermissionName::UpKendariProjectWrite,
        PermissionName::UpKendariLaporanView,
        PermissionName::UpKendariLaporanWrite,
    ];

    public function up(): void
    {
        $menus = $this->ids(self::PERMISSIONS);

        Role::query()
            ->whereNotIn('name', array_column([...self::TEAM, RoleName::SuperAdmin], 'value'))
            ->each(fn (Role $role): int => $role->permissions()->detach($menus));

        Role::query()->where('name', RoleName::ProjectKoordinatorUp->value)->first()
            ?->permissions()->sync($this->ids(RoleName::ProjectKoordinatorUp->defaultPermissions()));

        foreach (self::FORMER as $role) {
            Role::query()->where('name', $role->value)->update(['description' => $role->description()]);
        }
    }

    public function down(): void
    {
        $menus = $this->ids(self::PERMISSIONS);

        Role::query()->whereIn('name', array_column(self::FORMER, 'value'))
            ->each(fn (Role $role): array => $role->permissions()->syncWithoutDetaching($menus));
    }

    /**
     * @param  list<PermissionName>  $permissions
     * @return Collection<int, int>
     */
    private function ids(array $permissions): Collection
    {
        return Permission::query()->whereIn('name', array_column($permissions, 'value'))->pluck('id');
    }
};
