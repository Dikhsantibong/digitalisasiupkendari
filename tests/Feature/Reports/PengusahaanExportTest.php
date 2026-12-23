<?php

namespace Tests\Feature\Reports;

use App\Enums\RoleName;
use App\Models\HarLaporanKegiatan;
use App\Models\Machine;
use App\Models\OperasiFlmMonitoring;
use App\Models\ReportPeriod;
use App\Models\ServiceRequest;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\K3\K3PengusahaanReport;
use App\Services\Reports\PdfViewRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * PDF & Excel of every Akses 2 menu (user, 2026-12-21): each menu has a PDF
 * route, and `?layout=1` on it answers the same page for the Excel.
 */
class PengusahaanExportTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['name' => 'PLTD Ekspor']);
        Machine::factory()->forUnit($this->unit)->create(['name' => 'MAK #7']);
    }

    /** @return array<string, array{0: string}> */
    public static function k3Sheets(): array
    {
        return collect(K3PengusahaanReport::SHEETS)->mapWithKeys(fn (string $page): array => [$page => [$page]])->all();
    }

    #[DataProvider('k3Sheets')]
    public function test_every_k3_menu_prints_its_own_sheet(string $page): void
    {
        $user = $this->userWithRole(RoleName::TeamLeaderK3, $this->unit);

        $this->assertExports($user, 'k3.pengusahaan.pdf', ['page' => $page]);
    }

    public function test_an_unknown_k3_menu_is_not_found(): void
    {
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderK3, $this->unit))
            ->get('/k3/pengusahaan/tidak-ada/pdf')
            ->assertNotFound();
    }

    /** @return array<string, array{0: RoleName, 1: string, 2: string, 3: string}> */
    public static function menus(): array
    {
        return [
            'work order' => [RoleName::TeamLeaderPemeliharaan, 'har.input.work-order.pdf', 'WO-EKSPOR-1', 'portrait|landscape'],
            'service request' => [RoleName::TeamLeaderPemeliharaan, 'har.input.service-request.pdf', 'SR-EKSPOR-1', 'portrait|landscape'],
            'rencana & realisasi' => [RoleName::TeamLeaderPemeliharaan, 'har.pengusahaan.rencana-realisasi.pdf', 'MAK #7', 'landscape'],
            'laporan kegiatan' => [RoleName::TeamLeaderPemeliharaan, 'har.pengusahaan.laporan-kegiatan.pdf', 'WO-KEGIATAN-1', 'landscape'],
            'input logistik' => [RoleName::TeamLeaderPemeliharaan, 'har.pengusahaan.input-logistik.pdf', 'PLTD Ekspor', 'portrait|landscape'],
            'flm dari operator' => [RoleName::TeamLeaderPemeliharaan, 'har.flm-operasi.pdf', 'Kebocoran oli ekspor', 'landscape'],
            'jam pembangkit' => [RoleName::TeamLeaderOperasi, 'operasi.pengusahaan.jam-pembangkit.pdf', 'JAM SIAP OPERASI', 'portrait|landscape'],
            'start stop mesin' => [RoleName::TeamLeaderOperasi, 'operasi.pengusahaan.start-stop-mesin.pdf', 'START STOP MESIN', 'landscape'],
            'start stop engine (operator)' => [RoleName::Operator, 'operator.start-stop.pdf', 'START STOP ENGINE', 'landscape'],
            'fjk mesin' => [RoleName::TeamLeaderOperasi, 'operasi.pengusahaan.fjk.pdf', 'REALISASI JAM KERJA BULANAN', 'landscape'],
            'rekap penerimaan bbm' => [RoleName::TeamLeaderOperasi, 'operasi.pengusahaan.rekap-penerimaan-bbm.pdf', 'FORMULIR REKAP PENERIMAAN BBM', 'landscape'],
        ];
    }

    #[DataProvider('menus')]
    public function test_the_menu_exports_its_saved_data(RoleName $role, string $route, string $text, string $orientation): void
    {
        $engine = Machine::query()->where('unit_id', $this->unit->id)->firstOrFail();
        $period = ReportPeriod::factory()->forUnit($this->unit)->create(['month' => 8, 'year' => 2026]);
        WorkOrder::factory()->create(['unit_id' => $this->unit->id, 'report_period_id' => $period->id, 'engine_id' => $engine->id, 'wonum' => 'WO-EKSPOR-1', 'report_date' => '2026-08-05']);
        ServiceRequest::factory()->create(['unit_id' => $this->unit->id, 'report_period_id' => $period->id, 'sr_number' => 'SR-EKSPOR-1']);
        OperasiFlmMonitoring::query()->create([
            'unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026, 'no_urut' => 1, 'tanggal' => '2026-08-03',
            'mesin' => 'MAK #7', 'masalah' => 'Kebocoran oli ekspor', 'status' => 'open',
        ]);
        HarLaporanKegiatan::factory()->create(['unit_id' => $this->unit->id, 'no_wo_spki' => 'WO-KEGIATAN-1']);

        $page = $this->assertExports($this->userWithRole($role, $this->unit), $route);

        $this->assertStringContainsStringIgnoringCase($text, html_entity_decode(strip_tags((string) $page->json('html'))));
        $this->assertMatchesRegularExpression("/^({$orientation})$/", (string) $page->json('orientation'));
    }

    /** @return array<string, array{0: string}> */
    public static function formulir(): array
    {
        return collect([
            'axial-conrod', 'battery-voltage', 'clearance-valve', 'counter-weight', 'crankshaft-deflection',
            'hydrotest', 'injector-pressure', 'motor-current', 'prelube-test', 'timing-injection-pump',
        ])->mapWithKeys(fn (string $form): array => [$form => [$form]])->all();
    }

    #[DataProvider('formulir')]
    public function test_every_formulir_pemeliharaan_exports(string $form): void
    {
        $this->assertExports($this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unit), "har.formulir-pemeliharaan.{$form}.pdf", [
            'machine_id' => (string) Machine::query()->where('unit_id', $this->unit->id)->value('id'),
            'test_date' => '2026-08-05',
        ]);
    }

    public function test_one_sheet_of_the_rencana_realisasi_can_be_printed(): void
    {
        $user = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unit);
        $all = (string) $this->assertExports($user, 'har.pengusahaan.rencana-realisasi.pdf')->json('html');
        $one = (string) $this->assertExports($user, 'har.pengusahaan.rencana-realisasi.pdf', ['scope' => 'air', 'plan' => 'rencana'])->json('html');

        $this->assertSame(6, substr_count($all, 'data-sheet='));
        $this->assertSame(1, substr_count($one, 'data-sheet='));
        $this->actingAs($user)->get(route('har.pengusahaan.rencana-realisasi.pdf', [...$this->period(), 'scope' => 'lain']))->assertNotFound();
    }

    public function test_the_layout_keeps_the_access_rules_of_the_pdf(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);

        foreach ([
            'har.input.work-order.pdf', 'har.input.service-request.pdf', 'har.pengusahaan.rencana-realisasi.pdf',
            'har.pengusahaan.laporan-kegiatan.pdf', 'har.flm-operasi.pdf', 'operasi.pengusahaan.jam-pembangkit.pdf',
        ] as $route) {
            $this->actingAs($operator)->get(route($route, $this->period()))->assertForbidden();
            $this->actingAs($operator)->get(route($route, [...$this->period(), 'layout' => 1]))->assertForbidden();
        }

        $this->actingAs($operator)->get(route('k3.pengusahaan.pdf', ['page' => 'hydrant', ...$this->period(), 'layout' => 1]))->assertForbidden();

        // A unit outside the account's UL.
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderK3, $this->unit))
            ->get(route('k3.pengusahaan.pdf', ['page' => 'hydrant', 'unit_id' => Unit::factory()->create()->id, 'month' => 8, 'year' => 2026, 'layout' => 1]))
            ->assertForbidden();
    }

    public function test_an_ordinary_page_ignores_the_layout_parameter(): void
    {
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unit))
            ->get(route('har.input.work-order.index', [...$this->period(), 'layout' => 1]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('har/input/work-order/index'));
    }

    public function test_a_recording_inside_another_leaves_the_outer_one_running(): void
    {
        $inner = null;
        $outer = PdfViewRecorder::record(function () use (&$inner): void {
            $inner = PdfViewRecorder::record(fn () => app('dompdf.wrapper')->loadView('inner', ['a' => 1]));
            app('dompdf.wrapper')->loadView('outer', ['b' => 2]);
        });

        $this->assertSame('inner', $inner['view'] ?? null);
        $this->assertSame('outer', $outer['view'] ?? null);
    }

    /** @return array{unit_id: int, month: int, year: int} */
    private function period(): array
    {
        return ['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026];
    }

    /**
     * The route streams a PDF inline, and its layout for the Excel.
     *
     * @param  array<string, string>  $extra
     */
    private function assertExports(User $user, string $route, array $extra = []): TestResponse
    {
        $pdf = $this->actingAs($user)->get(route($route, [...$this->period(), ...$extra]))->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $pdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        $layout = $this->actingAs($user)
            ->get(route($route, [...$this->period(), ...$extra, 'layout' => 1]))
            ->assertOk()
            ->assertJsonStructure(['html', 'styles', 'orientation', 'filename']);
        $this->assertStringContainsString('<table', (string) $layout->json('html'));
        $this->assertStringNotContainsString('@page', (string) $layout->json('styles'));
        $this->assertStringNotContainsString('.pdf', (string) $layout->json('filename'));

        return $layout;
    }
}
