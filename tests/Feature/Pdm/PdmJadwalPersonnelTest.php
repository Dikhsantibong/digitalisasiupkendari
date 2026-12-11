<?php

namespace Tests\Feature\Pdm;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\PdmJadwal5s5r;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * PdM jadwal names come only from the unit's PdM personnel (user, 2026-12-11):
 * the PIC of the Jadwal Program 5S5R PdM lists no Pemeliharaan / Operasi staff.
 */
class PdmJadwalPersonnelTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_the_5s5r_pic_choices_are_only_pdm_personnel_plus_a_saved_pic(): void
    {
        $this->seedAccessControl();
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $pic = Employee::factory()->forUnit($unit)->create(['name' => 'Laode PIC', 'position' => 'PIC PDM', 'division' => 'pdm', 'is_active' => true]);
        $officer = Employee::factory()->forUnit($unit)->create(['name' => 'Agung Officer', 'position' => 'Officer CBM, PDM & MATLEV', 'division' => 'pdm', 'is_active' => true]);
        $harmes = Employee::factory()->forUnit($unit)->create(['name' => 'Andi Harmes', 'position' => 'Harmes', 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Dodi Operator', 'position' => 'Operator', 'is_active' => true]);

        $page = fn (int $month) => $this->actingAs($user)->get(route('pdm.jadwal.program-5s-5r.index', ['unit_id' => $unit->id, 'month' => $month, 'year' => 2026]));

        $page(12)->assertOk()->assertInertia(fn ($p) => $p
            ->has('options.employees', 2)
            ->where('options.employees.0.id', $pic->id)
            ->where('options.employees.1.id', $officer->id));

        // A month saved earlier with a Pemeliharaan PIC keeps showing that name.
        PdmJadwal5s5r::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 11, 'no_urut' => 1, 'employee_id' => $harmes->id, 'uraian' => 'RINGKAS (SEIRI)', 'rencana' => [], 'realisasi' => [], 'target' => 4, 'sort_order' => 0]);
        $page(11)->assertOk()->assertInertia(fn ($p) => $p
            ->has('options.employees', 3)
            ->where('options.employees.2.id', $harmes->id));
    }

    public function test_a_new_5s5r_month_starts_with_one_pelaksana_row_targeted_once_a_week(): void
    {
        $this->seedAccessControl();
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        $this->actingAs($user)->get(route('pdm.jadwal.program-5s-5r.index', ['unit_id' => $unit->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('rows', 1)
                ->where('rows.0.uraian', 'OFFICER PdM & Matlev')
                ->where('rows.0.target', 5));

        // A month saved earlier keeps its own rows.
        PdmJadwal5s5r::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 10, 'no_urut' => 1, 'uraian' => 'RINGKAS (SEIRI)', 'rencana' => [], 'realisasi' => [], 'target' => 4, 'sort_order' => 0]);
        $this->actingAs($user)->get(route('pdm.jadwal.program-5s-5r.index', ['unit_id' => $unit->id, 'month' => 10, 'year' => 2026]))
            ->assertInertia(fn ($p) => $p->has('rows', 1)->where('rows.0.uraian', 'RINGKAS (SEIRI)'));
    }
}
