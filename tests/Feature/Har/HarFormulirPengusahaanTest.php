<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Formulir & shared inputs of Pemeliharaan. The 13 technical formulir moved to
 * the PdM module on 2026-12-03 (see Tests\Feature\Pdm\PdmFormulirTest); the
 * Koordinator's Daily Meeting, Logbook Mutasi & LH-05 stay here.
 */
class HarFormulirPengusahaanTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
    }

    public function test_the_koordinator_formulir_stay_in_pemeliharaan(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);

        $this->assertFalse(app('router')->has('har.formulir.prelube-test.index'));
        $this->assertFalse(app('router')->has('har.pengusahaan.prelube-test.index'));

        // Daily Meeting, Logbook Mutasi & LH-05 stay with the Koordinator.
        $this->actingAs($koordinator)->get(route('har.formulir.index'))->assertOk();
        $this->actingAs($koordinator)->get(route('har.formulir.daily-meeting.index', ['unit_id' => $this->unit->id]))->assertOk();
        $this->actingAs($koordinator)->get(route('har.formulir.logbook-mutasi.index', ['unit_id' => $this->unit->id]))->assertOk();
        $this->actingAs($koordinator)->get(route('har.formulir.laporan-gangguan.index', ['unit_id' => $this->unit->id]))->assertOk();
    }

    public function test_work_order_and_service_request_are_shared_by_both_accesses(): void
    {
        $query = ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026];

        foreach ([RoleName::KoordinatorPemeliharaan, RoleName::TeamLeaderPemeliharaan, RoleName::StafPemeliharaan] as $role) {
            $user = $this->userWithRole($role, $this->unit);

            foreach (['har.input.work-order.index', 'har.input.service-request.index'] as $name) {
                $this->actingAs($user)->get(route($name, $query))
                    ->assertOk()
                    ->assertInertia(fn (AssertableInertia $page) => $page->where('can_write', true));
            }
        }

        $operasi = $this->userWithRole(RoleName::StafOperasi, $this->unit);
        $this->actingAs($operasi)->get(route('har.input.work-order.index', $query))->assertForbidden();
    }
}
