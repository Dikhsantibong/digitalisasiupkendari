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
     * Harmes & Harlist do not fill Log Kegiatan, Lampiran Foto and Rekap Laporan
     * Gangguan (user, 2026-12-11): those menus are hidden for them on mobile and
     * desktop by withdrawing the per-page permissions (still adjustable per role
     * in Role & Akses). Other roles keep them; the saved data is untouched.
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
            ->whereIn('name', array_map(fn (PermissionName $p): string => $p->value, RoleName::HAR_FIELD_HIDDEN_INPUTS))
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
