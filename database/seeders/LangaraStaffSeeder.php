<?php

namespace Database\Seeders;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Replaces the demo/placeholder staff and accounts of PLTD Langara with the
 * 23 personnel and their login accounts without touching any other unit,
 * service-unit, or global account.
 */
class LangaraStaffSeeder extends Seeder
{
    public const UNIT_CODE = 'PLTD-LANGARA';

    private const PASSWORD = 'password';

    /**
     * @var list<array{
     *     nid: string,
     *     name: string,
     *     email: string,
     *     phone: string,
     *     position: string,
     *     role: RoleName,
     *     division?: string,
     *     regu?: string,
     *     leader?: bool
     * }>
     */
    public const STAFF = [
        [
            'nid' => '8926080KDN',
            'name' => 'JAMSAR',
            'email' => 'jamsar89@gmail.com',
            'phone' => '085200078483',
            'position' => EmployeePosition::ProjectLeader->value,
            'role' => RoleName::ProjectLeaderOperasi,
        ],
        [
            'nid' => '9226087KDN',
            'name' => 'YUDDIN MUHAMMAD',
            'email' => 'yuddinmuhammad@gmail.com',
            'phone' => '082349568848',
            'position' => EmployeePosition::KoordinatorOperasi->value,
            'role' => RoleName::KoordinatorOperasi,
        ],
        [
            'nid' => '9526082KDN',
            'name' => 'WIWIN HARDIANSYAH',
            'email' => 'hardiansyahwiwin29@gmail.com',
            'phone' => '085319174647',
            'position' => EmployeePosition::KoordinatorPemeliharaan->value,
            'role' => RoleName::KoordinatorPemeliharaan,
        ],
        [
            'nid' => '8826083KDN',
            'name' => 'DWI APRILUDDIN PAYUNGADI',
            'email' => 'dwi.apriluddin1@gmail.com',
            'phone' => '087814412676',
            'position' => EmployeePosition::OfficeK3->value,
            'role' => RoleName::KoordinatorK3,
        ],
        [
            'nid' => '0226015KDN',
            'name' => 'MUHAMMAD MIFTAHUL JANNAH NASRUDIN',
            'email' => 'miftapattah86@gmail.com',
            'phone' => '082246145012',
            'position' => EmployeePosition::OfficeLogistik->value,
            'role' => RoleName::KoordinatorLogistik,
        ],
        [
            'nid' => '0326239KDN',
            'name' => 'ABDUL RAZAK BARAKATI',
            'email' => 'abdulrazakbarakati603@gmail.com',
            'phone' => '087850994719',
            'position' => EmployeePosition::OfficePdm->value,
            'role' => RoleName::KoordinatorPdm,
        ],
        [
            'nid' => '0326240KDN',
            'name' => 'NAUFAL RAKAN BUKIDE',
            'email' => 'naufalrakanb@gmail.com',
            'phone' => '0895351508693',
            'position' => EmployeePosition::KoordinatorFuelFacility->value,
            'division' => 'fuel_facility',
            'role' => RoleName::KoordinatorFuelFacility,
        ],
        [
            'nid' => '9926238KDN',
            'name' => 'MUHAMAD WINALDY JULIANSYAH ASGAR',
            'email' => 'winaldijuliansyah@gmail.com',
            'phone' => '082244965893',
            'position' => 'Fuel Facility',
            'division' => 'fuel_facility',
            'role' => RoleName::KoordinatorFuelFacility,
        ],
        [
            'nid' => '9726077KDN',
            'name' => 'ANDRIANUS MASERO',
            'email' => 'andrianusmasero@gmail.com',
            'phone' => '082292452881',
            'position' => Employee::POSITION_HARMES,
            'role' => RoleName::Harmes,
        ],
        [
            'nid' => '9826081KDN',
            'name' => 'MUZUHIRA',
            'email' => 'muzuhira09@gmail.com',
            'phone' => '082397083134',
            'position' => Employee::POSITION_HARLIST,
            'role' => RoleName::Harlist,
        ],
        [
            'nid' => '9226237KDN',
            'name' => 'ASDAR',
            'email' => 'muhdhimazt@gmail.com',
            'phone' => '082344360524',
            'position' => Employee::POSITION_ASME,
            'role' => RoleName::Harmes,
        ],
        [
            'nid' => '0026016KDN',
            'name' => 'FAIZ FAUZHAN RAMADHANA IRSAM',
            'email' => 'faizfauzhan9@gmail.com',
            'phone' => '081313589419',
            'position' => Employee::POSITION_ASME,
            'role' => RoleName::Harmes,
        ],
        [
            'nid' => '7626079KDN',
            'name' => 'BUDIANTO',
            'email' => 'budiantoale1976@gmail.com',
            'phone' => '085299425898',
            'position' => 'Operator',
            'regu' => 'B',
            'leader' => true,
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '7026075KDN',
            'name' => 'WANDI PERDANA BUSTANG',
            'email' => 'wandiperdanab@gmail.com',
            'phone' => '085210606056',
            'position' => 'Operator',
            'regu' => 'C',
            'leader' => true,
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '7926078KDN',
            'name' => 'BASRIN',
            'email' => 'basrin428@gmail.com',
            'phone' => '082393677544',
            'position' => 'Operator',
            'regu' => 'D',
            'leader' => true,
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '8526076KDN',
            'name' => 'ABD. ANSAR',
            'email' => 'ansar.pltdlby@gmail.com',
            'phone' => '085241749809',
            'position' => 'Operator',
            'regu' => 'A',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '9726198KDN',
            'name' => 'ASWAN RAJAB',
            'email' => 'aswanrajab462@gmail.com',
            'phone' => '085255378291',
            'position' => 'Operator',
            'regu' => 'A',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '8826084KDN',
            'name' => 'HENDRAWAN',
            'email' => 'hendrabetter88@gmail.com',
            'phone' => '087878923059',
            'position' => 'Operator',
            'regu' => 'B',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '0126085KDN',
            'name' => 'IMAN BUDIANSYAH',
            'email' => 'imanbudiansyah53@gmail.com',
            'phone' => '082290068190',
            'position' => 'Operator',
            'regu' => 'B',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '0026005KDN',
            'name' => 'MUH. INDRA PRAWIRA',
            'email' => 'muhindraprawira8@gmail.com',
            'phone' => '081216946370',
            'position' => 'Operator',
            'regu' => 'C',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '0626086KDN',
            'name' => 'RANDY SAPUTRA',
            'email' => 'randysaputrar15@gmail.com',
            'phone' => '082225517687',
            'position' => 'Operator',
            'regu' => 'C',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '9226088KDN',
            'name' => 'SUPRIYONO',
            'email' => 'ysupriyono867@gmail.com',
            'phone' => '085222253075',
            'position' => 'Operator',
            'regu' => 'D',
            'role' => RoleName::Operator,
        ],
        [
            'nid' => '0526001KDN',
            'name' => 'SURENDI RENALDI',
            'email' => 'daengrenn@gmail.com',
            'phone' => '085756432252',
            'position' => 'Operator',
            'regu' => 'D',
            'role' => RoleName::Operator,
        ],
    ];

    public function run(): void
    {
        $unit = Unit::query()->where('code', self::UNIT_CODE)->first()
            ?? Unit::query()->where('name', 'PLTD Langara')->first();

        if ($unit === null) {
            $this->command?->warn('Unit '.self::UNIT_CODE.' tidak ditemukan, tidak ada yang diubah.');

            return;
        }

        DB::transaction(function () use ($unit): void {
            $targetNips = array_column(self::STAFF, 'nid');
            $targetEmails = array_map(
                fn (array $person): string => strtolower($person['email']),
                self::STAFF,
            );

            Employee::query()
                ->where('unit_id', $unit->id)
                ->where(fn ($q) => $q->whereNull('nip')->orWhereNotIn('nip', $targetNips))
                ->delete();

            $oldUserIds = User::query()
                ->whereHas('roleAssignments', fn ($q) => $q->where('unit_id', $unit->id))
                ->whereDoesntHave('roleAssignments', fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', '!=', $unit->id))
                ->whereDoesntHave('employee', fn ($q) => $q->where('unit_id', '!=', $unit->id)->orWhereNotNull('service_unit_id'))
                ->whereNotIn('email', $targetEmails)
                ->pluck('id');

            if ($oldUserIds->isNotEmpty()) {
                User::query()->whereKey($oldUserIds)->delete();
            }

            foreach (self::STAFF as $person) {
                $email = strtolower($person['email']);
                $user = User::query()->firstOrNew(['email' => $email]);
                $wasDifferentEmployee = $user->exists && $user->employee_id !== $person['nid'];

                $user->fill([
                    'name' => $person['name'],
                    'employee_id' => $person['nid'],
                    'position' => $person['position'],
                    'phone' => $person['phone'],
                    'is_active' => true,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ]);

                if (! $user->exists || $wasDifferentEmployee) {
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
                    'division' => $person['division'] ?? null,
                    'regu' => $person['regu'] ?? null,
                    'is_shift_leader' => $person['leader'] ?? false,
                    'is_active' => true,
                ]);
                $employee->save();
            }
        });

        $this->command?->info("Pegawai dan akun {$unit->name} diperbarui (23 pegawai). Kata sandi awal: \"".self::PASSWORD.'".');
    }
}
