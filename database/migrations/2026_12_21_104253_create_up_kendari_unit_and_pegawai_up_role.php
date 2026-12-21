<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Unit UP Kendari (user, 2026-12-21): the kantor induk, without machines,
     * that will manage data & reports of every unit. Its non-shift employees
     * (moved in later by the user) get the Pegawai UP Kendari role — for now
     * only Absensi, Pengajuan Absensi & Resume Saya. Other roles keep what
     * Role & Akses changed (no re-sync). The unit is added only to a database
     * that already holds the generating units (not to an empty test database).
     */
    public function up(): void
    {
        $this->createRole();

        if (! Unit::query()->exists()) {
            return;
        }

        Unit::query()->firstOrCreate(
            ['code' => 'UP-KENDARI'],
            [
                'name' => 'UP Kendari',
                'slug' => 'up-kendari',
                'type' => UnitType::Up,
                'service_unit_id' => null,
                'contract' => null,
                'operator_pengusahaan' => false,
                'installed_capacity_mw' => null,
                'attendance_radius_m' => 300,
                'status' => UnitStatus::Operating,
                'is_active' => true,
            ],
        );
    }

    private function createRole(): void
    {
        $role = Role::query()->updateOrCreate(
            ['name' => RoleName::PegawaiUp->value],
            [
                'display_name' => RoleName::PegawaiUp->label(),
                'scope' => RoleName::PegawaiUp->scope(),
                'description' => RoleName::PegawaiUp->description(),
                'is_system' => true,
            ],
        );

        $ids = collect(RoleName::PegawaiUp->defaultPermissions())
            ->map(fn (PermissionName $permission): int => Permission::query()->firstOrCreate(
                ['name' => $permission->value],
                ['group' => $permission->group(), 'display_name' => $permission->label()],
            )->getKey())
            ->all();

        $role->permissions()->syncWithoutDetaching($ids);
    }

    /**
     * Removes the role and the unit only while nothing hangs on them.
     */
    public function down(): void
    {
        $role = Role::query()->where('name', RoleName::PegawaiUp->value)->first();
        if ($role !== null && ! $role->assignments()->exists()) {
            $role->delete();
        }

        $unit = Unit::query()->where('code', 'UP-KENDARI')->first();
        if ($unit !== null && ! $unit->employees()->exists() && ! $unit->machines()->exists() && ! $unit->roleAssignments()->exists()) {
            $unit->delete();
        }
    }
};
