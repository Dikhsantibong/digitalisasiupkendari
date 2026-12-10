<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * TL Pemeliharaan, TL Operasi & TL K3 PLTD Wua-Wua (user, 2026-12-11): one
 * account and one Master Pegawai row each, added without touching others.
 */
class WuawuaTeamLeaderAccountsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_10_220329_seed_pltd_wua_wua_team_leader_accounts.php'))->up();
    }

    public function test_it_adds_the_three_team_leader_accounts_and_employees_idempotently(): void
    {
        $this->seedAccessControl();
        $wuawua = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua']);
        $existing = Employee::factory()->create(['unit_id' => $wuawua->id, 'name' => 'Pegawai Lama']);

        $this->migrate();
        $this->migrate();

        foreach ([
            'tl.har.wuawua@upkendari.co.id' => [RoleName::TeamLeaderPemeliharaan, 'Team Leader Pemeliharaan', 'pemeliharaan'],
            'tl.ops.wuawua@upkendari.co.id' => [RoleName::TeamLeaderOperasi, 'Team Leader Operasi', 'operasi'],
            'tl.k3.wuawua@upkendari.co.id' => [RoleName::TeamLeaderK3, 'Team Leader K3 & Keamanan', 'k3'],
        ] as $email => [$role, $position, $division]) {
            $user = User::query()->where('email', $email)->sole();
            $this->assertTrue($user->is_active);
            $this->assertTrue(Hash::check('password', $user->password));
            $this->assertSame(1, $user->roleAssignments()->count());
            $this->assertTrue($user->hasRole($role->value));

            $employee = Employee::query()->where('user_id', $user->id)->sole();
            $this->assertSame($wuawua->id, $employee->unit_id);
            $this->assertSame($position, $employee->position);
            $this->assertSame($division, $employee->division);
            $this->assertTrue($employee->is_active);
        }

        $this->assertSame(4, Employee::query()->where('unit_id', $wuawua->id)->count());
        $this->assertTrue($existing->fresh()->is_active);
    }
}
