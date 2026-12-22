<?php

namespace Tests\Feature\Pdm;

use App\Enums\RoleName;
use App\Http\Controllers\Pdm\Program5s5rController;
use App\Models\Employee;
use App\Models\PdmFormDocument;
use App\Models\PdmJadwal5s5r;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * PdM jadwal default rows come from the unit's PdM personnel (user, 2026-12-11);
 * the PIC choice also lists the Pemeliharaan staff (user, 2026-12-22).
 */
class PdmJadwalPersonnelTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    /**
     * User (2026-12-22): the PIC may also be a Pemeliharaan staff member (Harmes,
     * Harlist, Koordinator, asisten) — PdM first, never Operasi or a Team Leader.
     */
    public function test_the_5s5r_pic_choices_are_pdm_then_pemeliharaan_staff_plus_a_saved_pic(): void
    {
        $this->seedAccessControl();
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $pic = Employee::factory()->forUnit($unit)->create(['name' => 'Laode PIC', 'position' => 'PIC PDM', 'division' => 'pdm', 'is_active' => true]);
        $officer = Employee::factory()->forUnit($unit)->create(['name' => 'Agung Officer', 'position' => 'Officer CBM, PDM & MATLEV', 'division' => 'pdm', 'is_active' => true]);
        $koordinatorHar = Employee::factory()->forUnit($unit)->create(['name' => 'Citra Koordinator', 'position' => 'Koordinator Pemeliharaan', 'division' => 'pemeliharaan', 'is_active' => true]);
        $harmes = Employee::factory()->forUnit($unit)->create(['name' => 'Andi Harmes', 'position' => 'Harmes', 'is_active' => true]);
        $harlist = Employee::factory()->forUnit($unit)->create(['name' => 'Bayu Harlist', 'position' => 'Harlist', 'division' => 'pemeliharaan', 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Tono TL', 'position' => 'Team Leader Pemeliharaan', 'division' => 'pemeliharaan', 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Dodi Operator', 'position' => 'Operator', 'is_active' => true]);
        $otherUnitHarmes = Employee::factory()->create(['name' => 'Eko Harmes Lain', 'position' => 'Harmes', 'division' => 'pemeliharaan', 'is_active' => true]);

        $page = fn (int $month) => $this->actingAs($user)->get(route('pdm.jadwal.program-5s-5r.index', ['unit_id' => $unit->id, 'month' => $month, 'year' => 2026]));

        $page(12)->assertOk()->assertInertia(fn ($p) => $p
            ->has('options.employees', 5)
            ->where('options.employees.0.id', $pic->id)
            ->where('options.employees.1.id', $officer->id)
            ->where('options.employees.2.id', $koordinatorHar->id)
            ->where('options.employees.3.id', $harmes->id)
            ->where('options.employees.4.id', $harlist->id)
            ->where('options.employees', fn ($employees): bool => collect($employees)->doesntContain('id', $otherUnitHarmes->id)));

        // A Pemeliharaan PIC can be saved on a row.
        $this->actingAs($user)->post(route('pdm.jadwal.program-5s-5r.store'), [
            'unit_id' => $unit->id, 'month' => 12, 'year' => 2026,
            'rows' => [['no_urut' => 1, 'uraian' => 'OFFICER PdM & Matlev', 'employee_id' => $harlist->id, 'rencana' => [], 'realisasi' => [], 'target' => 5]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($harlist->id, PdmJadwal5s5r::query()->where('month', 12)->sole()->employee_id);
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

        // A month saved earlier keeps its own (non per-S) rows.
        PdmJadwal5s5r::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 10, 'no_urut' => 1, 'uraian' => 'Tim PdM Poasia', 'rencana' => [], 'realisasi' => [], 'target' => 4, 'sort_order' => 0]);
        $this->actingAs($user)->get(route('pdm.jadwal.program-5s-5r.index', ['unit_id' => $unit->id, 'month' => 10, 'year' => 2026]))
            ->assertInertia(fn ($p) => $p->has('rows', 1)->where('rows.0.uraian', 'Tim PdM Poasia'));
    }

    /**
     * User (2026-12-11): an old month saved one row per S (Ringkas … Rajin) shows as
     * the single pelaksana row, and its realisasi follows the Checklist 5S5R input.
     */
    public function test_old_per_s_rows_show_as_one_pelaksana_row_synced_with_the_input(): void
    {
        $this->seedAccessControl();
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $pic = Employee::factory()->forUnit($unit)->create(['name' => 'Laode PIC', 'position' => 'PIC PDM', 'division' => 'pdm', 'is_active' => true]);

        foreach (['RINGKAS (SEIRI)', 'RAPI (SEITON)', 'RESIK (SEISO)', 'RAWAT (SEIKETSU)', 'RAJIN (SHITSUKE)'] as $i => $uraian) {
            PdmJadwal5s5r::query()->create([
                'unit_id' => $unit->id, 'year' => 2026, 'month' => 12, 'no_urut' => $i + 1,
                'employee_id' => $pic->id, 'uraian' => $uraian,
                'rencana' => $i === 0 ? [3, 11] : [11, 18, 25], 'realisasi' => $i === 0 ? [3] : [],
                'target' => 4, 'sort_order' => $i,
            ]);
        }
        PdmFormDocument::query()->create([
            'unit_id' => $unit->id, 'form' => 'checklist-5s5r', 'year' => 2026, 'month' => 12,
            'subject' => '', 'header' => ['tanggal' => '2026-12-11'], 'input_by' => $user->id,
        ]);

        $this->actingAs($user)->get(route('pdm.jadwal.program-5s-5r.index', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('rows', 1)
                ->where('rows.0.uraian', 'OFFICER PdM & Matlev')
                ->where('rows.0.employee_id', $pic->id)
                ->where('rows.0.rencana', [3, 11, 18, 25])
                ->where('rows.0.target', 4)
                ->where('rows.0.realisasi_input', [11])
                ->where('rows.0.realisasi', [3, 11]));

        // The PDF (and the Laporan PdM part) shows the same single row.
        [, $data] = app(Program5s5rController::class)->pdfView($unit, 12, 2026);
        $this->assertCount(1, $data['rows']);
        $this->assertSame([3, 11], array_values($data['rows'][0]->realisasi));

        // Nothing is rewritten until the month is saved again.
        $this->assertSame(5, PdmJadwal5s5r::query()->where('unit_id', $unit->id)->count());
    }
}
