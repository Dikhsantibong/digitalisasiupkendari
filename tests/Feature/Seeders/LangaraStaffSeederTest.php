<?php

namespace Tests\Feature\Seeders;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\LangaraStaffSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LangaraStaffSeederTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_seeder_replaces_only_pltd_langara_accounts_and_preserves_other_accounts(): void
    {
        $this->seedAccessControl();

        $langara = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara']);
        $wuawua = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua']);

        // Old demo accounts strictly on PLTD Langara (must be deleted).
        $oldOp = $this->userWithRole(RoleName::Operator, $langara, ['email' => 'op1.langara@upkendari.co.id']);
        Employee::factory()->create([
            'unit_id' => $langara->id,
            'user_id' => $oldOp->id,
            'nip' => 'PLTD-LANGARA-PEG-001',
            'position' => 'Operator',
            'is_active' => true,
        ]);

        // Accounts outside PLTD Langara + Super Admin + Manager UL + multi-unit (must NEVER be deleted).
        $otherUnitUser = $this->userWithRole(RoleName::Operator, $wuawua, ['email' => 'op.wuawua@upkendari.co.id']);
        $otherEmployee = Employee::factory()->create([
            'unit_id' => $wuawua->id,
            'user_id' => $otherUnitUser->id,
            'nip' => 'WUAWUA-001',
            'position' => 'Operator',
            'is_active' => true,
        ]);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin, null, ['email' => 'superadmin@upkendari.co.id']);
        $multiUnitUser = $this->userWithRole(RoleName::Operator, $langara, ['email' => 'multi.unit@upkendari.co.id']);
        $multiUnitUser->assignRole(Role::query()->where('name', RoleName::Operator->value)->firstOrFail(), $wuawua);

        $this->seed(LangaraStaffSeeder::class);
        // Verify idempotency on second run.
        $this->seed(LangaraStaffSeeder::class);

        $this->assertDatabaseMissing('users', ['id' => $oldOp->id]);
        $this->assertDatabaseMissing('employees', ['nip' => 'PLTD-LANGARA-PEG-001']);

        $this->assertDatabaseHas('users', ['id' => $otherUnitUser->id]);
        $this->assertDatabaseHas('employees', ['id' => $otherEmployee->id]);
        $this->assertDatabaseHas('users', ['id' => $superAdmin->id]);
        $this->assertDatabaseHas('users', ['id' => $multiUnitUser->id]);

        $this->assertSame(23, Employee::query()->where('unit_id', $langara->id)->count());

        $leaderC = User::query()->where('email', 'wandiperdanab@gmail.com')->firstOrFail();
        $this->assertSame('7026075KDN', $leaderC->employee_id);
        $this->assertSame('085210606056', $leaderC->phone);
        $this->assertTrue($leaderC->hasRole(RoleName::Operator, $langara));
        $this->assertSame('C', $leaderC->employee->regu);
        $this->assertTrue($leaderC->employee->is_shift_leader);

        $fuel1 = User::query()->where('email', 'naufalrakanb@gmail.com')->firstOrFail();
        $fuel2 = User::query()->where('email', 'winaldijuliansyah@gmail.com')->firstOrFail();
        $this->assertTrue($fuel1->hasRole(RoleName::KoordinatorFuelFacility, $langara));
        $this->assertTrue($fuel2->hasRole(RoleName::KoordinatorFuelFacility, $langara));
        $this->assertSame('fuel_facility', $fuel1->employee->division);
        $this->assertSame('fuel_facility', $fuel2->employee->division);

        $harlist = User::query()->where('email', 'muzuhira09@gmail.com')->firstOrFail();
        $this->assertTrue($harlist->hasRole(RoleName::Harlist, $langara));
        $this->assertSame('pemeliharaan', $harlist->employee->division);
    }
}
