<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Grant Harmes and Harlist access to Pengukuran Kualitas Air Pendingin
     * and ensure the three PdM formulir permissions stay attached without
     * overwriting custom Role & Akses choices.
     */
    public function up(): void
    {
        $permissionIds = [];

        foreach ($this->permissions() as $permission) {
            $record = Permission::query()->updateOrCreate(
                ['name' => $permission->value],
                ['group' => $permission->group(), 'display_name' => $permission->label()],
            );

            $permissionIds[] = $record->getKey();
        }

        Role::query()
            ->whereIn('name', [
                RoleName::SuperAdmin->value,
                RoleName::Harmes->value,
                RoleName::Harlist->value,
            ])
            ->get()
            ->each(fn (Role $holder) => $holder->permissions()->syncWithoutDetaching($permissionIds));
    }

    public function down(): void
    {
        Permission::query()
            ->where('name', PermissionName::HarLapanganAirPendingin->value)
            ->delete();
    }

    /**
     * @return list<PermissionName>
     */
    private function permissions(): array
    {
        return [
            PermissionName::HarLapanganAirPendingin,
            PermissionName::HarLapanganCombustionPressure,
            PermissionName::HarLapanganVibration,
            PermissionName::HarLapanganLubeQuality,
        ];
    }
};
