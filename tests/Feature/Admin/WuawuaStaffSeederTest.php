<?php

namespace Tests\Feature\Admin;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Models\Employee;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operator\AttendanceRoster;
use Database\Seeders\DemoAccountSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\UnitAccountSeeder;
use Database\Seeders\WuawuaStaffSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The 28 real staff and accounts of PLTD Wua-Wua replace every previous demo
 * account/employee of the unit, with each account holding the exact role of
 * its jabatan.
 */
class WuawuaStaffSeederTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_wuawua_staff_seeder_replaces_old_accounts_and_assigns_exact_roles(): void
    {
        $this->seedAccessControl();

        $serviceUnit = ServiceUnit::factory()->create(['code' => 'UL-POASIA', 'name' => 'UL PLTD Poasia']);
        $wuawua = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua', 'is_active' => true]);
        $kolaka = Unit::factory()->create(['code' => 'PLTD-KOLAKA', 'name' => 'PLTD Kolaka', 'service_unit_id' => $serviceUnit->id, 'is_active' => true]);

        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $managerUl = $this->userWithRole(RoleName::ManagerUl, $serviceUnit);

        $this->seed(EmployeeSeeder::class);
        $this->seed(DemoAccountSeeder::class);
        $this->seed(UnitAccountSeeder::class);

        $this->seed(WuawuaStaffSeeder::class);
        $this->seed(WuawuaStaffSeeder::class);

        // Exactly 28 active employees and 28 unit-scoped user accounts exist for PLTD Wua-Wua.
        $employees = Employee::query()->where('unit_id', $wuawua->id)->with('user.roleAssignments.role')->get();
        $this->assertCount(28, $employees);
        $this->assertCount(28, $employees->where('is_active', true));

        $unitUsers = User::query()
            ->whereHas('roleAssignments', fn ($q) => $q->where('unit_id', $wuawua->id))
            ->with('roleAssignments.role')
            ->get();
        $this->assertCount(28, $unitUsers);

        // Old demo / unit accounts and placeholder employees were deleted.
        foreach ([
            'op1.wuawua@upkendari.co.id',
            'op2.wuawua@upkendari.co.id',
            'tl.ops.wuawua@upkendari.co.id',
            'tl.har.wuawua@upkendari.co.id',
            'tl.k3.wuawua@upkendari.co.id',
            'sl.wuawua@upkendari.co.id',
            'unit.wuawua@upkendari.co.id',
            'harmes1.wuawua@upkendari.co.id',
            'harlist1.wuawua@upkendari.co.id',
            'ofc.har.wuawua@upkendari.co.id',
        ] as $deletedEmail) {
            $this->assertNull(User::query()->where('email', $deletedEmail)->first(), "{$deletedEmail} should be deleted");
        }
        $this->assertSame(0, Employee::query()->where('unit_id', $wuawua->id)->where('nip', 'like', 'PLTD-WUAWUA-PEG-%')->count());

        // Verify all 28 staff records: NID, email, exact single role assignment, and attributes.
        $expectedOffice = [
            '8126146KDN' => ['Rusmini Ayen Saleh', 'pl.wuawua@upkendari.co.id', EmployeePosition::ProjectLeader->value, RoleName::ProjectLeaderOperasi, null],
            '7226148KDN' => ['Usman', 'koord.ops.wuawua@upkendari.co.id', EmployeePosition::KoordinatorOperasi->value, RoleName::KoordinatorOperasi, 'operasi'],
            '7826123KDN' => ['Aris Kurniantos', 'koord.har.wuawua@upkendari.co.id', EmployeePosition::KoordinatorPemeliharaan->value, RoleName::KoordinatorPemeliharaan, 'pemeliharaan'],
            '9026137KDN' => ['Irmayanti', 'ofc.k3.wuawua@upkendari.co.id', EmployeePosition::OfficeK3->value, RoleName::KoordinatorK3, 'k3'],
            '8326150KDN' => ['Muhammad Rifai', 'ofc.log.wuawua@upkendari.co.id', EmployeePosition::OfficeLogistik->value, RoleName::KoordinatorLogistik, 'logistik'],
            '8526138KDN' => ['Laode Muh. Jamain', 'pic.pdm.wuawua@upkendari.co.id', EmployeePosition::PicPdm->value, RoleName::KoordinatorPdm, 'pdm'],
            '7026129KDN' => ['Andiedy', 'fuel.wuawua@upkendari.co.id', EmployeePosition::KoordinatorFuelFacility->value, RoleName::KoordinatorFuelFacility, 'fuel_facility'],
        ];

        $byNip = $employees->keyBy('nip');

        foreach ($expectedOffice as $nid => [$name, $email, $position, $role, $division]) {
            /** @var Employee $emp */
            $emp = $byNip->get($nid);
            $this->assertNotNull($emp, "Missing employee {$nid}");
            $this->assertSame($name, $emp->name);
            $this->assertSame($position, $emp->position);
            $this->assertSame($division, $emp->division);
            $this->assertNotNull($emp->singleton_key);
            $this->assertNull($emp->regu);
            $this->assertFalse($emp->is_shift_leader);

            $user = $emp->user;
            $this->assertNotNull($user);
            $this->assertSame($email, $user->email);
            $this->assertSame($nid, $user->employee_id);
            $this->assertTrue(Hash::check('password', $user->password));
            $this->assertCount(1, $user->roleAssignments);
            $assignment = $user->roleAssignments->first();
            $this->assertSame($role->value, $assignment->role->name);
            $this->assertSame($wuawua->id, $assignment->unit_id);
            $this->assertTrue($user->canAccessUnit($wuawua));
        }

        // Operators: 4 per regu A–D, 1 Leader Shift per regu, all Operator role.
        $operators = $employees->whereNotNull('regu');
        $this->assertCount(16, $operators);
        $this->assertSame(['A' => 4, 'B' => 4, 'C' => 4, 'D' => 4], $operators->countBy('regu')->sortKeys()->all());
        $this->assertSame(
            ['A' => 'Mabian', 'B' => 'Hamka', 'C' => 'Djaenal Abidin', 'D' => 'Noviandi'],
            $operators->where('is_shift_leader', true)->sortBy('regu')->mapWithKeys(fn (Employee $e): array => [$e->regu => $e->name])->all(),
        );
        $this->assertSame('Idrus M', $byNip->get('7026136KDN')->name);
        $this->assertSame('C', $byNip->get('7026136KDN')->regu);
        $this->assertSame('Idris', $byNip->get('7026135KDN')->name);
        $this->assertSame('D', $byNip->get('7026135KDN')->regu);

        foreach ($operators as $operator) {
            $this->assertSame('operasi', $operator->division);
            $this->assertCount(1, $operator->user->roleAssignments);
            $this->assertSame(RoleName::Operator->value, $operator->user->roleAssignments->first()->role->name);
            $this->assertSame($wuawua->id, $operator->user->roleAssignments->first()->unit_id);
        }

        // Maintenance technicians: 3 Harmes + 2 ASME & Elec, all Harmes role & pemeliharaan division.
        foreach (['7026147KDN', '7626145KDN', '8026130KDN'] as $nid) {
            $emp = $byNip->get($nid);
            $this->assertSame(Employee::POSITION_HARMES, $emp->position);
            $this->assertSame('pemeliharaan', $emp->division);
            $this->assertCount(1, $emp->user->roleAssignments);
            $this->assertSame(RoleName::Harmes->value, $emp->user->roleAssignments->first()->role->name);
        }

        foreach (['8926149KDN', '9026127KDN'] as $nid) {
            $emp = $byNip->get($nid);
            $this->assertSame(Employee::POSITION_ASME, $emp->position);
            $this->assertSame('pemeliharaan', $emp->division);
            $this->assertCount(1, $emp->user->roleAssignments);
            $this->assertSame(RoleName::Harmes->value, $emp->user->roleAssignments->first()->role->name);
        }

        // AttendanceRoster includes all 16 operators in Shift and all 12 non-shift staff in NonShift.
        $roster = app(AttendanceRoster::class);
        $shiftRoster = $roster->employees($wuawua, ScheduleGroupType::Shift);
        $nonShiftRoster = $roster->employees($wuawua, ScheduleGroupType::NonShift);
        $this->assertCount(16, $shiftRoster);
        $this->assertCount(12, $nonShiftRoster);
        $this->assertContains('Andiedy', $nonShiftRoster->pluck('name'));
        $this->assertContains('Muh. Safarimbu', $nonShiftRoster->pluck('name'));

        // SuperAdmin, Manager UL, and other units remain untouched.
        $this->assertTrue(User::query()->whereKey($superAdmin->id)->exists());
        $this->assertTrue(User::query()->whereKey($managerUl->id)->exists());
        $this->assertTrue(User::query()->where('email', 'op1.kolaka@upkendari.co.id')->sole()->is_active);
        $this->assertStringStartsWith('Operator 1', Employee::query()->where('nip', EmployeeSeeder::nip($kolaka, 1))->sole()->name);
    }

    public function test_it_changes_nothing_without_the_wuawua_unit(): void
    {
        $this->seedAccessControl();
        Unit::factory()->create(['code' => 'PLTD-KOLAKA']);

        $this->seed(WuawuaStaffSeeder::class);

        $this->assertSame(0, Employee::query()->count());
    }
}
