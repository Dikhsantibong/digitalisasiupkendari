<?php

namespace Tests\Feature\Har;

use App\Enums\MaintenanceScope;
use App\Enums\RoleName;
use App\Enums\SchedulePlanType;
use App\Models\HarJadwalP0P5;
use App\Models\HarLaporanKegiatan;
use App\Models\HarLubeQuality;
use App\Models\LogistikFormRow;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Models\ServiceUnit;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Verifies UL-only filtering, combined UL reads/saves, and non-mutating
 * auto-pulled edits across Akses Pengusahaan Pemeliharaan (while Akses 1
 * Jadwal stays per-unit).
 */
class PengusahaanHarUlScopeTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private ServiceUnit $ul;

    private ServiceUnit $foreignUl;

    private Unit $unitA;

    private Unit $unitB;

    private Unit $foreignUnit;

    private Machine $machineA;

    private Machine $machineB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $this->ul = ServiceUnit::factory()->create(['name' => 'UL PLTD HAR Test']);
        $this->foreignUl = ServiceUnit::factory()->create(['name' => 'UL PLTD HAR Lain']);

        $this->unitA = Unit::factory()->forServiceUnit($this->ul)->create(['name' => 'PLTD HAR A', 'is_active' => true]);
        $this->unitB = Unit::factory()->forServiceUnit($this->ul)->create(['name' => 'PLTD HAR B', 'is_active' => true]);
        $this->foreignUnit = Unit::factory()->forServiceUnit($this->foreignUl)->create(['name' => 'PLTD HAR Foreign', 'is_active' => true]);

        $this->machineA = Machine::factory()->forUnit($this->unitA)->create(['name' => 'MESIN A1', 'is_active' => true]);
        $this->machineB = Machine::factory()->forUnit($this->unitB)->create(['name' => 'MESIN B1', 'is_active' => true]);
    }

    public function test_rencana_realisasi_uses_ul_filter_combines_machines_and_preserves_pulled_sources(): void
    {
        HarJadwalP0P5::query()->create([
            'unit_id' => $this->unitA->id,
            'machine_id' => $this->machineA->id,
            'year' => 2026,
            'month' => 9,
            'rencana' => ['4' => 'P1'],
            'realisasi' => ['4' => 'P1'],
            'durasi' => ['4' => '2'],
        ]);
        HarLubeQuality::query()->create([
            'unit_id' => $this->unitB->id,
            'machine_id' => $this->machineB->id,
            'test_date' => '2026-09-14',
            'parameters' => ['tbn' => '10'],
        ]);

        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $tlUnitB = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unitB);

        // 1. UL dropdown lists only 1 option per UL (2 total), combines machines from both Unit A & Unit B.
        $this->actingAs($superAdmin)->get(route('har.pengusahaan.rencana-realisasi.index', [
            'unit_id' => $this->unitB->id,
            'month' => 9,
            'year' => 2026,
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('options.units', 2)
                ->where('filters.unit_id', $this->unitA->id)
                ->where('unit_label', 'UL PLTD HAR TEST')
                ->where('scopes.har', fn ($rows): bool => collect($rows)->pluck('engine_id')->all() === [$this->machineA->id, $this->machineB->id])
                ->where('scopes.pelumas.1.realisasi.days.14', 'v'));

        // 2. Foreign UL is forbidden on Pengusahaan GET index.
        $this->actingAs($tlUnitB)->get(route('har.pengusahaan.rencana-realisasi.index', [
            'unit_id' => $this->foreignUnit->id,
            'month' => 9,
            'year' => 2026,
        ]))->assertForbidden();

        // 3. Sub-unit TL (Unit B) edits pulled HAR P0-P5 & clears pulled PdM pelumas day, saving via induk Unit A.
        $this->actingAs($tlUnitB)->post(route('har.pengusahaan.rencana-realisasi.store'), [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
            'sheets' => [
                [
                    'scope' => 'har',
                    'plan_type' => 'rencana',
                    'rows' => [['engine_id' => $this->machineA->id, 'days' => ['10' => 'P2']]],
                ],
                [
                    'scope' => 'har',
                    'plan_type' => 'realisasi',
                    'rows' => [['engine_id' => $this->machineA->id, 'days' => ['10' => 'P2'], 'durasi' => ['10' => '5']]],
                ],
                [
                    'scope' => 'pelumas',
                    'plan_type' => 'realisasi',
                    'rows' => [['engine_id' => $this->machineB->id, 'days' => ['20' => 'v']]],
                ],
            ],
        ])->assertSessionHasNoErrors();

        // Source tables are completely untouched.
        $p0p5 = HarJadwalP0P5::query()->where('machine_id', $this->machineA->id)->sole();
        $this->assertSame(['4' => 'P1'], $p0p5->rencana);
        $this->assertSame(['4' => 'P1'], $p0p5->realisasi);
        $this->assertSame(['4' => '2'], $p0p5->durasi);
        $this->assertSame('2026-09-14', HarLubeQuality::query()->where('machine_id', $this->machineB->id)->sole()->test_date->format('Y-m-d'));

        // MaintenanceSchedule rows are stored on each machine's true unit_id, and Pengusahaan reload preserves the edit (including clearing day 14).
        $this->assertSame($this->unitA->id, MaintenanceSchedule::query()->where('engine_id', $this->machineA->id)->where('scope', MaintenanceScope::Har->value)->where('plan_type', SchedulePlanType::Rencana->value)->sole()->unit_id);
        $this->assertSame($this->unitB->id, MaintenanceSchedule::query()->where('engine_id', $this->machineB->id)->where('scope', MaintenanceScope::Pelumas->value)->sole()->unit_id);

        $this->actingAs($tlUnitB)->get(route('har.pengusahaan.rencana-realisasi.index', [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('scopes.har.0.rencana.days.10', 'P2')
                ->missing('scopes.har.0.rencana.days.4')
                ->where('scopes.pelumas.1.realisasi.days.20', 'v')
                ->missing('scopes.pelumas.1.realisasi.days.14'));

        // 4. Akses 1 Jadwal Pengukuran Air stays strictly per-unit.
        $koordinatorUnitA = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unitA);
        $this->actingAs($koordinatorUnitA)->get(route('har.jadwal.pengukuran-air.index', [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('scopes.air', fn ($rows): bool => collect($rows)->pluck('engine_id')->all() === [$this->machineA->id]));
    }

    public function test_laporan_kegiatan_and_input_logistik_combine_ul_and_consolidate_on_save(): void
    {
        Storage::fake('public');

        $photoPath = UploadedFile::fake()->image('eviden-b.jpg')->store('har-laporan-kegiatan', 'public');

        HarLaporanKegiatan::query()->create([
            'unit_id' => $this->unitA->id,
            'category' => HarLaporanKegiatan::MESIN,
            'year' => 2026,
            'month' => 9,
            'sort_order' => 0,
            'groups' => [['mesin' => 'MESIN A1', 'judul' => 'PM', 'jenis_har' => 'P1', 'uraian' => ['Cek unit A']]],
        ]);
        HarLaporanKegiatan::query()->create([
            'unit_id' => $this->unitB->id,
            'category' => HarLaporanKegiatan::MESIN,
            'year' => 2026,
            'month' => 9,
            'sort_order' => 0,
            'groups' => [['mesin' => 'MESIN B1', 'judul' => 'CM', 'jenis_har' => 'K', 'uraian' => ['Cek unit B']]],
            'photos' => [$photoPath],
        ]);

        LogistikFormRow::query()->create([
            'unit_id' => $this->unitB->id,
            'form' => 'input-logistik',
            'year' => 2026,
            'month' => 9,
            'section' => 'peralatan',
            'data' => ['nama' => 'Kunci Momen Unit B'],
            'sort_order' => 0,
        ]);

        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $tlUnitB = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unitB);

        // Laporan Kegiatan combines both units' entries & machines.
        $this->actingAs($superAdmin)->get(route('har.pengusahaan.laporan-kegiatan.index', [
            'unit_id' => $this->unitB->id,
            'month' => 9,
            'year' => 2026,
        ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('options.units', 2)
                ->where('filters.unit_id', $this->unitA->id)
                ->has('reports.mesin', 2)
                ->where('machines', ['MESIN A1', 'MESIN B1']));

        // Saving consolidated entries onto induk Unit A keeps sibling Unit B's photo and removes Unit B's superseded row.
        $this->actingAs($tlUnitB)->post(route('har.pengusahaan.laporan-kegiatan.store'), [
            'unit_id' => $this->unitA->id,
            'category' => HarLaporanKegiatan::MESIN,
            'month' => 9,
            'year' => 2026,
            'entries' => [
                [
                    'groups' => [['mesin' => 'MESIN B1', 'judul' => 'CM', 'jenis_har' => 'K', 'uraian' => ['Cek unit B']]],
                    'photos' => [$photoPath],
                ],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, HarLaporanKegiatan::query()->where('category', HarLaporanKegiatan::MESIN)->count());
        $savedKegiatan = HarLaporanKegiatan::query()->where('category', HarLaporanKegiatan::MESIN)->sole();
        $this->assertSame($this->unitA->id, $savedKegiatan->unit_id);
        $this->assertSame([$photoPath], $savedKegiatan->photos);
        Storage::disk('public')->assertExists($photoPath);

        // Input Logistik sees UL option & sibling row, then consolidates onto induk Unit A cleanly.
        $this->actingAs($tlUnitB)->get(route('har.pengusahaan.input-logistik.index', ['month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('options.units', 1)
                ->where('unit.name', 'UL PLTD HAR Test')
                ->where('has_saved', true)
                ->where('rows.0.data.nama', 'Kunci Momen Unit B'));

        $this->actingAs($tlUnitB)->post(route('har.pengusahaan.input-logistik.store'), [
            'unit_id' => $this->unitA->id,
            'month' => 9,
            'year' => 2026,
            'rows' => [
                ['section' => 'peralatan', 'data' => ['nama' => 'Kunci Momen Gabungan']],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, LogistikFormRow::query()->where('form', 'input-logistik')->count());
        $this->assertSame($this->unitA->id, LogistikFormRow::query()->where('form', 'input-logistik')->sole()->unit_id);
    }
}
