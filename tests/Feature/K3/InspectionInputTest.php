<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\Inspection;
use App\Models\InspectionChecklist;
use App\Models\Unit;
use App\Services\K3\InspectionText;
use App\Services\K3\K3InputTables;
use App\Services\K3\PengusahaanProjectPull;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class InspectionInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_a_role_without_k3_permission_is_forbidden(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Operator, Unit::factory()->create()))
            ->get(route('k3.input.inspection.index'))
            ->assertForbidden();
    }

    public function test_tl_sees_a_row_per_checklist_item_of_the_form(): void
    {
        $unit = Unit::factory()->create();
        InspectionChecklist::factory()->forUnit($unit)->count(3)->create(['form_code' => 'tempat-kerja']);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))
            ->get(route('k3.input.inspection.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'form_code' => 'tempat-kerja']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('k3/input/inspection/index')
                ->where('filters.form_code', 'tempat-kerja')
                ->has('rows', 3),
            );
    }

    public function test_saving_upserts_the_session_and_replaces_its_results(): void
    {
        $unit = Unit::factory()->create();
        InspectionChecklist::factory()->forUnit($unit)->create(['form_code' => 'tempat-kerja', 'item_text' => 'APAR tersedia']);
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $this->actingAs($user)->post(route('k3.input.inspection.store'), [
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'form_code' => 'tempat-kerja',
            'header' => ['inspection_date' => '2026-08-10', 'ketua_tim' => 'Andi'],
            'rows' => [
                ['item_ref' => 'APAR tersedia', 'kondisi' => 'Baik', 'tindak_lanjut' => '-'],
            ],
        ])->assertRedirect();

        $inspection = Inspection::query()->with('results')
            ->where('unit_id', $unit->id)->where('form_code', 'tempat-kerja')->firstOrFail();

        $this->assertSame('Andi', $inspection->ketua_tim);
        $this->assertCount(1, $inspection->results);
        $this->assertSame('Baik', $inspection->results->first()->kondisi);

        // Saving again replaces the results (no duplicates).
        $this->actingAs($user)->post(route('k3.input.inspection.store'), [
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'form_code' => 'tempat-kerja',
            'rows' => [['item_ref' => 'APAR tersedia', 'kondisi' => 'Rusak']],
        ])->assertRedirect();

        $this->assertSame(1, Inspection::query()->where('unit_id', $unit->id)->count());
        $this->assertSame(1, $inspection->fresh()->results()->count());
        $this->assertSame('Rusak', $inspection->fresh()->results->first()->kondisi);
    }

    public function test_saving_cleared_row_omits_blank_results(): void
    {
        $unit = Unit::factory()->create();
        InspectionChecklist::factory()->forUnit($unit)->create(['form_code' => 'tempat-kerja', 'item_text' => 'APAR tersedia']);
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $this->actingAs($user)->post(route('k3.input.inspection.store'), [
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'form_code' => 'tempat-kerja',
            'rows' => [['item_ref' => 'APAR tersedia', 'kondisi' => 'Baik']],
        ])->assertRedirect();

        $inspection = Inspection::query()->where('unit_id', $unit->id)->firstOrFail();
        $this->assertSame(1, $inspection->results()->count());

        $this->actingAs($user)->post(route('k3.input.inspection.store'), [
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'form_code' => 'tempat-kerja',
            'rows' => [['item_ref' => 'APAR tersedia', 'kondisi' => '', 'tindak_lanjut' => null, 'nilai' => '', 'catatan' => '']],
        ])->assertRedirect();

        $this->assertSame(0, $inspection->fresh()->results()->count());
    }

    public function test_a_user_cannot_save_for_a_foreign_unit(): void
    {
        $ownUnit = Unit::factory()->create();
        $foreignUnit = Unit::factory()->create();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $ownUnit))
            ->post(route('k3.input.inspection.store'), [
                'unit_id' => $foreignUnit->id, 'year' => 2026, 'month' => 8, 'form_code' => 'tempat-kerja', 'rows' => [],
            ])
            ->assertForbidden();
    }

    public function test_the_table_edits_adds_and_removes_checklist_items(): void
    {
        $unit = Unit::factory()->create();
        $edited = InspectionChecklist::factory()->forUnit($unit)->create(['form_code' => 'tempat-kerja', 'item_text' => 'Lantai']);
        $removed = InspectionChecklist::factory()->forUnit($unit)->create(['form_code' => 'tempat-kerja', 'item_text' => 'Meja']);
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $july = Inspection::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 7, 'form_code' => 'tempat-kerja']);
        $july->results()->create(['item_ref' => 'Meja', 'kondisi' => 'Baik', 'sort_order' => 0]);

        $this->actingAs($user)->post(route('k3.input.inspection.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'form_code' => 'tempat-kerja',
            'removed' => [$removed->id],
            'rows' => [
                ['item_id' => $edited->id, 'item_ref' => 'Lantai Kerja', 'kondisi' => 'Baik'],
                ['item_id' => null, 'item_ref' => 'Pencahayaan', 'kondisi' => 'Tidak Baik'],
                ['item_id' => null, 'item_ref' => ''],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Lantai Kerja', $edited->fresh()->item_text);
        $this->assertFalse($removed->fresh()->is_active);
        $this->assertTrue(InspectionChecklist::query()->where('unit_id', $unit->id)->where('item_text', 'Pencahayaan')->where('is_active', true)->exists());
        $this->assertSame('Baik', $july->results()->where('item_ref', 'Meja')->value('kondisi'));

        $this->actingAs($user)
            ->get(route('k3.input.inspection.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'form_code' => 'tempat-kerja']))
            ->assertInertia(fn ($page) => $page
                ->has('rows', 2)
                ->where('rows.0.item_ref', 'Lantai Kerja')
                ->where('rows.0.kondisi', 'Baik')
                ->where('rows.1.item_ref', 'Pencahayaan')
                ->where('rows.1.kondisi', 'Tidak Baik'),
            );
    }

    public function test_a_form_can_be_started_without_any_items(): void
    {
        $unit = Unit::factory()->create();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))
            ->get(route('k3.input.inspection.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->where('options.form_codes', ['tempat-kerja', 'isi-p3k'])
                ->where('filters.form_code', 'tempat-kerja')
                ->has('rows', 0),
            );
    }

    public function test_removing_rejects_an_item_of_another_unit(): void
    {
        $unit = Unit::factory()->create();
        $foreign = InspectionChecklist::factory()->forUnit(Unit::factory()->create())->create(['form_code' => 'tempat-kerja']);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))
            ->post(route('k3.input.inspection.store'), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'form_code' => 'tempat-kerja', 'rows' => [], 'removed' => [$foreign->id],
            ])
            ->assertSessionHasErrors('removed.0');

        $this->assertTrue($foreign->fresh()->is_active);
    }

    public function test_json_values_are_shown_as_readable_text_and_still_feed_the_pengusahaan_after_a_save(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);
        $period = ['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'form_code' => 'isi-p3k'];
        $items = collect(['Kasa steril', 'Perban', 'Gunting'])->map(fn (string $text, int $i): InspectionChecklist => InspectionChecklist::factory()
            ->forUnit($unit)->create(['form_code' => 'isi-p3k', 'item_text' => $text, 'sort_order' => $i + 1]));
        $inspection = Inspection::query()->create([...$period, 'inspector_team' => '["Dedi Kurniawan","Mahnan"]']);
        foreach (['{"P3K-1":"2","P3K-2":"2"}', '{"P3K-1":"2","P3K-2":null}', 'Lengkap'] as $i => $nilai) {
            $inspection->results()->create(['item_ref' => $items[$i]->item_text, 'nilai' => $nilai, 'sort_order' => $i]);
        }

        $this->actingAs($user)->get(route('k3.input.inspection.index', $period))
            ->assertInertia(fn ($page) => $page
                ->where('header.inspector_team', 'Dedi Kurniawan, Mahnan')
                ->where('rows.0.nilai', 'P3K-1: 2, P3K-2: 2')
                ->where('rows.1.nilai', 'P3K-1: 2, P3K-2: -')
                ->where('rows.2.nilai', 'Lengkap'),
            );
        $this->assertSame('["Dedi Kurniawan","Mahnan"]', $inspection->fresh()->inspector_team, 'opening the page changes nothing');

        $print = json_encode(app(K3InputTables::class)->tables('inspections', $unit, 8, 2026, ['form_code' => 'isi-p3k']), JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('Dedi Kurniawan, Mahnan', $print);
        $this->assertStringContainsString('"2 per kotak"', $print);
        $this->assertStringContainsString('"P3K-1: 2, P3K-2: -"', $print);
        $this->assertStringNotContainsString('{\\"P3K', $print);

        $this->actingAs($user)->post(route('k3.input.inspection.store'), [
            ...$period,
            'header' => ['inspector_team' => 'Dedi Kurniawan, Mahnan'],
            'rows' => [['item_id' => $items[0]->id, 'item_ref' => 'Kasa steril', 'nilai' => 'P3K-1: 3, P3K-2: 2']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $pulled = app(PengusahaanProjectPull::class)->for('pemeriksaan-p3k', $unit, 2026, 8);
        $this->assertSame(['P3K-1' => 3, 'P3K-2' => 2], array_filter($pulled['items'][0]['kondisi_lokasi'], is_int(...)));
    }

    public function test_ordinary_text_is_never_taken_for_counts(): void
    {
        foreach ([null, '', 'Lengkap', '100', '100%', '2 buah, baik', 'a: b: c', '[1,2]', '{"a":{"b":1}}'] as $text) {
            $this->assertSame([], InspectionText::counts($text), (string) $text);
        }

        foreach ([null, '', 'Lengkap', '100', 'S.T., M.T.', '{"a":{"b":1}}'] as $text) {
            $this->assertSame($text, InspectionText::readable($text));
        }
    }
}
