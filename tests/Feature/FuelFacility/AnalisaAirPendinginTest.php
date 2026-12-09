<?php

namespace Tests\Feature\FuelFacility;

use App\Enums\RoleName;
use App\Models\FuelFacilityCoolingWaterAnalysis;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Fuel Facility — Form Analisa Air Pendingin (Make Up / Raw Water), user 2026-12-09.
 */
class AnalisaAirPendinginTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Poasia']);
    }

    public function test_the_koordinator_saves_the_month_and_reads_it_back_with_averages(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorFuelFacility, $this->unit);
        $period = ['unit_id' => $this->unit->id, 'month' => 11, 'year' => 2026];

        $this->actingAs($koordinator)->post(route('fuel-facility.input.analisa-air-pendingin.store'), $period + [
            'readings' => [
                '12' => ['raw_ph' => '7,91', 'raw_tds' => '291', 'raw_conductivity' => '583', 'raw_caco3' => '-', 'makeup_ph' => '8.24'],
                '17' => ['raw_ph' => '8.12', 'keterangan' => ' Sampel sore '],
                '20' => ['raw_ph' => ''],
            ],
        ])->assertSessionHasNoErrors();

        $record = FuelFacilityCoolingWaterAnalysis::query()->sole();
        $this->assertEquals([
            12 => ['raw_ph' => 7.91, 'raw_tds' => 291, 'raw_conductivity' => 583, 'makeup_ph' => 8.24],
            17 => ['raw_ph' => 8.12, 'keterangan' => 'Sampel sore'],
        ], $record->readings);

        $this->actingAs($koordinator)->get(route('fuel-facility.input.analisa-air-pendingin.index', $period))
            ->assertInertia(fn (Assert $page) => $page
                ->component('fuel-facility/input/analisa-air-pendingin/index')
                ->where('days_in_month', 30)
                ->where('averages.raw_ph', 8.02)
                ->where('can_write', true));

        $this->actingAs($koordinator)->get(route('fuel-facility.input.analisa-air-pendingin.pdf', $period))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_bad_values_and_other_roles_are_refused(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorFuelFacility, $this->unit);
        $period = ['unit_id' => $this->unit->id, 'month' => 11, 'year' => 2026];

        $this->actingAs($koordinator)->post(route('fuel-facility.input.analisa-air-pendingin.store'), $period + [
            'readings' => ['3' => ['raw_ph' => '15'], '4' => ['raw_tds' => 'abc'], '31' => ['raw_ph' => '7']],
        ])->assertSessionHasErrors(['readings.3.raw_ph', 'readings.4.raw_tds', 'readings.31']);
        $this->assertSame(0, FuelFacilityCoolingWaterAnalysis::query()->count());

        $this->actingAs($this->userWithRole(RoleName::Operator, $this->unit))
            ->get(route('fuel-facility.input.analisa-air-pendingin.index', $period))->assertForbidden();
    }
}
