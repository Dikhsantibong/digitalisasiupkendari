<?php

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Akun untuk Wiwin Susanto (Ass. Teknisi Har dan Listrik) pada PLTD Poasia:
 * login email `wiwin.susanto@upkendari.co.id`, role `harlist`, dan data pegawai
 * di divisi pemeliharaan.
 */
return new class extends Migration
{
    private const UNIT_CODE = 'PLTD-POASIA';

    private const EMAIL = 'wiwin.susanto@upkendari.co.id';

    private const NAME = 'Wiwin Susanto';

    private const POSITION = 'Ass. Teknisi Har dan Listrik';

    public function up(): void
    {
        $unit = Unit::query()->where('code', self::UNIT_CODE)->first()
            ?? Unit::query()->where('name', 'PLTD Poasia')->first();
        if ($unit === null) {
            return;
        }

        $role = Role::query()->where('name', RoleName::Harlist->value)->first();

        DB::transaction(function () use ($unit, $role): void {
            $user = User::query()->firstOrNew(['email' => self::EMAIL]);

            if (! $user->exists) {
                $user->fill([
                    'name' => self::NAME,
                    'employee_id' => null,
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

            $employee = Employee::query()->firstOrNew([
                'unit_id' => $unit->id,
                'user_id' => $user->id,
            ]);

            if (! $employee->exists) {
                $employee->fill([
                    'unit_id' => $unit->id,
                    'user_id' => $user->id,
                    'nip' => null,
                    'name' => self::NAME,
                    'position' => self::POSITION,
                    'division' => 'pemeliharaan',
                    'is_active' => true,
                ]);
                $employee->save();
            }
        });
    }

    public function down(): void
    {
        // Data migration: accounts are not removed automatically.
    }
};
