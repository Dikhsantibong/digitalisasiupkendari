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
 * Officer CBM, PDM & MATLEV of PLTD Wua-Wua (user, 2026-12-11): a login
 * account (`{nama}.wuawua@upkendari.co.id`, role Koordinator PdM like the
 * existing PIC PDM) and a Master Pegawai row each. The jabatan is free text
 * (divisi PdM), so it holds several people and never takes over the
 * single-holder report signer "Office PDM". Additive only — existing accounts and employees are left as they are.
 * Initial password "password".
 */
return new class extends Migration
{
    private const UNIT_CODE = 'PLTD-WUAWUA';

    private const POSITION = 'Officer CBM, PDM & MATLEV';

    /** @var list<array{nip: string, name: string}> */
    private const OFFICERS = [
        ['nip' => '9926214KDN', 'name' => 'Agung Saputra'],
        ['nip' => '9226212KDN', 'name' => 'Triono'],
        ['nip' => '8626211KDN', 'name' => 'Ikbal Patappoi'],
        ['nip' => '0326215KDN', 'name' => 'Lathifah Zahrani Madjid'],
        ['nip' => '0026213KDN', 'name' => 'Rahma Yulia Umar'],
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
                $user = User::query()->firstOrNew(['email' => AccountEmail::forUnit(Str::slug($officer['name']), $unit->code)]);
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

                $employee = Employee::query()->firstOrNew(['nip' => $officer['nip']]);
                if (! $employee->exists) {
                    $employee->fill([
                        'unit_id' => $unit->id,
                        'user_id' => $user->id,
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
