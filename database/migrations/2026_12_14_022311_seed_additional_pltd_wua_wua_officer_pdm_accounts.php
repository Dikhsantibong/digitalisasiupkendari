<?php

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Support\AccountEmail;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Additional Officer CBM, PDM & MATLEV accounts of PLTD Wua-Wua
 * (user, 2026-12-14): Annisa Putri Amalia and Drajat Fadillah (NIP MKP not yet
 * assigned — left null and editable later in Master Pegawai / Akun).
 *
 * Each gets a login account (`{nama}.wuawua@upkendari.co.id`, role Koordinator
 * PdM, initial password "password") and a Master Pegawai row in divisi PdM.
 * Additive only — existing accounts and employees are left as they are.
 */
return new class extends Migration
{
    private const UNIT_CODE = 'PLTD-WUAWUA';

    private const POSITION = 'Officer CBM, PDM & MATLEV';

    /** @var list<array{nip: string|null, name: string}> */
    private const OFFICERS = [
        ['nip' => null, 'name' => 'Annisa Putri Amalia'],
        ['nip' => null, 'name' => 'Drajat Fadillah'],
    ];

    public function up(): void
    {
        $unit = Unit::query()->where('code', self::UNIT_CODE)->first();
        if ($unit === null) {
            return;
        }

        $role = Role::query()->where('name', RoleName::KoordinatorPdm->value)->first();
        DB::transaction(function () use ($unit, $role): void {
            foreach (self::OFFICERS as $officer) {
                $user = User::query()->firstOrNew([
                    'email' => AccountEmail::forUnit(Str::slug($officer['name']), $unit->code),
                ]);

                if (! $user->exists) {
                    $user->fill([
                        'name' => $officer['name'],
                        'employee_id' => $officer['nip'],
                        'position' => self::POSITION,
                        'is_active' => true,
                        'email_verified_at' => now(),
                    ]);
                    $user->password = Hash::make('password');
                    $user->save();
                }

                if ($role !== null && ! $user->roleAssignments()->where('unit_id', $unit->id)->where('role_id', $role->getKey())->exists()) {
                    $user->assignRole($role, $unit);
                }

                $employee = $officer['nip'] !== null
                    ? Employee::query()->firstOrNew(['nip' => $officer['nip']])
                    : Employee::query()->firstOrNew(['unit_id' => $unit->id, 'user_id' => $user->id]);

                if (! $employee->exists) {
                    $employee->fill([
                        'unit_id' => $unit->id,
                        'user_id' => $user->id,
                        'nip' => $officer['nip'],
                        'name' => $officer['name'],
                        'position' => self::POSITION,
                        'division' => 'pdm',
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
