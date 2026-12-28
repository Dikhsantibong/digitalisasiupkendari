<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Http\Controllers\Har\LembarController;
use App\Models\HarLembarRow;
use App\Models\HarPatrolCheckTemplate;
use App\Models\Machine;
use App\Models\Unit;
use App\Support\HarLembar\HarLembars;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Template Patrol Check PEMELIHARAAN (user 2026-12-02): PLTD Poasia's own
 * 18-item form; Containerized / other machines keep the default format.
 */
class PatrolCheckTemplateTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->seedAccessControl();
    }

    private function lembarUrl(string $action, array $query = []): string
    {
        return route("har.input.lembar.{$action}", ['lembar' => 'patrol-check-pemeliharaan', ...$query]);
    }

    private function poasia(): HarPatrolCheckTemplate
    {
        return HarPatrolCheckTemplate::query()->where('code', 'pltd-poasia')->firstOrFail();
    }

    /**
     * The required foto patrol of the month and, for a Tidak Normal cell, its foto temuan.
     *
     * @return array<string, mixed>
     */
    private function photos(?int $row = null, string $column = ''): array
    {
        return [
            'evidence_files' => [UploadedFile::fake()->image('patrol.jpg')],
            ...($row === null ? [] : ['finding_files' => [$row => [$column => UploadedFile::fake()->image('temuan.jpg')]]]),
        ];
    }

    public function test_the_migration_seeds_the_default_and_the_poasia_eighteen_item_template(): void
    {
        $default = HarPatrolCheckTemplate::default();
        $this->assertSame('containerized-default', $default->code);
        $this->assertCount(29, $default->items);
        $this->assertCount(5, $default->sections());

        $poasia = $this->poasia();
        $this->assertFalse($poasia->is_default);
        $this->assertSame('URAIAN PEMERIKSAAN', $poasia->item_label);
        $this->assertCount(18, $poasia->items);
        $this->assertSame('Memeriksa kebersihan mesin (lap mesin)', $poasia->items[0]['peralatan']);
        $this->assertSame('Memeriksa kondisi transfer pump BBM & filter ROT', $poasia->items[17]['peralatan']);
    }

    /** PLTD Wua-Wua has its own form (user, 2026-12-11); Poasia and the default stay as they were. */
    public function test_a_wua_wua_machine_gets_its_own_tindakan_perawatan_items(): void
    {
        $wuaWua = HarPatrolCheckTemplate::query()->where('code', 'pltd-wua-wua')->firstOrFail();
        $this->assertFalse($wuaWua->is_default);
        $this->assertCount(18, $wuaWua->items);
        $this->assertSame('Memeriksa kebersihan mesin (lap mesin)', $wuaWua->items[0]['peralatan']);
        $this->assertSame('Periksa kebocoran saluran gas buang', $wuaWua->items[13]['peralatan']);
        $this->assertSame('Memeriksa kondisi transfer pump BBM & filter ROT', $wuaWua->items[17]['peralatan']);
        $this->assertCount(18, $this->poasia()->items);
        $this->assertSame('containerized-default', HarPatrolCheckTemplate::default()->code);

        $unit = Unit::factory()->create(['is_active' => true]);
        [$mak, $other] = Machine::factory()->forUnit($unit)->count(2)->create();
        $mak->update(['har_patrol_check_template_id' => $wuaWua->id]);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026];

        $this->actingAs($user)
            ->get($this->lembarUrl('index', $period + ['machine_id' => $mak->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('rows', 18)
                ->where('rows.0.section', 'tindakan-perawatan')
                ->where('rows.13.fields.peralatan', 'Periksa kebocoran saluran gas buang')
                ->where('lembar.fields.0.label', 'TINDAKAN PERAWATAN'),
            );

        $this->actingAs($user)
            ->get($this->lembarUrl('index', $period + ['machine_id' => $other->id]))
            ->assertInertia(fn ($page) => $page->has('rows', 29));
    }

    public function test_a_poasia_machine_gets_the_eighteen_items_and_other_machines_keep_the_default(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        [$mirrlees, $containerized] = Machine::factory()->forUnit($unit)->count(2)->create();
        $mirrlees->update(['har_patrol_check_template_id' => $this->poasia()->id]);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026];

        $this->actingAs($user)
            ->get($this->lembarUrl('index', $period + ['machine_id' => $mirrlees->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('rows', 18)
                ->where('rows.0.section', 'pemeriksaan')
                ->where('rows.0.fields.peralatan', 'Memeriksa kebersihan mesin (lap mesin)')
                ->where('lembar.fields.0.label', 'URAIAN PEMERIKSAAN'),
            );

        $this->actingAs($user)
            ->get($this->lembarUrl('index', $period + ['machine_id' => $containerized->id]))
            ->assertInertia(fn ($page) => $page
                ->has('rows', 29)
                ->where('rows.0.fields.peralatan', 'Lube Oil Line Pipe')
                ->where('lembar.fields.0.label', 'PERALATAN'),
            );

        // Only the template's own items are saved for the Poasia machine.
        $this->actingAs($user)
            ->post($this->lembarUrl('store'), $period + [
                'machine_id' => $mirrlees->id,
                'rows' => [
                    ['section' => 'pemeriksaan', 'fields' => ['peralatan' => 'Memeriksa warna gas buang mesin'], 'cells' => ['main' => ['d1' => 'N', 'd2' => 'T']]],
                    ['section' => 'fuel', 'fields' => ['peralatan' => 'PT Pump'], 'cells' => ['main' => ['d1' => 'N']]],
                ],
                ...$this->photos(0, 'd2'),
            ])
            ->assertSessionHasNoErrors();

        $saved = HarLembarRow::query()->where('lembar', 'patrol-check-pemeliharaan')->sole();
        $this->assertSame('Memeriksa warna gas buang mesin', $saved->fields['peralatan']);

        $this->actingAs($user)
            ->get($this->lembarUrl('index', $period + ['machine_id' => $mirrlees->id]))
            ->assertInertia(fn ($page) => $page
                ->has('rows', 18)
                ->where('rows.1.cells.main.d2', 'T')
                ->where('summary.rows.0', ['PEMERIKSAAN HARIAN MESIN', 1, 1]),
            );
    }

    public function test_a_month_saved_in_the_old_format_keeps_it_for_a_poasia_machine(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 10, 'year' => 2026, 'machine_id' => $machine->id];

        // Saved before the machine got the Poasia template.
        $this->actingAs($user)
            ->post($this->lembarUrl('store'), $period + ['rows' => [
                ['section' => 'fuel', 'fields' => ['peralatan' => 'PT Pump'], 'cells' => ['main' => ['d3' => 'N']]],
            ], ...$this->photos()])
            ->assertSessionHasNoErrors();

        $machine->update(['har_patrol_check_template_id' => $this->poasia()->id]);

        $this->actingAs($user)
            ->get($this->lembarUrl('index', $period))
            ->assertInertia(fn ($page) => $page
                ->has('rows', 29)
                ->where('lembar.fields.0.label', 'PERALATAN'),
            );

        // Saving that month again keeps the old rows.
        $this->actingAs($user)
            ->post($this->lembarUrl('store'), $period + ['rows' => [
                ['section' => 'fuel', 'fields' => ['peralatan' => 'PT Pump'], 'cells' => ['main' => ['d3' => 'N', 'd4' => 'T']]],
            ], ...$this->photos(0, 'd4')])
            ->assertSessionHasNoErrors();
        $this->assertSame(['d3' => 'N', 'd4' => 'T'], HarLembarRow::query()->where('lembar', 'patrol-check-pemeliharaan')->sole()->cells['main']);

        // A new month uses the Poasia form.
        $this->actingAs($user)
            ->get($this->lembarUrl('index', ['month' => 11] + $period))
            ->assertInertia(fn ($page) => $page->has('rows', 18));

        // The printed sheet follows the same format.
        [, $data] = app(LembarController::class)->pdfView(HarLembars::find('patrol-check-pemeliharaan'), $unit, 11, 2026, $machine->fresh());
        $this->assertSame('URAIAN PEMERIKSAAN', $data['lembar']->fields()[0]['label']);
    }

    public function test_super_admin_manages_templates_and_machine_assignment(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['is_active' => true]);
        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($admin)
            ->get(route('har.patrol-check-template.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('har/patrol-check-template/index')
                ->where('can_manage', true)
                ->has('templates', 4), // default, PLTD Poasia, PLTD Wua-Wua, PLTD Langara
            );

        $this->actingAs($admin)
            ->post(route('har.patrol-check-template.store'), ['name' => 'PLTD Kolaka', 'copy_from' => $this->poasia()->id])
            ->assertRedirect();
        $copy = HarPatrolCheckTemplate::query()->where('name', 'PLTD Kolaka')->sole();
        $this->assertCount(18, $copy->items);

        $this->actingAs($admin)
            ->put(route('har.patrol-check-template.update', $copy), [
                'name' => 'PLTD Kolaka',
                'item_label' => 'URAIAN',
                'items' => [
                    ['key' => 'pemeriksaan', 'system' => 'PEMERIKSAAN HARIAN MESIN', 'peralatan' => 'Cek oli'],
                    ['key' => '', 'system' => 'KELISTRIKAN', 'peralatan' => 'Cek battery'],
                ],
                'machine_ids' => [$machine->id],
            ])
            ->assertSessionHasNoErrors();

        $copy->refresh();
        $this->assertSame('kelistrikan', $copy->items[1]['key']);
        $this->assertSame($copy->id, $machine->fresh()->har_patrol_check_template_id);

        $this->actingAs($admin)->delete(route('har.patrol-check-template.destroy', $copy))->assertRedirect();
        $this->assertNull($machine->fresh()->har_patrol_check_template_id);
        $this->actingAs($admin)
            ->delete(route('har.patrol-check-template.destroy', HarPatrolCheckTemplate::default()))
            ->assertStatus(422);
    }

    public function test_pemeliharaan_staff_only_view_templates_and_others_are_forbidden(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);

        $this->actingAs($koordinator)
            ->get(route('har.patrol-check-template.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can_manage', false));
        $this->actingAs($koordinator)
            ->post(route('har.patrol-check-template.store'), ['name' => 'X'])
            ->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->get(route('har.patrol-check-template.index'))
            ->assertForbidden();
    }

    public function test_wua_wua_alignment_migration_converts_legacy_saved_months_and_default_assigned_machines_without_affecting_other_units(): void
    {
        $wuaWuaTemplate = HarPatrolCheckTemplate::query()->where('code', 'pltd-wua-wua')->firstOrFail();
        $defaultTemplate = HarPatrolCheckTemplate::default();

        $wuaWuaUnit = Unit::factory()->create([
            'code' => 'PLTD-WUAWUA',
            'name' => 'PLTD Wua - Wua',
            'is_active' => true,
        ]);
        $mak1 = Machine::factory()->forUnit($wuaWuaUnit)->create([
            'name' => 'MAK #1',
            'har_patrol_check_template_id' => $defaultTemplate->id,
            'is_active' => true,
        ]);
        $mak2 = Machine::factory()->forUnit($wuaWuaUnit)->create([
            'name' => 'MAK #2',
            'har_patrol_check_template_id' => null,
            'is_active' => true,
        ]);

        $otherUnit = Unit::factory()->create([
            'code' => 'PLTD-POASIA-C',
            'name' => 'PLTD Poasia Containerized',
            'is_active' => true,
        ]);
        $otherMachine = Machine::factory()->forUnit($otherUnit)->create([
            'name' => 'CONTAINER #1',
            'har_patrol_check_template_id' => $defaultTemplate->id,
            'is_active' => true,
        ]);

        $wuaWuaUser = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $wuaWuaUnit);
        $otherUser = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $otherUnit);

        // Save Dec 2026 in the old 29-item default format on both MAK #2 (before template assignment) and the Containerized unit.
        $legacyRows = [
            ['section' => 'lubricating', 'fields' => ['peralatan' => 'Lube Oil Line Pipe'], 'cells' => ['main' => ['d10' => 'N', 'd11' => 'N']]],
            ['section' => 'electrical', 'fields' => ['peralatan' => 'Battery'], 'cells' => ['main' => ['d10' => 'N', 'd11' => 'T']]],
        ];

        $this->actingAs($wuaWuaUser)->post($this->lembarUrl('store'), [
            'unit_id' => $wuaWuaUnit->id,
            'month' => 12,
            'year' => 2026,
            'machine_id' => $mak2->id,
            'rows' => $legacyRows,
            ...$this->photos(1, 'd11'),
        ])->assertSessionHasNoErrors();

        // Simulate the earlier migration having assigned pltd-wua-wua to MAK #2 after Dec 10 was already saved.
        $mak2->update(['har_patrol_check_template_id' => $wuaWuaTemplate->id]);

        $this->actingAs($otherUser)->post($this->lembarUrl('store'), [
            'unit_id' => $otherUnit->id,
            'month' => 12,
            'year' => 2026,
            'machine_id' => $otherMachine->id,
            'rows' => $legacyRows,
            ...$this->photos(1, 'd11'),
        ])->assertSessionHasNoErrors();

        $migration = require database_path('migrations/2026_12_15_003000_align_pltd_wua_wua_patrol_check_to_wua_wua_template.php');
        $migration->up();
        // Verify idempotency on second run.
        $migration->up();

        $this->assertSame($wuaWuaTemplate->id, $mak1->fresh()->har_patrol_check_template_id);
        $this->assertSame($wuaWuaTemplate->id, $mak2->fresh()->har_patrol_check_template_id);
        $this->assertSame($defaultTemplate->id, $otherMachine->fresh()->har_patrol_check_template_id);

        // MAK #2 Dec 2026 now renders the 18-item PLTD Wua-Wua format with saved N & T preserved.
        $this->actingAs($wuaWuaUser)
            ->get($this->lembarUrl('index', ['unit_id' => $wuaWuaUnit->id, 'month' => 12, 'year' => 2026, 'machine_id' => $mak2->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('rows', 18)
                ->where('rows.0.section', 'tindakan-perawatan')
                ->where('lembar.fields.0.label', 'TINDAKAN PERAWATAN')
                ->where('rows.0.cells.main.d10', 'N')
                ->where('rows.14.fields.peralatan', 'Memeriksa tegangan & kondisi battery')
                ->where('rows.14.cells.main.d11', 'T')
            );

        // Other units (e.g. PLTD Poasia Containerized) stay completely untouched in their 29-item default format.
        $this->actingAs($otherUser)
            ->get($this->lembarUrl('index', ['unit_id' => $otherUnit->id, 'month' => 12, 'year' => 2026, 'machine_id' => $otherMachine->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('rows', 29)
                ->where('lembar.fields.0.label', 'PERALATAN')
            );
    }

    /** PLTD Langara uses a copy of the PLTD Wua-Wua items (user, 2026-12-21); PLTM Langara and saved months stay as they were. */
    public function test_pltd_langara_machines_get_a_copy_of_the_wua_wua_items(): void
    {
        $wuaWua = HarPatrolCheckTemplate::query()->where('code', 'pltd-wua-wua')->firstOrFail();
        $langara = HarPatrolCheckTemplate::query()->where('code', 'pltd-langara')->firstOrFail();
        $this->assertNotSame($wuaWua->id, $langara->id);
        $this->assertFalse($langara->is_default);
        $this->assertSame($wuaWua->items, $langara->items);
        $this->assertSame($wuaWua->item_label, $langara->item_label);
        $this->assertSame('containerized-default', HarPatrolCheckTemplate::default()->code);

        $default = HarPatrolCheckTemplate::default();
        $pltd = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara', 'is_active' => true]);
        $pltm = Unit::factory()->create(['code' => 'PLTM-LANGARA', 'name' => 'PLTM Langara', 'is_active' => true]);
        $cummins = Machine::factory()->forUnit($pltd)->create(['name' => 'CUMMINS #1', 'har_patrol_check_template_id' => null]);
        $man = Machine::factory()->forUnit($pltd)->create(['name' => 'MAN #1', 'har_patrol_check_template_id' => $default->id]);
        $hydro = Machine::factory()->forUnit($pltm)->create(['name' => 'Unit #1', 'har_patrol_check_template_id' => null]);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $pltd);

        // A month saved before (default format) keeps its 29 items after the switch.
        HarLembarRow::query()->create([
            'unit_id' => $pltd->id, 'lembar' => 'patrol-check-pemeliharaan', 'year' => 2026, 'month' => 11,
            'subject' => (string) $cummins->id, 'section' => 'fuel', 'sort_order' => 0,
            'fields' => ['peralatan' => 'PT Pump'], 'cells' => ['main' => ['d1' => 'N']],
        ]);

        $migration = require database_path('migrations/2026_12_21_033543_create_har_pltd_langara_patrol_check_template.php');
        $migration->up();

        $this->assertSame(1, HarPatrolCheckTemplate::query()->where('code', 'pltd-langara')->count());
        $this->assertSame($langara->id, $cummins->fresh()->har_patrol_check_template_id);
        $this->assertSame($langara->id, $man->fresh()->har_patrol_check_template_id);
        $this->assertNull($hydro->fresh()->har_patrol_check_template_id);

        $this->actingAs($user)
            ->get($this->lembarUrl('index', ['unit_id' => $pltd->id, 'month' => 12, 'year' => 2026, 'machine_id' => $cummins->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('rows', 18)
                ->where('rows.0.section', 'tindakan-perawatan')
                ->where('rows.0.fields.peralatan', 'Memeriksa kebersihan mesin (lap mesin)')
                ->where('rows.17.fields.peralatan', 'Memeriksa kondisi transfer pump BBM & filter ROT'));

        $this->actingAs($user)
            ->get($this->lembarUrl('index', ['unit_id' => $pltd->id, 'month' => 11, 'year' => 2026, 'machine_id' => $cummins->id]))
            ->assertInertia(fn ($page) => $page->has('rows', 29));
    }

    /** Saved PLTD Langara months move to the new 18 items, every filled day "N" (user, 2026-12-21); other units are untouched. */
    public function test_saved_pltd_langara_months_move_to_the_new_items_as_normal(): void
    {
        Storage::fake('local');
        $langaraTemplate = HarPatrolCheckTemplate::query()->where('code', 'pltd-langara')->firstOrFail();
        $pltd = Unit::factory()->create(['code' => 'PLTD-LANGARA', 'name' => 'PLTD Langara', 'is_active' => true]);
        $other = Unit::factory()->create(['code' => 'PLTD-LAIN', 'is_active' => true]);
        $machine = Machine::factory()->forUnit($pltd)->create(['har_patrol_check_template_id' => $langaraTemplate->id]);
        $otherMachine = Machine::factory()->forUnit($other)->create();
        $legacy = fn (Unit $unit, Machine $m, string $section, string $peralatan, int $order, array $main): HarLembarRow => HarLembarRow::query()->create([
            'unit_id' => $unit->id, 'lembar' => 'patrol-check-pemeliharaan', 'year' => 2026, 'month' => 11,
            'subject' => (string) $m->id, 'section' => $section, 'sort_order' => $order,
            'fields' => ['peralatan' => $peralatan], 'cells' => ['main' => $main],
        ]);
        $legacy($pltd, $machine, 'lubricating', 'Lube Oil Line Pipe', 0, ['d1' => 'N', 'd2' => 'N']);
        $legacy($pltd, $machine, 'electrical', 'Battery', 1, ['d1' => 'N', 'd3' => 'N', 'd4' => '']);
        $legacy($other, $otherMachine, 'fuel', 'PT Pump', 0, ['d1' => 'N']);

        $migration = require database_path('migrations/2026_12_21_035623_align_pltd_langara_patrol_check_pemeliharaan_rows_to_new_template.php');
        $migration->up();
        $migration->up();

        $rows = HarLembarRow::query()->where('unit_id', $pltd->id)->orderBy('sort_order')->get();
        $this->assertCount(18, $rows);
        $this->assertTrue($rows->every(fn (HarLembarRow $row): bool => $row->section === 'tindakan-perawatan'
            && $row->cells['main'] === ['d1' => 'N', 'd2' => 'N', 'd3' => 'N']));
        $this->assertSame('Memeriksa kebersihan mesin (lap mesin)', $rows[0]->fields['peralatan']);
        $this->assertSame('PT Pump', HarLembarRow::query()->where('unit_id', $other->id)->sole()->fields['peralatan']);
        $this->assertCount(1, Storage::disk('local')->files('migration-backups'));

        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $pltd);
        $this->actingAs($user)
            ->get($this->lembarUrl('index', ['unit_id' => $pltd->id, 'month' => 11, 'year' => 2026, 'machine_id' => $machine->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('rows', 18)
                ->where('rows.0.fields.peralatan', 'Memeriksa kebersihan mesin (lap mesin)')
                ->where('rows.0.cells.main.d3', 'N')
                ->where('lembar.fields.0.label', 'TINDAKAN PERAWATAN'));
    }
}
