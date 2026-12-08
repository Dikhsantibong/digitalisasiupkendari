<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Opens Laporan Kegiatan Pemeliharaan (Input Pemeliharaan) to Koordinator
     * PdM via `har.lapangan.laporan_kegiatan` so PdM and Pemeliharaan share the
     * same activity entries without opening Laporan Pengusahaan.
     */
    public function up(): void
    {
        $permission = Permission::query()->updateOrCreate(
            ['name' => PermissionName::HarLapanganLaporanKegiatan->value],
            [
                'group' => PermissionName::HarLapanganLaporanKegiatan->group(),
                'display_name' => PermissionName::HarLapanganLaporanKegiatan->label(),
            ],
        );

        Role::query()
            ->whereIn('name', [
                RoleName::SuperAdmin->value,
                RoleName::KoordinatorPdm->value,
            ])
            ->get()
            ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$permission->getKey()]));
    }

    public function down(): void
    {
        $permissionId = Permission::query()
            ->where('name', PermissionName::HarLapanganLaporanKegiatan->value)
            ->value('id');

        if ($permissionId !== null) {
            Role::query()
                ->where('name', RoleName::KoordinatorPdm->value)
                ->first()
                ?->permissions()
                ->detach($permissionId);
        }
    }
};
