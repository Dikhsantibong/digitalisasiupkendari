<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * Laporan Kegiatan Pemeliharaan belongs to Pemeliharaan only (user,
 * 2026-12-11): Koordinator PdM loses `har.lapangan.laporan_kegiatan` (granted
 * on 2026-12-08) and fills its own Laporan Kegiatan PdM instead. Entries saved
 * earlier stay in the Pemeliharaan report.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permissionId = Permission::query()->where('name', PermissionName::HarLapanganLaporanKegiatan->value)->value('id');

        if ($permissionId !== null) {
            Role::query()->where('name', RoleName::KoordinatorPdm->value)->first()?->permissions()->detach($permissionId);
        }
    }

    public function down(): void
    {
        $permissionId = Permission::query()->where('name', PermissionName::HarLapanganLaporanKegiatan->value)->value('id');

        if ($permissionId !== null) {
            Role::query()->where('name', RoleName::KoordinatorPdm->value)->first()?->permissions()->syncWithoutDetaching([$permissionId]);
        }
    }
};
