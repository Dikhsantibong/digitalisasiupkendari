<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;

return new class extends Migration
{
    /**
     * Harmes & Harlist do not fill Rencana & Realisasi (user, 2026-12-15): that
     * menu belongs to Koordinator Pemeliharaan, so withdraw `har.lapangan.schedule`
     * from Harmes & Harlist (still adjustable per role in Role & Akses).
     */
    public function up(): void
    {
        $ids = $this->permissionIds();

        if ($ids !== []) {
            $this->fieldRoles()->each(fn (Role $role) => $role->permissions()->detach($ids));
        }
    }

    public function down(): void
    {
        $ids = $this->permissionIds();

        if ($ids !== []) {
            $this->fieldRoles()->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching($ids));
        }
    }

    /**
     * @return list<int>
     */
    private function permissionIds(): array
    {
        return Permission::query()
            ->where('name', PermissionName::HarLapanganSchedule->value)
            ->pluck('id')
            ->all();
    }

    /**
     * @return Collection<int, Role>
     */
    private function fieldRoles(): Collection
    {
        return Role::query()->whereIn('name', [RoleName::Harmes->value, RoleName::Harlist->value])->get();
    }
};
