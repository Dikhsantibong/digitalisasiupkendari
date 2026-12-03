<?php

namespace Tests\Feature\Reports;

use App\Enums\JamMesinJenis;
use App\Enums\RoleName;
use App\Models\K3PengusahaanAparApab;
use App\Models\Machine;
use App\Models\OperasiJamMesin;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Operasi\KinerjaMesinSheet;
use App\Services\Reports\UlReportScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan per bidang (Laporan Operasi / Pemeliharaan / K3 & KAM) are per UL
 * (user, 2026-12-04): one report combines every active unit of the UL in one
 * table, without per-unit grouping, filed on the UL's induk unit; the
 * Laporan pages filter by UL.
 */
class LaporanBidangPerUlTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private ServiceUnit $ul;

    private Unit $induk;

    private Unit $containerized;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Uji']);
        $this->induk = Unit::factory()->forServiceUnit($this->ul)->create(['is_active' => true, 'name' => 'PLTD Uji']);
        $this->containerized = Unit::factory()->forServiceUnit($this->ul)->create(['is_active' => true, 'name' => 'PLTD Uji Containerized']);
    }

    public function test_the_machines_of_every_unit_continue_in_one_table_under_the_ul_name(): void
    {
        Machine::factory()->forUnit($this->containerized)->create(['name' => 'CUMMINS #1', 'is_active' => true]);
        Machine::factory()->forUnit($this->induk)->create(['name' => 'MIRRLEES #1', 'is_active' => true]);
        Machine::factory()->forUnit($this->induk)->create(['name' => 'MIRRLEES #2', 'is_active' => true]);

        $sheet = app(KinerjaMesinSheet::class);
        $this->assertCount(2, $sheet->build($this->induk, 12, 2026)['rows'], 'Outside the UL report a unit keeps its own machines.');

        $machineIds = UlReportScope::run($this->induk, function (): array {
            $this->assertSame('PLTD Uji', Unit::query()->find($this->induk->id)->name, 'The induk unit is printed with the UL name.');

            return Machine::query()->where('unit_id', $this->induk->id)->orderBy('name')->pluck('name')->all();
        });

        // Induk machines first, then the next unit's — no per-unit heading.
        $this->assertSame(['MIRRLEES #1', 'MIRRLEES #2', 'CUMMINS #1'], $machineIds);
        $this->assertCount(3, UlReportScope::run($this->induk, fn (): array => $sheet->build($this->induk, 12, 2026)['rows']));
        $this->assertSame('PLTD Uji', $this->induk->fresh()->name);
        $this->assertFalse(UlReportScope::active());
    }

    public function test_records_kept_per_unit_are_combined_in_the_ul_report(): void
    {
        OperasiJamMesin::query()->create(['unit_id' => $this->induk->id, 'jenis' => JamMesinJenis::Operasi, 'month' => 12, 'year' => 2026, 'readings' => [11 => [1 => 24]], 'grand_total' => 24]);
        OperasiJamMesin::query()->create(['unit_id' => $this->containerized->id, 'jenis' => JamMesinJenis::Operasi, 'month' => 12, 'year' => 2026, 'readings' => [21 => [1 => 12]], 'grand_total' => 12]);

        $query = fn () => OperasiJamMesin::query()->where('unit_id', $this->induk->id)->where('jenis', JamMesinJenis::Operasi)->where('month', 12)->where('year', 2026);

        $this->assertSame([11 => [1 => 24]], UlReportScope::first($query())->readings, 'Outside run() it is first().');

        $merged = UlReportScope::run($this->induk, fn () => UlReportScope::first($query()));
        $this->assertSame([11 => [1 => 24], 21 => [1 => 12]], $merged->readings);
        $this->assertEquals(36, $merged->grand_total);

        $apar = K3PengusahaanAparApab::query()->create(['unit_id' => $this->induk->id, 'year' => 2026, 'month' => 12]);
        $apar->items()->create(['no_urut' => 1, 'lokasi' => 'Gedung Sentral', 'sort_order' => 0]);
        $other = K3PengusahaanAparApab::query()->create(['unit_id' => $this->containerized->id, 'year' => 2026, 'month' => 12]);
        $other->items()->create(['no_urut' => 1, 'lokasi' => 'Area Container', 'sort_order' => 0]);

        $form = UlReportScope::run($this->induk, fn () => UlReportScope::first(K3PengusahaanAparApab::query()->with('items')->where('unit_id', $this->induk->id)->where('year', 2026)->where('month', 12)));
        $this->assertSame(['Gedung Sentral', 'Area Container'], $form->items->pluck('lokasi')->all());
    }

    public function test_the_laporan_page_filters_by_ul_and_the_report_opens_per_ul(): void
    {
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->induk);

        $this->actingAs($tl)
            ->get(route('operasi.laporan.index', ['month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operasi/laporan/index')
                ->where('filters.service_unit_id', $this->ul->id)
                ->where('filters.unit_id', $this->induk->id)
                ->where('options.uls.0.name', 'UL PLTD Uji'));

        // An old link of the second unit opens the UL report, filed on the induk unit.
        $this->actingAs($tl)
            ->get(route('operasi.laporan.pengusahaan.edit', ['unit_id' => $this->containerized->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operasi/laporan/pengusahaan')
                ->where('filters.unit_id', $this->induk->id)
                ->where('filters.service_unit_id', $this->ul->id)
                ->where('filters.ul_name', 'UL PLTD Uji')
                ->where('pdf_url', fn (string $url): bool => str_contains($url, 'service_unit_id='.$this->ul->id)));

        $this->actingAs($tl)
            ->post(route('operasi.laporan.pengusahaan.store'), ['unit_id' => $this->containerized->id, 'month' => 12, 'year' => 2026, 'format' => 'html', 'content_html' => '<p>UL</p>'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('operasi_report_documents', ['unit_id' => $this->induk->id, 'report_code' => 'pengusahaan', 'month' => 12, 'year' => 2026]);
        $this->assertDatabaseMissing('operasi_report_documents', ['unit_id' => $this->containerized->id, 'report_code' => 'pengusahaan']);
    }

    public function test_a_user_of_any_unit_of_the_ul_opens_the_ul_report(): void
    {
        $staf = $this->userWithRole(RoleName::TeamLeaderK3, $this->containerized);

        $this->actingAs($staf)
            ->get(route('k3.laporan.pengusahaan.edit', ['service_unit_id' => $this->ul->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('filters.unit_id', $this->induk->id));

        $outsider = $this->userWithRole(RoleName::TeamLeaderK3, Unit::factory()->create(['is_active' => true]));
        $this->actingAs($outsider)
            ->get(route('k3.laporan.pengusahaan.edit', ['service_unit_id' => $this->ul->id, 'month' => 12, 'year' => 2026]))
            ->assertForbidden();
    }
}
