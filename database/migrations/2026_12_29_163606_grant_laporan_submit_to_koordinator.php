<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The non project report of a bidang is submitted (diajukan) by its own
     * Koordinator (user, 2026-12-30), no longer by the Staf. Only adds: the
     * choices made in Role & Akses stay.
     */
    public function up(): void
    {
        foreach ($this->grants() as $role => $permission) {
            $record = Permission::query()->updateOrCreate(
                ['name' => $permission->value],
                ['group' => $permission->group(), 'display_name' => $permission->label()],
            );

            Role::query()
                ->whereIn('name', [RoleName::SuperAdmin->value, $role])
                ->get()
                ->each(fn (Role $holder) => $holder->permissions()->syncWithoutDetaching([$record->getKey()]));
        }
    }

    public function down(): void
    {
        Permission::query()
            ->whereIn('name', array_map(fn (PermissionName $permission): string => $permission->value, array_values($this->grants())))
            ->delete();
    }

    /**
     * @return array<string, PermissionName>
     */
    private function grants(): array
    {
        return [
            RoleName::KoordinatorOperasi->value => PermissionName::OperasiPengusahaanSubmit,
            RoleName::KoordinatorPemeliharaan->value => PermissionName::HarPengusahaanSubmit,
            RoleName::KoordinatorK3->value => PermissionName::K3PengusahaanSubmit,
        ];
    }
};
