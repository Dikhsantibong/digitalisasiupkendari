<?php

namespace Tests\Feature;

use App\Enums\FuelType;
use App\Enums\RoleName;
use App\Http\Controllers\Har\InputAplikasiController as HarInputAplikasiController;
use App\Models\DailyEngineReport;
use App\Models\HarJadwalHarian;
use App\Models\InputAplikasi;
use App\Models\LogistikJadwalRow;
use App\Models\Machine;
use App\Models\OperasiJadwalKegiatan;
use App\Models\PdmJadwalHarian;
use App\Models\Unit;
use App\Services\Har\HarDocumentBuilder;
use App\Services\Logistik\LogistikDocumentBuilder;
use App\Services\Monitoring\InputCatalog;
use App\Services\Operasi\OperasiReportTables;
use App\Services\Pdm\PdmDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan Input Data Aplikasi of every bagian (user, 2027-01-02): one sheet per
 * module, unit & month, its PDF, and its place in the Laporan Project.
 */
class InputAplikasiTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: RoleName}>
     */
    public static function modules(): array
    {
        return [
            'operasi' => ['operasi', 'Laporan Input Data Aplikasi Pembangkit', RoleName::KoordinatorOperasi],
            'pemeliharaan' => ['har', 'Laporan Input Data Aplikasi Online Pemeliharaan', RoleName::KoordinatorPemeliharaan],
            'pdm' => ['pdm', 'Laporan Input Data Aplikasi PdM Pembangkit', RoleName::KoordinatorPdm],
        ];
    }

    #[DataProvider('modules')]
    public function test_the_sheet_starts_with_the_aplikasi_of_the_layout_and_saves_per_module(string $module, string $title, RoleName $role): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $period = ['unit_id' => $unit->id, 'month' => 7, 'year' => 2026];
        $this->actingAs($this->userWithRole($role, $unit));

        $this->get(route("{$module}.input.input-aplikasi.index", $period))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component("{$module}/input/input-aplikasi/index")
            ->where('sheet.title', $title)
            ->where('sheet.default_target', 31)
            ->has('columns', 31)
            ->has('rows', 6)
            ->where('rows.0.nama', 'NAVITAS')->where('rows.1.nama', 'MAXIMO')->where('rows.2.nama', 'OMAMO')->where('rows.3.nama', 'DATA KOMPAK')->where('rows.4.nama', '')
            ->where('has_saved', false)
            ->where('can_write', true));

        // The page sends the marked dates as a map, the empty lines included.
        $this->post(route("{$module}.input.input-aplikasi.store"), $period + ['rows' => [
            ['nama' => 'NAVITAS', 'days' => array_fill_keys(range(1, 31), 'D'), 'target' => null],
            ['nama' => 'MAXIMO', 'days' => ['2' => 'D', '9' => 'D'], 'target' => 4],
            ['nama' => '', 'days' => [], 'target' => null],
        ]])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(
            [['NAVITAS', range(1, 31), null], ['MAXIMO', [2, 9], 4]],
            InputAplikasi::period($module, $unit->id, 2026, 7)->orderBy('sort_order')->get()->map(fn (InputAplikasi $row): array => [$row->nama, $row->days, $row->target])->all(),
        );
        $this->assertSame(2, InputAplikasi::query()->count(), 'The sheets of the other modules stay empty.');
        $this->assertSame(['target' => 35, 'realisasi' => 33, 'aplikasi' => 2], InputAplikasi::totals($module, $unit->id, 2026, 7));

        $this->get(route("{$module}.input.input-aplikasi.index", $period))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('rows', 6)->where('rows.1.nama', 'MAXIMO')->where('rows.1.days', ['2' => 'D', '9' => 'D'])->where('rows.1.target', 4)->where('has_saved', true));

        // Saving again replaces the month.
        $this->post(route("{$module}.input.input-aplikasi.store"), $period + ['rows' => [['nama' => 'OMAMO', 'days' => ['1' => 'D'], 'target' => null]]])->assertSessionHasNoErrors();
        $this->assertSame(['OMAMO'], InputAplikasi::query()->pluck('nama')->all());
    }

    #[DataProvider('modules')]
    public function test_a_marked_line_needs_the_name_of_its_aplikasi_and_a_date_of_the_month(string $module, string $title, RoleName $role): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $url = route("{$module}.input.input-aplikasi.store");
        $this->actingAs($this->userWithRole($role, $unit));

        $this->post($url, ['unit_id' => $unit->id, 'month' => 7, 'year' => 2026, 'rows' => [['nama' => 'NAVITAS', 'days' => []], ['nama' => ' ', 'days' => ['3' => 'D']]]])
            ->assertSessionHasErrors(['rows.1.nama' => 'Isi nama aplikasi pada baris 2 yang sudah ditandai.']);
        $this->assertSame(0, InputAplikasi::query()->count());

        $this->post($url, ['unit_id' => $unit->id, 'month' => 2, 'year' => 2026, 'rows' => [['nama' => 'NAVITAS', 'days' => ['28' => 'D', '30' => 'D']]]])->assertSessionHasNoErrors();
        $this->assertSame([28], InputAplikasi::query()->sole()->days);
    }

    #[DataProvider('modules')]
    public function test_only_the_bagian_of_the_unit_opens_and_fills_its_sheet(string $module, string $title, RoleName $role): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $period = ['unit_id' => $unit->id, 'month' => 7, 'year' => 2026];
        $rows = ['rows' => [['nama' => 'NAVITAS', 'days' => ['1' => 'D']]]];

        $this->actingAs($this->userWithRole($module === 'operasi' ? RoleName::KoordinatorPemeliharaan : RoleName::KoordinatorOperasi, $unit));
        $this->get(route("{$module}.input.input-aplikasi.index", $period))->assertForbidden();
        $this->get(route("{$module}.input.input-aplikasi.pdf", $period))->assertForbidden();
        $this->post(route("{$module}.input.input-aplikasi.store"), $period + $rows)->assertForbidden();

        // The same bagian of another unit.
        $this->actingAs($this->userWithRole($role, Unit::factory()->create(['is_active' => true])));
        $this->get(route("{$module}.input.input-aplikasi.pdf", $period))->assertForbidden();
        $this->post(route("{$module}.input.input-aplikasi.store"), $period + $rows)->assertForbidden();
        $this->assertSame(0, InputAplikasi::query()->count());
    }

    #[DataProvider('modules')]
    public function test_the_pdf_follows_the_layout(string $module, string $title, RoleName $role): void
    {
        $unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Uji Aplikasi']);
        InputAplikasi::factory()->create(['unit_id' => $unit->id, 'module' => $module, 'year' => 2026, 'month' => 7, 'nama' => 'NAVITAS', 'days' => range(1, 31)]);
        $period = ['unit_id' => $unit->id, 'month' => 7, 'year' => 2026];

        $response = $this->actingAs($this->userWithRole($role, $unit))->get(route("{$module}.input.input-aplikasi.pdf", $period))->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_the_lines_of_the_pdf(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Uji Aplikasi']);
        InputAplikasi::factory()->pemeliharaan()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 7, 'nama' => 'NAVITAS', 'days' => range(1, 31), 'sort_order' => 0]);
        InputAplikasi::factory()->pemeliharaan()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 7, 'nama' => 'MAXIMO', 'days' => [], 'sort_order' => 1]);

        [$view, $data] = app(HarInputAplikasiController::class)->pdfView($unit, 7, 2026);
        $html = view($view, $data)->render();

        foreach (['JASA PENDUKUNG TEKNIS 6 KIT', 'LAPORAN PROJECT PLTD UJI APLIKASI', 'LAPORAN INPUT DATA APLIKASI ONLINE PEMELIHARAAN', 'JULI 2026', 'A. KINERJA'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertCount(6, $data['rows']);
        $this->assertSame([31, 31, '100%'], [$data['rows'][0]['target'], $data['rows'][0]['realisasi'], $data['rows'][0]['kinerja']]);
        $this->assertSame([31, 0, '0%'], [$data['rows'][1]['target'], $data['rows'][1]['realisasi'], $data['rows'][1]['kinerja']]);
        $this->assertSame('', $data['rows'][5]['nama']);
    }

    public function test_the_sheet_prints_in_the_laporan_project_of_every_bagian(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $period = ['unit_id' => $unit->id, 'year' => 2026, 'month' => 7];
        foreach (['operasi', 'har', 'pdm'] as $module) {
            InputAplikasi::factory()->create([...$period, 'module' => $module, 'nama' => 'APLIKASI '.strtoupper($module), 'days' => [1, 2, 3]]);
        }
        LogistikJadwalRow::query()->create([...$period, 'jadwal' => 'input-aplikasi', 'sort_order' => 0, 'nama' => 'APLIKASI LOGISTIK', 'days' => ['1' => 'D', '2' => 'D', '3' => 'D']]);

        $operasi = app(OperasiReportTables::class)->build($unit, 7, 2026);
        $bodies = ['OPERASI' => $operasi['tables']['input_aplikasi']['body']];
        $builders = ['HAR' => HarDocumentBuilder::class, 'PDM' => PdmDocumentBuilder::class, 'LOGISTIK' => LogistikDocumentBuilder::class];
        foreach ($builders as $name => $builder) {
            $part = collect(app($builder)->build($unit, 7, 2026)['parts'])->firstWhere('key', 'input-aplikasi');
            $this->assertNotNull($part, $name);
            $this->assertSame(['input', 'landscape', true], [$part['group'], $part['orientation'], $part['saved']], $name);
            $bodies[$name] = $part['body'];
        }

        foreach ($bodies as $name => $body) {
            $this->assertStringContainsString('APLIKASI '.$name, $body);
            $this->assertSame(3, substr_count($body, '<td>1</td>') - 1, "{$name}: three marked days beside the line number");
            $this->assertStringContainsString('10%', $body);
        }
    }

    /** The daily engine data used to be the only table of point 14; it stays where it was filled in. */
    public function test_point_14_of_the_laporan_operasi_is_the_sheet_and_then_the_engine_data_if_any(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $engine = Machine::factory()->forUnit($unit)->create(['fuel_type' => FuelType::HsdOnly, 'is_active' => true]);
        InputAplikasi::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 7, 'nama' => 'NAVITAS', 'days' => [1]]);
        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit));

        $points = function () use ($unit, $engine): array {
            $content = '';
            $keep = function (string $html) use (&$content): bool {
                $content = $html;

                return str_contains($html, 'id="sec-4-16"');
            };
            $this->get(route('operasi.laporan.document.edit', ['report' => 'laporan-operasi-bulanan', 'unit_id' => $unit->id, 'engine_id' => $engine->id, 'month' => 7, 'year' => 2026]))
                ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->loadDeferredProps('document', fn (AssertableInertia $reload) => $reload->where('content', $keep)));
            $from = (int) strpos($content, 'id="sec-4-16"');

            return [substr($content, $from, (int) strpos($content, 'id="sec-4-17"') - $from), substr_count($content, 'DATA HARIAN PEMBANGKIT')];
        };

        [$html, $engineSheets] = $points();
        $this->assertStringContainsString('NAVITAS', $html);
        $this->assertStringContainsString('LAPORAN INPUT DATA APLIKASI PEMBANGKIT', $html);
        $this->assertSame(0, $engineSheets);

        DailyEngineReport::factory()->forEngineOnDate($engine, '2026-07-01')->create(['kwh_produksi_stand_akhir' => 1120, 'kwh_pakai_sendiri_stand_akhir' => 105]);
        [$html, $engineSheets] = $points();
        $this->assertSame(1, $engineSheets);
        $this->assertLessThan(strpos($html, 'DATA HARIAN PEMBANGKIT'), strpos($html, 'NAVITAS'));
    }

    public function test_the_resume_of_operasi_counts_the_saved_sheet(): void
    {
        $unit = Unit::factory()->create();
        $row = fn (): array => collect(app(OperasiReportTables::class)->build($unit, 7, 2026)['resume']['rows'])->keyBy('deskripsi')['Input Data Aplikasi Pembangkit'];

        // The aplikasi printed before the first save have no target yet.
        $this->assertSame([0, 0], [$row()['target'], $row()['realisasi']]);

        InputAplikasi::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 7, 'nama' => 'NAVITAS', 'days' => range(1, 31)]);
        InputAplikasi::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 7, 'nama' => 'MAXIMO', 'days' => []]);
        // Another bagian and another month stay out.
        InputAplikasi::factory()->pemeliharaan()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 7, 'days' => [1]]);
        InputAplikasi::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 6, 'days' => [1]]);

        $this->assertSame([62, 31, '50%'], [$row()['target'], $row()['realisasi'], $row()['analisa']]);
    }

    public function test_the_marked_days_are_the_realisasi_of_the_jadwal_kegiatan(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $period = ['unit_id' => $unit->id, 'year' => 2026, 'month' => 7];
        $kegiatan = [...$period, 'no_urut' => 1, 'kegiatan' => 'Input data rutin aplikasi online', 'target' => 31, 'rencana_count' => 31, 'jadwal' => [], 'sort_order' => 0];
        OperasiJadwalKegiatan::query()->create([...$kegiatan, 'kategori' => 'I. Harian']);
        HarJadwalHarian::query()->create([...$kegiatan, 'grup' => 'harian']);
        PdmJadwalHarian::query()->create([...$kegiatan, 'kategori' => 'I. Harian']);
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin));

        foreach (['operasi' => 'operasi.jadwal.kegiatan.index', 'har' => 'har.jadwal.harian.index', 'pdm' => 'pdm.jadwal.harian.index'] as $module => $route) {
            InputAplikasi::factory()->create([...$period, 'module' => $module, 'nama' => 'NAVITAS', 'days' => [2, 3]]);
            InputAplikasi::factory()->create([...$period, 'module' => $module, 'nama' => 'MAXIMO', 'days' => [3, 8]]);

            $rows = $this->get(route($route, $period))->assertOk()->viewData('page')['props']['rows'];
            $this->assertSame([2, 3, 8], collect($rows)->firstWhere('kegiatan', 'Input data rutin aplikasi online')['jadwal'], $module);
        }
    }

    public function test_monitoring_lists_the_sheet_of_every_bagian(): void
    {
        $entries = collect(app(InputCatalog::class)->entries())->where('table', 'input_aplikasis');

        $this->assertSame(['operasi', 'har', 'pdm'], $entries->pluck('group')->values()->all());
    }
}
