<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Models\Machine;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperasiPatrolCheckTemplate;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PatrolCheckLangaraTemplateTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    public function test_pltd_langara_template_has_all_14_components_and_45_items_and_loads_in_patrol_check_and_pdf(): void
    {
        $this->seedAccessControl();

        $template = OperasiPatrolCheckTemplate::query()->where('code', 'pltd-langara')->sole();

        $this->assertSame('PLTD Langara', $template->name);
        $this->assertSame('monthly', $template->resolvedFormat());
        $this->assertFalse($template->is_default);

        $items = $template->resolvedItems();
        $this->assertCount(45, $items);

        $this->assertSame(['system' => '1. Generator', 'peralatan' => 'Getaran'], $items[0]);
        $this->assertSame(['system' => '5. Exciter', 'peralatan' => 'Tahanan Isolasi'], $items[10]);
        $this->assertSame(['system' => '6. Carter dan atau Block Mesin', 'peralatan' => 'Kebocoran Air Pendingin'], $items[16]);
        $this->assertSame(['system' => '9. Turbo Charger', 'peralatan' => 'Kondisi Minyak Pelumas'], $items[27]);
        $this->assertSame(['system' => '13. Air Intake', 'peralatan' => 'Strainer/Filter Udara'], $items[42]);
        $this->assertSame(['system' => '14. Pipa BBM', 'peralatan' => 'Kebersihan'], $items[44]);

        $unit = Unit::factory()->create([
            'code' => 'PLTD-LANGARA',
            'name' => 'PLTD Langara',
            'is_active' => true,
        ]);
        $machine = Machine::factory()->forUnit($unit)->create([
            'name' => 'CUMMINS #1',
            'is_active' => true,
            'patrol_check_template_id' => $template->id,
        ]);
        $operator = $this->userWithRole(RoleName::Operator, $unit);

        $this->actingAs($operator)
            ->get(route('operasi.input.patrol-check-mesin.index', [
                'unit_id' => $unit->id,
                'year' => 2026,
                'month' => 12,
                'machine_id' => $machine->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('patrol_format', 'monthly')
                ->has('items', 45)
                ->where('items.0.system', '1. Generator')
                ->where('items.0.peralatan', 'Getaran')
                ->where('items.44.system', '14. Pipa BBM')
                ->where('items.44.peralatan', 'Kebersihan'));

        $pdfResponse = $this->actingAs($operator)->get(route('operasi.input.patrol-check-mesin.pdf', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'machine_id' => $machine->id,
        ]));
        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));

        // Saved historical months keep their own saved rows intact.
        OperasiPatrolCheckMesin::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $machine->id,
            'nama_mesin' => $machine->name,
            'year' => 2026,
            'month' => 11,
            'format' => OperasiPatrolCheckMesin::FORMAT_MONTHLY,
            'items' => [['no' => 1, 'system' => 'OLD', 'peralatan' => 'Old Row', 'checks' => []]],
        ]);

        $this->actingAs($operator)
            ->get(route('operasi.input.patrol-check-mesin.index', [
                'unit_id' => $unit->id,
                'year' => 2026,
                'month' => 11,
                'machine_id' => $machine->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('items', 1)
                ->where('items.0.peralatan', 'Old Row'));

        // Other templates stay untouched.
        $default = OperasiPatrolCheckTemplate::default();
        $this->assertNotNull($default);
        $this->assertSame('cummins-containerized', $default->code);
        $this->assertTrue($default->is_default);
        $this->assertCount(25, OperasiPatrolCheckTemplate::query()->where('code', 'poasia-checklist')->sole()->resolvedItems());
        $this->assertCount(51, OperasiPatrolCheckTemplate::query()->where('code', 'mak-pltd-wua-wua')->sole()->resolvedItems());
    }

    public function test_migration_assigns_only_pltd_langara_machines_without_touching_other_units(): void
    {
        $defaultTemplate = OperasiPatrolCheckTemplate::default();
        $this->assertNotNull($defaultTemplate);

        $langara = Unit::factory()->create([
            'code' => 'PLTD-LANGARA',
            'name' => 'PLTD Langara',
            'is_active' => true,
        ]);
        $langaraNullMachine = Machine::factory()->forUnit($langara)->create([
            'name' => 'CUMMINS #1',
            'is_active' => true,
            'patrol_check_template_id' => null,
        ]);
        $langaraDefaultMachine = Machine::factory()->forUnit($langara)->create([
            'name' => 'MAN #1',
            'is_active' => true,
            'patrol_check_template_id' => $defaultTemplate->id,
        ]);

        $otherUnit = Unit::factory()->create([
            'code' => 'PLTM-LANGARA',
            'name' => 'PLTM Langara',
            'is_active' => true,
        ]);
        $otherMachine = Machine::factory()->forUnit($otherUnit)->create([
            'name' => 'Unit #1 — PLTM Langara',
            'is_active' => true,
            'patrol_check_template_id' => null,
        ]);

        $migration = require database_path('migrations/2026_12_17_231500_create_pltd_langara_patrol_check_template.php');
        $migration->up();

        $templates = OperasiPatrolCheckTemplate::query()->where('code', 'pltd-langara')->get();
        $this->assertCount(1, $templates);
        $template = $templates->firstOrFail();

        $this->assertSame($template->id, $langaraNullMachine->fresh()->patrol_check_template_id);
        $this->assertSame($template->id, $langaraDefaultMachine->fresh()->patrol_check_template_id);
        $this->assertNull($otherMachine->fresh()->patrol_check_template_id);
    }
}
