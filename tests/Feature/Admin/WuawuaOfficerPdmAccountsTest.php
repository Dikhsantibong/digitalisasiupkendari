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
 * Officer CBM, PDM & MATLEV PLTD Wua-Wua (user, 2026-12-11): five accounts
 * and Master Pegawai rows, added without touching others.
 */
class WuawuaOfficerPdmAccountsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_11_020159_seed_pltd_wua_wua_officer_pdm_accounts.php'))->up();
    }

    public function test_it_adds_the_five_officer_accounts_and_employees_idempotently(): void
    {
        $this->seedAccessControl();
        $wuawua = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua']);
        $existing = Employee::factory()->create(['unit_id' => $wuawua->id, 'name' => 'Pegawai Lama']);

        $this->migrate();
        $this->migrate();

        foreach ([
            'agung-saputra' => '9926214KDN',
            'triono' => '9226212KDN',
            'ikbal-patappoi' => '8626211KDN',
            'lathifah-zahrani-madjid' => '0326215KDN',
            'rahma-yulia-umar' => '0026213KDN',
        ] as $account => $nip) {
            $user = User::query()->where('email', "{$account}.wuawua@upkendari.co.id")->sole();
            $this->assertTrue($user->is_active);
            $this->assertTrue(Hash::check('password', $user->password));
            $this->assertSame(1, $user->roleAssignments()->count());
            $this->assertTrue($user->hasRole(RoleName::KoordinatorPdm->value));

            $employee = Employee::query()->where('nip', $nip)->sole();
            $this->assertSame([$wuawua->id, $user->id, 'Officer CBM, PDM & MATLEV', 'pdm', true], [$employee->unit_id, $employee->user_id, $employee->position, $employee->division, $employee->is_active]);
        }

        $this->assertSame(6, Employee::query()->where('unit_id', $wuawua->id)->count());
        $this->assertTrue($existing->fresh()->is_active);
    }

    public function test_it_adds_the_additional_officer_accounts_without_nip_idempotently(): void
    {
        $this->seedAccessControl();
        $wuawua = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua']);
        $existingWithoutNip = Employee::factory()->create([
            'unit_id' => $wuawua->id,
            'name' => 'Pegawai Tanpa NIP',
            'nip' => null,
        ]);

        $migration = require database_path('migrations/2026_12_14_022311_seed_additional_pltd_wua_wua_officer_pdm_accounts.php');
        $migration->up();
        $migration->up();

        foreach ([
            'annisa-putri-amalia' => 'Annisa Putri Amalia',
            'drajat-fadillah' => 'Drajat Fadillah',
        ] as $account => $name) {
            $user = User::query()->where('email', "{$account}.wuawua@upkendari.co.id")->sole();
            $this->assertSame($name, $user->name);
            $this->assertNull($user->employee_id);
            $this->assertTrue($user->is_active);
            $this->assertTrue(Hash::check('password', $user->password));
            $this->assertSame(1, $user->roleAssignments()->count());
            $this->assertTrue($user->hasRole(RoleName::KoordinatorPdm->value));

            $employee = Employee::query()->where('user_id', $user->id)->sole();
            $this->assertNull($employee->nip);
            $this->assertSame(
                [$wuawua->id, $user->id, $name, 'Officer CBM, PDM & MATLEV', 'pdm', true],
                [$employee->unit_id, $employee->user_id, $employee->name, $employee->position, $employee->division, $employee->is_active],
            );
        }

        $this->assertSame(3, Employee::query()->where('unit_id', $wuawua->id)->count());
        $this->assertTrue($existingWithoutNip->fresh()->is_active);
    }
}
