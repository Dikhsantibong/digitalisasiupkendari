<?php

use App\Enums\RoleName;
use App\Enums\UpKendariPosition;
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
 * Structure of the unit UP Kendari (user, 2026-12-23): Project (Koordinator,
 * Admin) and Tim CBM PDM (Koordinator, Officer). These people were Officer
 * CBM, PDM & MATLEV of PLTD Wua-Wua and move: their Master Pegawai row and
 * their account (role Pegawai UP Kendari instead of Koordinator PdM Wua-Wua).
 * The login e-mail and password stay; who has no account or Master Pegawai row
 * yet gets one (initial password "password"). Their past jadwal, absen and
 * reports at PLTD Wua-Wua are left as they are.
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
        ['nip' => '0326215KDN', 'name' => 'Lathifah Zahrani Madjid', 'position' => UpKendariPosition::OfficerCbmPdm],
    ];

    public function up(): void
    {
        $unit = Unit::query()->where('code', self::UNIT_CODE)->first();
        $role = Role::query()->where('name', RoleName::PegawaiUp->value)->first();
        if ($unit === null || $role === null) {
            return;
        }

        $formerUnit = Unit::query()->where('code', self::FORMER_UNIT_CODE)->first();

        DB::transaction(function () use ($unit, $formerUnit, $role): void {
            foreach (self::MEMBERS as $member) {
                $employee = $this->employee($member, $unit, $formerUnit);
                $user = $employee?->user ?? $this->account($member, $unit);

                $user->position = $member['position']->value;
                $user->save();

                if (! $user->roleAssignments()->where('unit_id', $unit->id)->where('role_id', $role->getKey())->exists()) {
                    $user->assignRole($role, $unit);
                }

                if ($formerUnit !== null) {
                    $user->roleAssignments()
                        ->where('unit_id', $formerUnit->id)
                        ->whereHas('role', fn ($query) => $query->where('name', RoleName::KoordinatorPdm->value))
                        ->delete();
                }

                $employee ??= new Employee(['nip' => $member['nip'], 'name' => $member['name'], 'is_active' => true]);
                $employee->fill([
                    'unit_id' => $unit->id,
                    'user_id' => $user->id,
                    'position' => $member['position']->value,
                    'division' => $member['position']->division(),
                ])->save();
            }
        });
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
     * @param  array{nip: string|null, name: string, position: UpKendariPosition}  $member
     */
    private function account(array $member, Unit $unit): User
    {
        $slug = Str::slug($member['name']);
        $email = AccountEmail::forUnit($slug, $unit->code);
        $existing = User::query()
            ->whereIn('email', [AccountEmail::forUnit($slug, self::FORMER_UNIT_CODE), $email])
            ->first();
        if ($existing !== null) {
            return $existing;
        }

        $user = new User([
            'name' => $member['name'],
            'email' => $email,
            'employee_id' => $member['nip'],
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $user->password = Hash::make('password');

        return $user;
    }

    public function down(): void
    {
        // Data migration: the people are not moved back automatically.
    }
};
