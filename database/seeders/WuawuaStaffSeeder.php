<?php

namespace Database\Seeders;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Support\AccountEmail;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Replaces the demo/placeholder staff and accounts of PLTD Wua-Wua with the
 * 28 real employees and their login accounts.
 */
class WuawuaStaffSeeder extends Seeder
{
    public const UNIT_CODE = 'PLTD-WUAWUA';

    private const PASSWORD = 'password';

    /**
     * @var list<array{
     *     nid: string,
     *     name: string,
     *     position: string,
     *     role: RoleName,
     *     regu?: string,
     *     leader?: bool,
     *     account?: string
     * }>
     */
    public const STAFF = [
        [
            'nid' => '8126146KDN',
            'name' => 'Rusmini Ayen Saleh',
            'position' => EmployeePosition::ProjectLeader->value,
            'role' => RoleName::ProjectLeaderOperasi,
            'account' => 'project-leader',
        ],
        [
            'nid' => '7226148KDN',
            'name' => 'Usman',
            'position' => EmployeePosition::KoordinatorOperasi->value,
            'role' => RoleName::KoordinatorOperasi,
            'account' => 'koordinator-operasi',
        ],
        [
            'nid' => '7826123KDN',
            'name' => 'Aris Kurniantos',
            'position' => EmployeePosition::KoordinatorPemeliharaan->value,
            'role' => RoleName::KoordinatorPemeliharaan,
            'account' => 'koordinator-har',
        ],
        [
            'nid' => '9026137KDN',
            'name' => 'Irmayanti',
            'position' => EmployeePosition::OfficeK3->value,
            'role' => RoleName::KoordinatorK3,
            'account' => 'office-k3',
        ],
        [
            'nid' => '8326150KDN',
            'name' => 'Muhammad Rifai',
            'position' => EmployeePosition::OfficeLogistik->value,
            'role' => RoleName::KoordinatorLogistik,
            'account' => 'office-logistik',
        ],
        [
            'nid' => '8526138KDN',
            'name' => 'Laode Muh. Jamain',
            'position' => EmployeePosition::PicPdm->value,
            'role' => RoleName::KoordinatorPdm,
            'account' => 'pic-pdm',
        ],
        [
            'nid' => '7026129KDN',
            'name' => 'Andiedy',
            'position' => EmployeePosition::KoordinatorFuelFacility->value,
            'role' => RoleName::KoordinatorFuelFacility,
            'account' => 'fuel',
        ],
        [
            'nid' => '8226139KDN',
            'name' => 'Mabian',
            'position' => 'Operator',
            'regu' => 'A',
            'leader' => true,
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '9126140KDN',
            'name' => 'Muh. Fauzi Halik',
            'position' => 'Operator',
            'regu' => 'A',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '8426126KDN',
            'name' => 'Edyanto',
            'position' => 'Operator',
            'regu' => 'A',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '7426131KDN',
            'name' => 'Armansyah',
            'position' => 'Operator',
            'regu' => 'A',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '8826133KDN',
            'name' => 'Hamka',
            'position' => 'Operator',
            'regu' => 'B',
            'leader' => true,
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '8126141KDN',
            'name' => 'Muh. Syahrul Rasyid',
            'position' => 'Operator',
            'regu' => 'B',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '7926143KDN',
            'name' => 'Nopriadi Sastro',
            'position' => 'Operator',
            'regu' => 'B',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '0126128KDN',
            'name' => 'Arsid Febrianto P.',
            'position' => 'Operator',
            'regu' => 'B',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '7926132KDN',
            'name' => 'Djaenal Abidin',
            'position' => 'Operator',
            'regu' => 'C',
            'leader' => true,
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '9626142KDN',
            'name' => 'Muhamad Nur Irmansyah',
            'position' => 'Operator',
            'regu' => 'C',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '8626124KDN',
            'name' => 'Abd. Sanri La Ode Lajiri',
            'position' => 'Operator',
            'regu' => 'C',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '7026136KDN',
            'name' => 'Idrus M',
            'position' => 'Operator',
            'regu' => 'C',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '7026144KDN',
            'name' => 'Noviandi',
            'position' => 'Operator',
            'regu' => 'D',
            'leader' => true,
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '8426134KDN',
            'name' => 'Herman',
            'position' => 'Operator',
            'regu' => 'D',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '7726125KDN',
            'name' => 'Abdul Kandam',
            'position' => 'Operator',
            'regu' => 'D',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '7026135KDN',
            'name' => 'Idris',
            'position' => 'Operator',
            'regu' => 'D',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '7026147KDN',
            'name' => 'Syahrul Ramadhan',
            'position' => Employee::POSITION_HARMES,
            'role' => RoleName::Harmes,
        ],
        [
            'nid' => '7626145KDN',
            'name' => 'Rizal',
            'position' => Employee::POSITION_HARMES,
            'role' => RoleName::Harmes,
        ],
        [
            'nid' => '8026130KDN',
            'name' => 'Arfan Abbas',
            'position' => Employee::POSITION_HARMES,
            'role' => RoleName::Harmes,
        ],
        [
            'nid' => '8926149KDN',
            'name' => 'Kamrin',
            'position' => Employee::POSITION_ASME,
            'role' => RoleName::Harmes,
        ],
        [
            'nid' => '9026127KDN',
            'name' => 'Muh. Safarimbu',
            'position' => Employee::POSITION_ASME,
            'role' => RoleName::Harmes,
        ],
    ];

    public function run(): void
    {
        $unit = Unit::query()->where('code', self::UNIT_CODE)->first();

        if ($unit === null) {
            $this->command?->warn('Unit '.self::UNIT_CODE.' tidak ditemukan, tidak ada yang diubah.');

            return;
        }

        DB::transaction(function () use ($unit): void {
            $targetNips = array_column(self::STAFF, 'nid');
            $targetEmails = array_map(
                fn (array $person): string => $this->emailFor($person, $unit),
                self::STAFF,
            );

            Employee::query()
                ->where('unit_id', $unit->id)
                ->where(fn ($q) => $q->whereNull('nip')->orWhereNotIn('nip', $targetNips))
                ->delete();

            $oldUserIds = User::query()
                ->whereHas('roleAssignments', fn ($q) => $q->where('unit_id', $unit->id))
                ->whereDoesntHave('roleAssignments', fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', '!=', $unit->id))
                ->whereNotIn('email', $targetEmails)
                ->pluck('id');

            if ($oldUserIds->isNotEmpty()) {
                User::query()->whereKey($oldUserIds)->delete();
            }

            foreach (self::STAFF as $person) {
                $email = $this->emailFor($person, $unit);
                $user = User::query()->firstOrNew(['email' => $email]);
                $wasPlaceholder = $user->exists && $user->employee_id !== $person['nid'];

                $user->fill([
                    'name' => $person['name'],
                    'employee_id' => $person['nid'],
                    'position' => $person['position'],
                    'is_active' => true,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ]);

                if (! $user->exists || $wasPlaceholder) {
                    $user->password = Hash::make(self::PASSWORD);
                }

                $user->save();

                $targetRole = Role::query()->where('name', $person['role']->value)->first();
                if ($targetRole !== null) {
                    $user->roleAssignments()
                        ->where('unit_id', $unit->id)
                        ->where('role_id', '!=', $targetRole->getKey())
                        ->delete();

                    $user->assignRole($targetRole, $unit);
                }

                $employee = Employee::query()->firstOrNew(['nip' => $person['nid']]);
                $employee->fill([
                    'unit_id' => $unit->id,
                    'service_unit_id' => null,
                    'user_id' => $user->id,
                    'name' => $person['name'],
                    'position' => $person['position'],
                    'regu' => $person['regu'] ?? null,
                    'is_shift_leader' => $person['leader'] ?? false,
                    'is_active' => true,
                ]);
                $employee->save();
            }
        });

        $this->command?->info("Pegawai dan akun {$unit->name} diperbarui (28 pegawai). Kata sandi awal: \"".self::PASSWORD.'".');
    }

    /**
     * @param  array{name: string, account?: string}  $person
     */
    private function emailFor(array $person, Unit $unit): string
    {
        return AccountEmail::forUnit($person['account'] ?? Str::slug($person['name']), $unit->code);
    }
}
