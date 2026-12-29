<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The Koordinator Operasi, Pemeliharaan and K3 also fill the inputs of
     * Akses 2 (user, 2026-12-29), without the Berita Acara, the Formulir K3 and
     * the Laporan per bidang. Only adds: the choices made in Role & Akses stay.
     */
    public function up(): void
    {
        foreach ($this->grants() as $role => $permissions) {
            $ids = array_map(fn (PermissionName $permission): int => (int) Permission::query()->updateOrCreate(
                ['name' => $permission->value],
                ['group' => $permission->group(), 'display_name' => $permission->label()],
            )->getKey(), $permissions);

            Role::query()
                ->whereIn('name', [RoleName::SuperAdmin->value, $role])
                ->get()
                ->each(fn (Role $record) => $record->permissions()->syncWithoutDetaching($ids));
        }
    }

    /** The Pemeliharaan inputs were granted before (2026_12_08_120000) and stay. */
    public function down(): void
    {
        Permission::query()
            ->whereIn('name', [PermissionName::OperasiPengusahaanInputAll->value, PermissionName::K3PengusahaanInput->value])
            ->delete();
    }

    /**
     * @return array<string, list<PermissionName>>
     */
    private function grants(): array
    {
        return [
            RoleName::KoordinatorOperasi->value => [PermissionName::OperasiPengusahaanInputAll],
            RoleName::KoordinatorPemeliharaan->value => PermissionName::harPengusahaanInputs(),
            RoleName::KoordinatorK3->value => [PermissionName::K3PengusahaanInput],
        ];
    }
};
