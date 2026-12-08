<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Opens Rencana & Realisasi, Laporan Kegiatan Pemeliharaan and Input
     * Logistik (Input Pemeliharaan / Pengusahaan) to Harmes, Harlist &
     * Koordinator Pemeliharaan via per-page permissions without touching
     * existing Role & Akses customisations or granting Laporan Pengusahaan.
     */
    public function up(): void
    {
        $permissionIds = [];

        foreach (PermissionName::harPengusahaanInputs() as $permission) {
            $record = Permission::query()->updateOrCreate(
                ['name' => $permission->value],
                [
                    'group' => $permission->group(),
                    'display_name' => $permission->label(),
                ],
            );
            $permissionIds[] = $record->getKey();
        }

        Role::query()
            ->whereIn('name', [
                RoleName::SuperAdmin->value,
                RoleName::Harmes->value,
                RoleName::Harlist->value,
                RoleName::KoordinatorPemeliharaan->value,
            ])
            ->get()
            ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching($permissionIds));
    }

    public function down(): void
    {
        $scheduleId = Permission::query()
            ->where('name', PermissionName::HarLapanganSchedule->value)
            ->value('id');

        if ($scheduleId !== null) {
            Role::query()
                ->where('name', RoleName::KoordinatorPemeliharaan->value)
                ->first()
                ?->permissions()
                ->detach($scheduleId);
        }

        Permission::query()
            ->whereIn('name', [
                PermissionName::HarLapanganLaporanKegiatan->value,
                PermissionName::HarLapanganInputLogistik->value,
            ])
            ->delete();
    }
};
