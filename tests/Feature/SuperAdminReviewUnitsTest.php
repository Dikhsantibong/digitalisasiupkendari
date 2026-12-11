<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Super Admin phone review shell (user, 2026-12-11): the active units its
 * Unit · Bulan · Tahun bar switches between are shared only with the Super Admin.
 */
class SuperAdminReviewUnitsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_the_super_admin_gets_every_active_unit(): void
    {
        $poasia = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $wuawua = Unit::factory()->create(['name' => 'PLTD Wua-Wua', 'is_active' => true]);
        Unit::factory()->create(['name' => 'PLTD Nonaktif', 'is_active' => false]);

        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('reviewUnits', [
                ['id' => $poasia->id, 'name' => 'PLTD Poasia'],
                ['id' => $wuawua->id, 'name' => 'PLTD Wua-Wua'],
            ]));
    }

    public function test_other_accounts_get_no_review_units(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('reviewUnits', null));
    }
}
