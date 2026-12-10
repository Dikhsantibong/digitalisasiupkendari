<?php

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Role;
use App\Models\ServiceUnit;
use App\Models\User;
use App\Support\AccountEmail;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Manager UL of UL PLTD Wua-Wua (user, 2026-12-11): the same access as the
 * Manager UL of UL PLTD Poasia — role manager_ul scoped to the UL — plus the
 * Master Pegawai row the report workflow signs with. Additive only: an
 * existing account, role or Manager UL employee is kept as it is (an employee
 * without an account is linked). Initial password "password".
 */
return new class extends Migration
{
    private const NAME = 'Manager UL PLTD Wua-Wua';

    public function up(): void
    {
        $serviceUnit = ServiceUnit::query()
            ->where('slug', 'ul-pltd-wua-wua')
            ->orWhere('code', 'UL-WUA WUA')
            ->orWhere('code', 'UL-WUAWUA')
            ->orderBy('id')
            ->first();
        $role = Role::query()->where('name', RoleName::ManagerUl->value)->first();
        if ($serviceUnit === null || $role === null) {
            return;
        }

        DB::transaction(function () use ($serviceUnit, $role): void {
            $employee = Employee::query()
                ->where('service_unit_id', $serviceUnit->id)
                ->where('position', EmployeePosition::ManagerUl->value)
                ->where('is_active', true)
                ->orderBy('id')
                ->first();

            $user = $employee?->user_id !== null ? User::query()->find($employee->user_id) : null;
            $user ??= User::query()->firstOrNew(['email' => AccountEmail::short('manager.ul-wua-wua@'.AccountEmail::DOMAIN)]);
            if (! $user->exists) {
                $user->fill([
                    'name' => $employee->name ?? self::NAME,
                    'employee_id' => 'UL-WUAWUA-MGR',
                    'position' => 'Manajer Unit Layanan',
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]);
                $user->password = Hash::make('password');
                $user->save();
            }

            if (! $user->roleAssignments()->where('role_id', $role->getKey())->where('service_unit_id', $serviceUnit->id)->exists()) {
                $user->assignRole($role, $serviceUnit);
            }

            if ($employee === null) {
                Employee::query()->create([
                    'service_unit_id' => $serviceUnit->id,
                    'unit_id' => null,
                    'user_id' => $user->id,
                    'name' => self::NAME,
                    'nip' => 'UL-WUAWUA-MGR',
                    'position' => EmployeePosition::ManagerUl->value,
                    'is_active' => true,
                ]);
            } elseif ($employee->user_id === null) {
                $employee->update(['user_id' => $user->id]);
            }
        });
    }

    public function down(): void
    {
        // Data migration: accounts are not removed automatically.
    }
};
