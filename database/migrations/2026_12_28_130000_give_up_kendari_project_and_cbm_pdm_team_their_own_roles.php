<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UpKendariPosition;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Support\AccountEmail;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Project & Tim CBM PDM of UP Kendari (user, 2026-12-28): one role per jabatan,
 * so the accounts are listed and filtered by it, instead of one "Pegawai UP
 * Kendari" for all. The access is the one Pegawai UP Kendari has now.
 *
 * Moves the team from PLTD Wua-Wua again, now with Agung Saputra: whoever is
 * still (or again) Koordinator PdM there loses that role. Every account of a
 * person is moved (login e-mail and password stay); who has none gets one with
 * the initial password "password". Their past data at Wua-Wua stays.
 */
return new class extends Migration
{
    private const UNIT_CODE = 'UP-KENDARI';

    private const FORMER_UNIT_CODE = 'PLTD-WUAWUA';

    /** @var list<array{nip: string|null, name: string, position: UpKendariPosition}> */
    private const MEMBERS = [
        ['nip' => null, 'name' => 'Drajat Fadillah', 'position' => UpKendariPosition::ProjectKoordinator],
        ['nip' => null, 'name' => 'Annisa Putri Amalia', 'position' => UpKendariPosition::AdminProject],
        ['nip' => '8626211KDN', 'name' => 'Ikbal Patappoi', 'position' => UpKendariPosition::KoordinatorCbmPdm],
        ['nip' => '9226212KDN', 'name' => 'Triono', 'position' => UpKendariPosition::OfficerCbmPdm],
        ['nip' => '0026213KDN', 'name' => 'Rahma Yulia Umar', 'position' => UpKendariPosition::OfficerCbmPdm],
        ['nip' => '9926214KDN', 'name' => 'Agung Saputra', 'position' => UpKendariPosition::OfficerCbmPdm],
        ['nip' => '0326215KDN', 'name' => 'Lathifah Zahrani Madjid', 'position' => UpKendariPosition::OfficerCbmPdm],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $this->createRoles();

            $unit = Unit::query()->where('code', self::UNIT_CODE)->first();
            if ($unit === null) {
                return;
            }

            $formerUnit = Unit::query()->where('code', self::FORMER_UNIT_CODE)->first();
            foreach (self::MEMBERS as $member) {
                $this->move($member, $unit, $formerUnit);
            }
        });
    }

    private function createRoles(): void
    {
        // What a Super Admin changed for Pegawai UP Kendari in Role & Akses counts for the new roles too.
        $permissionIds = Role::query()->where('name', RoleName::PegawaiUp->value)->first()?->permissions()->pluck('permissions.id')->all();

        foreach (UpKendariPosition::cases() as $position) {
            $name = $position->role();
            $role = Role::query()->firstOrCreate(['name' => $name->value], [
                'display_name' => $name->label(),
                'scope' => $name->scope(),
                'description' => $name->description(),
                'is_system' => true,
            ]);

            if ($role->wasRecentlyCreated) {
                $role->permissions()->sync($permissionIds ?? collect($name->defaultPermissions())
                    ->map(fn (PermissionName $permission): int => Permission::query()->firstOrCreate(
                        ['name' => $permission->value],
                        ['group' => $permission->group(), 'display_name' => $permission->label()],
                    )->getKey())
                    ->all());
            }
        }
    }

    /**
     * @param  array{nip: string|null, name: string, position: UpKendariPosition}  $member
     */
    private function move(array $member, Unit $unit, ?Unit $formerUnit): void
    {
        $employee = $this->employee($member, $unit, $formerUnit);
        $accounts = $this->accounts($member, $employee, $unit);

        foreach ($accounts as $user) {
            $user->position = $member['position']->value;
            $user->save();
            $user->assignRole($member['position']->role(), $unit);

            $this->withdraw($user, RoleName::PegawaiUp, $unit);
            if ($formerUnit !== null) {
                $this->withdraw($user, RoleName::KoordinatorPdm, $formerUnit);
            }
        }

        $employee ??= new Employee(['nip' => $member['nip'], 'name' => $member['name'], 'is_active' => true]);
        $employee->fill([
            'unit_id' => $unit->id,
            'user_id' => $employee->user_id ?? $accounts->first()->id,
            'position' => $member['position']->value,
            'division' => $member['position']->division(),
        ])->save();
    }

    private function withdraw(User $user, RoleName $role, Unit $unit): void
    {
        $user->roleAssignments()
            ->where('unit_id', $unit->id)
            ->whereHas('role', fn ($query) => $query->where('name', $role->value))
            ->delete();
    }

    /**
     * The person's Master Pegawai row: by NIP, else by name at the old or new
     * unit only (a namesake elsewhere is someone else).
     *
     * @param  array{nip: string|null, name: string, position: UpKendariPosition}  $member
     */
    private function employee(array $member, Unit $unit, ?Unit $formerUnit): ?Employee
    {
        $byNip = $member['nip'] === null ? null : Employee::query()->where('nip', $member['nip'])->first();

        return $byNip ?? Employee::query()
            ->whereIn('unit_id', array_filter([$unit->id, $formerUnit?->id]))
            ->where('name', $member['name'])
            ->first();
    }

    /**
     * Every account of the person: linked to the Master Pegawai row, with the
     * NIP, or with the login e-mail given at either unit. A new one if none.
     *
     * @param  array{nip: string|null, name: string, position: UpKendariPosition}  $member
     * @return Collection<int, User>
     */
    private function accounts(array $member, ?Employee $employee, Unit $unit): Collection
    {
        $slug = Str::slug($member['name']);
        $email = AccountEmail::forUnit($slug, $unit->code);

        $accounts = User::query()
            ->whereIn('email', [AccountEmail::forUnit($slug, self::FORMER_UNIT_CODE), $email])
            ->when($employee?->user_id, fn ($query, int $id) => $query->orWhere('id', $id))
            ->when($member['nip'], fn ($query, string $nip) => $query->orWhere('employee_id', $nip))
            ->get();
        if ($accounts->isNotEmpty()) {
            return $accounts;
        }

        $user = new User([
            'name' => $member['name'],
            'email' => $email,
            'employee_id' => $member['nip'],
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $user->password = Hash::make('password');

        return new Collection([$user]);
    }

    /**
     * Data migration: the people are not moved back automatically.
     */
    public function down(): void {}
};
