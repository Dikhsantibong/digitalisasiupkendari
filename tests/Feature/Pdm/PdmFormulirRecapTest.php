<?php

namespace Tests\Feature\Pdm;

use App\Enums\RoleName;
use App\Http\Controllers\Pdm\FormInputController;
use App\Models\HarLubeQuality;
use App\Models\HarVibration;
use App\Models\Machine;
use App\Models\Unit;
use App\Support\PdmForms\PdmForms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan Pengukuran Kualitas Pelumas & Vibrasi PdM = recap of every Formulir
 * PdM saved in the month (user, 2026-12-11), also in the Laporan Project PdM.
 */
class PdmFormulirRecapTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $first;

    private Machine $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
        $this->first = Machine::factory()->forUnit($this->unit)->create(['name' => 'DAIHATSU #1']);
        $this->second = Machine::factory()->forUnit($this->unit)->create(['name' => 'DAIHATSU #3']);
    }

    private function lube(Machine $machine, string $date, string $tbn): HarLubeQuality
    {
        return HarLubeQuality::query()->create([
            'unit_id' => $this->unit->id,
            'machine_id' => $machine->id,
            'test_date' => $date,
            'sample_point' => 'Sump Tank',
            'parameters' => [
                ['tanggal' => $date, 'tbn' => $tbn, 'water_content' => '974,00', 'keterangan' => 'No Alarm'],
                ['tanggal' => '', 'tbn' => '', 'water_content' => ''],
            ],
            'rekomendasi_text' => 'Lanjutkan pemakaian',
        ]);
    }

    public function test_the_pelumas_laporan_recaps_every_formulir_of_the_month_per_machine_and_date(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $this->lube($this->second, '2026-12-03', '20,10');
        $this->lube($this->first, '2026-12-20', '23,80');
        $this->lube($this->first, '2026-12-05', '24,00');
        $this->lube($this->first, '2026-11-30', '19,00'); // other month: not in the recap

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'pelumas', 'unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pdm/input/pelumas/index')
                ->has('recap.groups', 3)
                ->where('recap.machines', 2)
                ->where('recap.groups.0.machine', 'DAIHATSU #1')
                ->where('recap.groups.0.date', '2026-12-05')
                ->where('recap.groups.1.date', '2026-12-20')
                ->where('recap.groups.2.machine', 'DAIHATSU #3')
                // The blank parameter row is left out.
                ->has('recap.groups.0.rows', 1)
                ->where('recap.groups.0.rows.0.tbn', '24,00')
                ->where('recap.groups.0.notes.0.label', 'Rekomendasi')
                ->where('filters.machine_id', null));

        // Narrowed to one machine.
        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'pelumas', 'unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026, 'machine_id' => $this->second->id]))
            ->assertInertia(fn ($page) => $page->has('recap.groups', 1)->where('filters.machine_id', $this->second->id));
    }

    public function test_the_vibrasi_laporan_recaps_the_measuring_points(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        HarVibration::query()->create([
            'unit_id' => $this->unit->id,
            'machine_id' => $this->first->id,
            'test_date' => '2026-12-08',
            'rpm' => '1000',
            'measurements' => [
                ['pos' => 1, 'point' => 'A1', 'v_max' => '1,60', 'v_min' => '1,40', 'v_avg' => '1,50', 'h_max' => '', 'h_min' => '', 'h_avg' => '', 'notes' => ''],
                ['pos' => 2, 'point' => 'A2', 'v_max' => '', 'v_min' => '', 'v_avg' => '', 'h_max' => '', 'h_min' => '', 'h_avg' => '', 'notes' => ''],
            ],
            'conclusion_text' => 'Getaran normal',
        ]);

        $this->actingAs($user)
            ->get(route('pdm.input.forms.index', ['form' => 'vibrasi', 'unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pdm/input/vibrasi/index')
                ->has('recap.groups', 1)
                ->has('recap.groups.0.rows', 1)
                ->where('recap.groups.0.rows.0.point', 'A1')
                ->where('recap.groups.0.rows.0.v_avg', '1,50')
                ->where('recap.groups.0.notes.0.text', 'Getaran normal'));

        $this->actingAs($user)
            ->get(route('pdm.input.forms.pdf', ['form' => 'vibrasi', 'unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_the_laporan_project_pdm_embeds_the_recap(): void
    {
        $this->lube($this->first, '2026-12-05', '24,00');

        [$view, $data] = app(FormInputController::class)->pdfView(PdmForms::find('pelumas'), $this->unit, 12, 2026, null);
        $html = view($view, $data)->render();

        $this->assertStringContainsString('DAIHATSU #1', $html);
        $this->assertStringContainsString('24,00', $html);
        $this->assertStringContainsString('Rekomendasi:', $html);

        [$view, $data] = app(FormInputController::class)->pdfView(PdmForms::find('vibrasi'), $this->unit, 12, 2026, null);
        $this->assertStringContainsString('Belum ada Formulir Pengukuran Tekanan Vibrasi', view($view, $data)->render());
    }
}
