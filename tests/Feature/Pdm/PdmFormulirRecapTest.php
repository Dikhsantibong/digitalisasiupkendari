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
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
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

    public function test_multipage_vibrasi_and_pelumas_recap_pdfs_have_no_tbody_rowspan_and_keep_orientations(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $points = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'D1', 'D2', 'E1', 'E2', 'F1', 'F2', 'G1', 'G2', 'G3'];

        for ($i = 1; $i <= 10; $i++) {
            $machine = Machine::factory()->forUnit($this->unit)->create(['name' => "MAK #{$i}"]);
            $measurements = array_map(fn (string $point, int $idx): array => [
                'pos' => $idx + 1,
                'point' => $point,
                'v_max' => '2,50',
                'v_min' => '1,80',
                'v_avg' => '2,15',
                'h_max' => '3,10',
                'h_min' => '2,40',
                'h_avg' => '2,75',
                'notes' => $point === 'G1' ? 'Perlu cek alignment coupling' : '',
            ], $points, array_keys($points));

            HarVibration::query()->create([
                'unit_id' => $this->unit->id,
                'machine_id' => $machine->id,
                'test_date' => sprintf('2026-12-%02d', $i),
                'model_type' => '8M453C',
                'rpm' => '600',
                'installed_power' => '2500 kW',
                'measurements' => $measurements,
                'standard_text' => 'ISO 10816',
                'max_text' => '4,50 mm/s',
                'conclusion_text' => "Vibrasi mesin #{$i} aman",
            ]);
        }

        // Multi-row Pelumas recap (2 rows for first machine).
        HarLubeQuality::query()->create([
            'unit_id' => $this->unit->id,
            'machine_id' => $this->first->id,
            'test_date' => '2026-12-06',
            'sample_point' => 'Sump Tank',
            'parameters' => [
                ['tanggal' => '2026-12-05', 'tbn' => '22,10', 'water_content' => '950,00', 'keterangan' => 'Normal'],
                ['tanggal' => '2026-12-06', 'tbn' => '21,80', 'water_content' => '980,00', 'keterangan' => 'Pantau'],
            ],
            'rekomendasi_text' => 'Uji ulang bulan depan',
        ]);

        foreach (['vibrasi' => 'MAK #10', 'pelumas' => '21,80'] as $formKey => $needle) {
            [$view, $data] = app(FormInputController::class)->pdfView(PdmForms::find($formKey), $this->unit, 12, 2026, null);
            $html = view($view, $data)->render();

            $this->assertStringNotContainsString('<colgroup>', $html);
            $this->assertMatchesRegularExpression('/<th[^>]*style="[^"]*width:\s*[0-9.]+%/i', $html);
            $this->assertStringContainsString('table-layout: fixed', $html);
            $this->assertStringContainsString($needle, $html);

            preg_match_all('/<tbody[^>]*>(.*?)<\/tbody>/s', $html, $tbodies);
            $this->assertNotEmpty($tbodies[1], "Expected <tbody> in {$formKey} recap HTML");
            foreach ($tbodies[1] as $tbody) {
                $this->assertStringNotContainsString('rowspan=', $tbody, "Unexpected rowspan inside {$formKey} <tbody>");
            }
        }

        $vibrasiPdf = $this->actingAs($user)
            ->get(route('pdm.input.forms.pdf', ['form' => 'vibrasi', 'unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $vReader = new Fpdi;
        $vPages = $vReader->setSourceFile(StreamReader::createByString((string) $vibrasiPdf->getContent()));
        $this->assertGreaterThan(1, $vPages);
        for ($p = 1; $p <= $vPages; $p++) {
            $this->assertSame('P', $vReader->getTemplateSize($vReader->importPage($p))['orientation']);
        }

        $pelumasPdf = $this->actingAs($user)
            ->get(route('pdm.input.forms.pdf', ['form' => 'pelumas', 'unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $lReader = new Fpdi;
        $lPages = $lReader->setSourceFile(StreamReader::createByString((string) $pelumasPdf->getContent()));
        $this->assertGreaterThanOrEqual(1, $lPages);
        $this->assertSame('L', $lReader->getTemplateSize($lReader->importPage(1))['orientation']);
    }
}
