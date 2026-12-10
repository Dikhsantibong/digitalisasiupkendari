<?php

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Support\AccountEmail;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * TL Pemeliharaan, TL Operasi and TL K3 of PLTD Wua-Wua (user, 2026-12-11):
 * a login account and a Master Pegawai row each. Additive only — existing
 * accounts and employees are left as they are; names can be changed later in
 * Master Pegawai / Akun. Initial password "password".
 */
return new class extends Migration
{
    private const UNIT_CODE = 'PLTD-WUAWUA';

    /** @var list<array{nip: string, name: string, account: string, position: EmployeePosition, role: RoleName, division: string}> */
    private const TEAM_LEADERS = [
        ['nip' => 'PLTD-WUAWUA-TL-HAR', 'name' => 'TL Pemeliharaan PLTD Wua-Wua', 'account' => 'tl-har', 'position' => EmployeePosition::TeamLeaderPemeliharaan, 'role' => RoleName::TeamLeaderPemeliharaan, 'division' => 'pemeliharaan'],
        ['nip' => 'PLTD-WUAWUA-TL-OPS', 'name' => 'TL Operasi PLTD Wua-Wua', 'account' => 'tl-operasi', 'position' => EmployeePosition::TeamLeaderOperasi, 'role' => RoleName::TeamLeaderOperasi, 'division' => 'operasi'],
        ['nip' => 'PLTD-WUAWUA-TL-K3', 'name' => 'TL K3 PLTD Wua-Wua', 'account' => 'tl-k3', 'position' => EmployeePosition::TeamLeaderK3, 'role' => RoleName::TeamLeaderK3, 'division' => 'k3'],
    ];

    public function up(): void
    {
        $unit = Unit::query()->where('code', self::UNIT_CODE)->first();
        if ($unit === null) {
            return;
        }

        DB::transaction(function () use ($unit): void {
            foreach (self::TEAM_LEADERS as $leader) {
                $user = User::query()->firstOrNew(['email' => AccountEmail::forUnit($leader['account'], $unit->code)]);
                if (! $user->exists) {
                    $user->fill([
                        'name' => $leader['name'],
                        'employee_id' => $leader['nip'],
                        'position' => $leader['position']->value,
                        'is_active' => true,
                        'email_verified_at' => now(),
                    ]);
                    $user->password = Hash::make('password');
                    $user->save();
                }

                $role = Role::query()->where('name', $leader['role']->value)->first();
                if ($role !== null && ! $user->roleAssignments()->where('unit_id', $unit->id)->where('role_id', $role->getKey())->exists()) {
                    $user->assignRole($role, $unit);
                }

                $employee = Employee::query()->firstOrNew(['nip' => $leader['nip']]);
                if (! $employee->exists) {
                    $employee->fill([
                        'unit_id' => $unit->id,
                        'user_id' => $user->id,
                        'name' => $leader['name'],
                        'position' => $leader['position']->value,
                        'division' => $leader['division'],
                        'is_active' => true,
                    ]);
                    $employee->save();
                }
            }
        });
    }

    public function down(): void
    {
        // Data migration: accounts are not removed automatically.
    }
};
