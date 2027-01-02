<?php

namespace Tests\Feature\Reports;

use App\Enums\EmployeePosition;
use App\Http\Controllers\Har\JadwalHarianController;
use App\Http\Controllers\K3\KegiatanRutinController;
use App\Http\Controllers\Operasi\JadwalKegiatanController;
use App\Models\Employee;
use App\Models\PdmJadwalMeta;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Pdm\PdmJadwalSigners;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * Every jadwal page (user, 2026-12-16) is signed by the Project Leader on the
 * left ("Disetujui Oleh") and the Koordinator of its divisi on the right
 * ("Disusun Oleh"), printed by name from Data Pegawai. The Koordinator's
 * jabatan is printed as Officer (user, 2026-12-28).
 */
class JadwalSignaturesTest extends TestCase
{
    use RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create(['name' => 'PLTD Poasia']);
        foreach ([
            EmployeePosition::ProjectLeader->value => 'Herwin Project Leader',
            EmployeePosition::KoordinatorPemeliharaan->value => 'Amir Koordinator Har',
            EmployeePosition::KoordinatorOperasi->value => 'Ahmad Koordinator Operasi',
            EmployeePosition::KoordinatorK3->value => 'Kiki Koordinator K3',
            EmployeePosition::KoordinatorLogistik->value => 'Lina Koordinator Logistik',
            EmployeePosition::KoordinatorPdm->value => 'Dian Koordinator PDM',
        ] as $position => $name) {
            Employee::factory()->create(['unit_id' => $this->unit->id, 'position' => $position, 'name' => $name, 'is_active' => true]);
        }
    }

    public function test_the_block_prints_the_project_leader_left_and_the_koordinator_of_the_divisi_right(): void
    {
        foreach ([
            'pemeliharaan' => ['Officer Pemeliharaan', 'AMIR KOORDINATOR HAR'],
            'operasi' => ['Officer Operasi', 'AHMAD KOORDINATOR OPERASI'],
            'k3' => ['Officer K3', 'KIKI KOORDINATOR K3'],
            'logistik' => ['Officer Logistik', 'LINA KOORDINATOR LOGISTIK'],
            'pdm' => ['Officer PDM', 'DIAN KOORDINATOR PDM'],
        ] as $division => [$position, $name]) {
            $html = View::make('reports.partials.jadwal-signatures', ['unit' => $this->unit, 'division' => $division])->render();

            $this->assertMatchesRegularExpression('/Disetujui Oleh.*Project Leader.*HERWIN PROJECT LEADER.*Disusun Oleh.*'.preg_quote($position, '/').'.*'.preg_quote($name, '/').'/s', $html, $division);
            $this->assertStringNotContainsString('Mengetahui', $html, $division);
        }
    }

    public function test_a_missing_holder_or_unit_leaves_a_dotted_line_instead_of_the_jabatan(): void
    {
        Employee::query()->where('position', EmployeePosition::ProjectLeader->value)->update(['is_active' => false, 'singleton_key' => null]);

        $html = View::make('reports.partials.jadwal-signatures', ['unit' => $this->unit, 'division' => 'operasi'])->render();
        $this->assertMatchesRegularExpression('/Project Leader.*\(\.+\).*AHMAD KOORDINATOR OPERASI/s', $html);

        $withoutUnit = View::make('reports.partials.jadwal-signatures', ['unit' => null, 'division' => 'k3'])->render();
        $this->assertSame(2, substr_count($withoutUnit, '(...................................)'));
        $this->assertStringContainsString('Officer K3', $withoutUnit);
    }

    public function test_the_jadwal_kegiatan_pdf_of_each_divisi_is_signed_by_its_own_koordinator(): void
    {
        foreach ([
            JadwalHarianController::class => 'AMIR KOORDINATOR HAR',
            JadwalKegiatanController::class => 'AHMAD KOORDINATOR OPERASI',
            KegiatanRutinController::class => 'KIKI KOORDINATOR K3',
        ] as $controller => $koordinator) {
            [$view, $data] = app($controller)->pdfView($this->unit, 8, 2026);
            $html = View::make($view, $data)->render();

            $this->assertMatchesRegularExpression('/class="jadwal-ttd".*HERWIN PROJECT LEADER.*'.preg_quote($koordinator, '/').'/s', $html, $controller);
        }
    }

    public function test_every_jadwal_pdf_view_includes_the_signatures(): void
    {
        $views = [
            ...File::glob(resource_path('views/{har,k3,logistik,operasi}/jadwal/*-pdf.blade.php'), GLOB_BRACE),
            resource_path('views/pdm/jadwal/pembuatan-ik-pdf.blade.php'),
            resource_path('views/pdm/jadwal/piket-on-call-pdf.blade.php'),
            resource_path('views/reports/jadwal-kegiatan-pdf.blade.php'),
            resource_path('views/har/lembar/pdf.blade.php'),
        ];

        $this->assertGreaterThanOrEqual(30, count($views));
        foreach ($views as $view) {
            $blade = File::get($view);

            // The Input Data Aplikasi sheet is shared by every bagian and prints the signatures of the `division` it gets.
            if (str_contains($blade, "@include('reports.input-aplikasi-pdf'")) {
                $this->assertStringContainsString("'division' => ", $blade, $view);
                $blade = File::get(resource_path('views/reports/input-aplikasi-pdf.blade.php'));
            }

            $this->assertStringContainsString('reports.partials.jadwal-signatures', $blade, $view);
        }
    }

    public function test_the_pdm_jadwal_sheets_have_the_project_leader_and_koordinator_only(): void
    {
        $signers = app(PdmJadwalSigners::class);

        // Jadwal Harian PdM: disetujui Project Leader (was TL Pemeliharaan), dibuat Koordinator PDM.
        $harian = $signers->apply(null, $this->unit, 'harian');
        $this->assertSame('Herwin Project Leader', $harian->disetujui_nama);
        $this->assertSame('Project Leader', $harian->disetujui_jabatan);
        $this->assertSame('Dian Koordinator PDM', $harian->dibuat_nama);

        // A sheet saved with the TL Pemeliharaan as "disetujui" now prints the Project Leader.
        $saved = PdmJadwalMeta::query()->create([
            'unit_id' => $this->unit->id, 'type' => 'harian', 'year' => 2026, 'month' => 8,
            'disetujui_nama' => '', 'disetujui_jabatan' => 'Team Leader Pemeliharaan',
        ]);
        $this->assertSame('Herwin Project Leader', $signers->apply($saved, $this->unit, 'harian')->disetujui_nama);

        // A unit whose PdM has only an Office: their name, still signed as the Koordinator (printed "Officer PDM").
        Employee::query()->where('unit_id', $this->unit->id)->where('position', 'Koordinator PDM')->update(['is_active' => false, 'singleton_key' => null]);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'position' => 'Office PDM', 'name' => 'Ofi Office PDM', 'is_active' => true]);
        $harian = app(PdmJadwalSigners::class)->apply(null, $this->unit, 'harian');
        $this->assertSame('Ofi Office PDM', $harian->dibuat_nama);
        $this->assertSame('Koordinator PDM', $harian->dibuat_jabatan);

        // The patrol check & 5S5R PDF print no "Mengetahui" (TL) column any more.
        foreach (['patrol-check', 'program-5s-5r'] as $sheet) {
            $blade = File::get(resource_path("views/pdm/jadwal/{$sheet}-pdf.blade.php"));
            $this->assertStringNotContainsString('Mengetahui,', $blade, $sheet);
            $this->assertMatchesRegularExpression('/Menyetujui,.*Dibuat oleh,/s', $blade, $sheet);
        }
    }
}
