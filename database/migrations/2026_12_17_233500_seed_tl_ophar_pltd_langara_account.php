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
 * Akun TL Ophar PLTD Langara atas nama INDRA MULYADI: login e-mail
 * `tl.ophar.langara@upkendari.co.id`, role `tl_ophar` pada unit PLTD Langara,
 * dan data Master Pegawai divisi pemeliharaan sebagai penanda tangan resmi.
 */
return new class extends Migration
{
    private const UNIT_CODE = 'PLTD-LANGARA';

    private const NAME = 'INDRA MULYADI';

    private const ACCOUNT_PREFIX = 'tl-ophar';

    private const PASSWORD = 'password';

    public function up(): void
    {
        $unit = Unit::query()->where('code', self::UNIT_CODE)->first()
            ?? Unit::query()->whereRaw('LOWER(TRIM(name)) = ?', ['pltd langara'])->first();
        if ($unit === null) {
            return;
        }

        $role = Role::query()->where('name', RoleName::TeamLeaderOphar->value)->first();

        DB::transaction(function () use ($unit, $role): void {
            $email = AccountEmail::forUnit(self::ACCOUNT_PREFIX, (string) ($unit->code ?: self::UNIT_CODE));
            $user = User::query()->firstOrNew(['email' => $email]);

            $user->fill([
                'name' => self::NAME,
                'position' => EmployeePosition::TeamLeaderOphar->value,
                'is_active' => true,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ]);

            if (! $user->exists) {
                $user->password = Hash::make(self::PASSWORD);
            }

            $user->save();

            if ($role !== null && ! $user->roleAssignments()->where('unit_id', $unit->id)->where('role_id', $role->getKey())->exists()) {
                $user->assignRole($role, $unit);
            }

            $singletonKey = EmployeePosition::TeamLeaderOphar->singletonKey($unit->id, null);

            $employee = Employee::query()
                ->where('unit_id', $unit->id)
                ->where('user_id', $user->id)
                ->first()
                ?? ($singletonKey !== null ? Employee::query()->where('singleton_key', $singletonKey)->first() : null)
                ?? new Employee;

            $employee->fill([
                'unit_id' => $unit->id,
                'user_id' => $user->id,
                'name' => self::NAME,
                'position' => EmployeePosition::TeamLeaderOphar->value,
                'division' => EmployeePosition::TeamLeaderOphar->division(),
                'is_active' => true,
            ]);
            $employee->save();
        });
    }

    public function down(): void
    {
        // Data migration: accounts are not removed automatically.
    }
};
