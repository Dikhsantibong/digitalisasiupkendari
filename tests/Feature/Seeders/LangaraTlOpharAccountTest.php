<?php

namespace Tests\Feature\Seeders;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Enums\UnitTlStructure;
use App\Models\Employee;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LangaraTlOpharAccountTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_migration_creates_tl_ophar_account_and_employee_for_pltd_langara_idempotently(): void
    {
        $this->seedAccessControl();

        $langara = Unit::factory()->create([
            'code' => 'PLTD-LANGARA',
            'name' => 'PLTD Langara',
            'tl_structure' => UnitTlStructure::Ophar->value,
            'is_active' => true,
        ]);

        $pltmLangara = Unit::factory()->create([
            'code' => 'PLTM-LANGARA',
            'name' => 'PLTM Langara',
            'tl_structure' => UnitTlStructure::Ophar->value,
            'is_active' => true,
        ]);

        $migration = require database_path('migrations/2026_12_17_233500_seed_tl_ophar_pltd_langara_account.php');
        $migration->up();
        $migration->up();

        $users = User::query()->where('email', 'tl.ophar.langara@upkendari.co.id')->get();
        $this->assertCount(1, $users);
        $user = $users->firstOrFail();

        $this->assertSame('INDRA MULYADI', $user->name);
        $this->assertSame(EmployeePosition::TeamLeaderOphar->value, $user->position);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('password', (string) $user->password));

        $this->assertTrue($user->hasRole(RoleName::TeamLeaderOphar));
        $this->assertTrue($user->canAccessUnit($langara));
        $this->assertFalse($user->canAccessUnit($pltmLangara));

        $employees = Employee::query()->where('unit_id', $langara->id)->where('user_id', $user->id)->get();
        $this->assertCount(1, $employees);
        $employee = $employees->firstOrFail();

        $this->assertSame('INDRA MULYADI', $employee->name);
        $this->assertSame(EmployeePosition::TeamLeaderOphar->value, $employee->position);
        $this->assertSame('pemeliharaan', $employee->division);
        $this->assertSame("unit:{$langara->id}:Team Leader Ophar", $employee->singleton_key);
        $this->assertTrue($employee->is_active);

        // Re-running after a password change keeps the updated password and avoids duplicates.
        $user->password = Hash::make('custom-secret-123');
        $user->save();

        $migration->up();

        $user->refresh();
        $this->assertTrue(Hash::check('custom-secret-123', (string) $user->password));
        $this->assertCount(1, $user->roleAssignments()->where('unit_id', $langara->id)->get());
        $this->assertCount(1, Employee::query()->where('unit_id', $langara->id)->where('user_id', $user->id)->get());
    }
}
