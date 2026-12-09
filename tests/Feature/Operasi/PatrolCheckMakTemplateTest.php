<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Models\Machine;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperasiPatrolCheckTemplate;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Patrol Check Mesin PLTD Wua-Wua (user, 2026-12-09): the MaK check list as a
 * monthly template; months already saved keep their own rows.
 */
class PatrolCheckMakTemplateTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_a_mak_machine_opens_the_wua_wua_check_list_and_saved_months_keep_their_rows(): void
    {
        $this->seedAccessControl();
        $template = OperasiPatrolCheckTemplate::query()->where('code', 'mak-pltd-wua-wua')->sole();
        $unit = Unit::factory()->create(['name' => 'PLTD Wua-Wua', 'is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'MAK #1', 'is_active' => true, 'patrol_check_template_id' => $template->id]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);

        $this->assertSame('monthly', $template->resolvedFormat());
        $this->assertCount(51, $template->resolvedItems());

        $this->actingAs($operator)->get(route('operasi.input.patrol-check-mesin.index', [
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 12, 'machine_id' => $machine->id,
        ]))->assertOk()->assertInertia(fn ($page) => $page
            ->where('patrol_format', 'monthly')
            ->has('items', 51)
            ->where('items.0.system', '1. CARTER dan atau BLOCK MESIN')
            ->where('items.0.peralatan', 'Getaran')
            ->where('items.50.system', '17. TABUNG UDARA')
            ->where('items.50.peralatan', 'Kebocoran udara'));

        OperasiPatrolCheckMesin::query()->create([
            'unit_id' => $unit->id, 'machine_id' => $machine->id, 'nama_mesin' => $machine->name,
            'year' => 2026, 'month' => 11, 'format' => OperasiPatrolCheckMesin::FORMAT_MONTHLY,
            'items' => [['no' => 1, 'system' => 'OLD', 'peralatan' => 'Old Row', 'checks' => []]],
        ]);
        $this->actingAs($operator)->get(route('operasi.input.patrol-check-mesin.index', [
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 11, 'machine_id' => $machine->id,
        ]))->assertInertia(fn ($page) => $page->has('items', 1)->where('items.0.peralatan', 'Old Row'));

        // The default (Cummins) template is untouched.
        $this->assertTrue(OperasiPatrolCheckTemplate::default()->is_default);
        $this->assertSame('cummins-containerized', OperasiPatrolCheckTemplate::default()->code);
    }
}
