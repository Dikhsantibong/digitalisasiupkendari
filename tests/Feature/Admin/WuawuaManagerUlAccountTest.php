<?php

namespace Tests\Feature\Admin;

use App\Enums\EmployeePosition;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Reports\ReportSignatories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Manager UL PLTD Wua-Wua (user, 2026-12-11): same access as the Manager UL of
 * UL PLTD Poasia — role manager_ul on the UL — plus a Master Pegawai row.
 */
class WuawuaManagerUlAccountTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_10_231437_seed_ul_pltd_wua_wua_manager_account.php'))->up();
    }

    public function test_it_adds_the_manager_ul_account_and_employee_idempotently(): void
    {
        $this->seedAccessControl();
        $poasiaUl = ServiceUnit::factory()->create(['code' => 'UL-POASIA', 'slug' => 'ul-pltd-poasia', 'name' => 'UL PLTD Poasia']);
        $wuawuaUl = ServiceUnit::factory()->create(['code' => 'UL-WUA WUA', 'slug' => 'ul-pltd-wua-wua', 'name' => 'UL PLTD Wua Wua']);
        $wuawua = Unit::factory()->forServiceUnit($wuawuaUl)->create(['code' => 'PLTD-WUAWUA', 'is_active' => true]);
        $poasiaManager = $this->userWithRole(RoleName::ManagerUl, $poasiaUl);

        $this->migrate();
        $this->migrate();

        $user = User::query()->where('email', 'mgr.wuawua@upkendari.co.id')->sole();
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertSame(1, $user->roleAssignments()->count());
        $this->assertSame($wuawuaUl->id, $user->roleAssignments()->sole()->service_unit_id);
        $this->assertTrue($user->hasRole(RoleName::ManagerUl->value));
        $this->assertTrue($user->canAccessUnit($wuawua));

        // Same permissions as the Manager UL Poasia.
        foreach (PermissionName::cases() as $permission) {
            $this->assertSame($poasiaManager->hasPermissionTo($permission), $user->hasPermissionTo($permission), $permission->value);
        }

        $employee = Employee::query()->where('user_id', $user->id)->sole();
        $this->assertSame($wuawuaUl->id, $employee->service_unit_id);
        $this->assertSame(EmployeePosition::ManagerUl->value, $employee->position);
        $this->assertSame($employee->id, app(ReportSignatories::class)->holder($wuawua, EmployeePosition::ManagerUl)?->id);
    }

    public function test_an_existing_manager_ul_employee_is_kept_and_linked(): void
    {
        $this->seedAccessControl();
        $wuawuaUl = ServiceUnit::factory()->create(['code' => 'UL-WUA WUA', 'slug' => 'ul-pltd-wua-wua']);
        $existing = Employee::factory()->create(['service_unit_id' => $wuawuaUl->id, 'unit_id' => null, 'user_id' => null, 'name' => 'Abdul Rahman', 'position' => EmployeePosition::ManagerUl->value, 'is_active' => true]);

        $this->migrate();

        $user = User::query()->where('email', 'mgr.wuawua@upkendari.co.id')->sole();
        $this->assertSame('Abdul Rahman', $user->name);
        $this->assertSame($user->id, $existing->fresh()->user_id);
        $this->assertSame(1, Employee::query()->where('service_unit_id', $wuawuaUl->id)->count());
    }
}
