<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Enums\UnitTlStructure;
use App\Models\HarLaporanKegiatan;
use App\Models\Machine;
use App\Models\ServiceUnit;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Import of the PLTD Wua-Wua Laporan Kegiatan Pemeliharaan, Desember 2026,
 * from the unit's daily Rencana Kerja (user, 2026-12-22): one entry per
 * tanggal and report, filed on the UL's induk, nothing duplicated or changed.
 */
class LaporanKegiatanImportWuaWuaDesemberTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_22_104144_import_pltd_wua_wua_laporan_kegiatan_pemeliharaan_desember_2026.php';

    private ServiceUnit $serviceUnit;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->serviceUnit = ServiceUnit::factory()->create(['name' => 'UL PLTD Wua Wua']);
        $this->unit = Unit::factory()->forServiceUnit($this->serviceUnit)->create([
            'code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua', 'is_active' => true, 'tl_structure' => UnitTlStructure::Terpisah,
        ]);
        foreach (['MAK #1', 'MAK #2', 'MAK #3', 'MAK #4', 'MAK #5'] as $name) {
            Machine::factory()->forUnit($this->unit)->create(['name' => $name, 'is_active' => true]);
        }
    }

    public function test_it_adds_the_rencana_kerja_of_1_to_10_december_shown_on_the_page(): void
    {
        $this->migration()->up();

        $entries = HarLaporanKegiatan::query()->orderBy('category')->orderBy('sort_order')->get();
        $this->assertCount(10, $entries);
        $this->assertTrue($entries->every(fn (HarLaporanKegiatan $entry): bool => $entry->unit_id === $this->unit->id
            && $entry->source_unit_id === $this->unit->id && $entry->year === 2026 && $entry->month === 12 && $entry->input_by === null));

        $mesin = $entries->where('category', HarLaporanKegiatan::MESIN)->values();
        $this->assertSame(
            ['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10'],
            $mesin->map(fn (HarLaporanKegiatan $entry): string => $entry->activity_date->toDateString())->all(),
        );
        $this->assertSame(range(0, 7), $mesin->pluck('sort_order')->all());
        $listrik = $entries->where('category', HarLaporanKegiatan::LISTRIK)->values();
        $this->assertSame(['2026-12-02', '2026-12-09'], $listrik->map(fn (HarLaporanKegiatan $entry): string => $entry->activity_date->toDateString())->all());

        // 1 Des: HAR P1 MAK #4 with its five tasks, then the UMUM block.
        $first = $mesin->first()->groups;
        $this->assertSame(['MAK #4', 'UMUM'], array_column($first, 'mesin'));
        $this->assertSame('P1', $first[0]['jenis_har']);
        $this->assertCount(5, $first[0]['uraian']);
        $this->assertSame('Perbaikan baut dudukan servo', $first[0]['uraian'][4]);
        // 9 Des: three P5 MAK #4 teams; the Tim Listrik on the Listrik & Kontrol report.
        $this->assertSame(['P5', 'P5', 'P5'], array_column($mesin[6]->groups, 'jenis_har'));
        $this->assertSame('Tim Listrik', $listrik[1]->groups[0]['judul']);
        $this->assertNull($mesin->first()->hasil_pekerjaan);

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unit))
            ->get(route('har.pengusahaan.laporan-kegiatan.index', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('reports.mesin', 8)
                ->has('reports.listrik', 2)
                ->where('reports.mesin.0.activity_date', '2026-12-01')
                ->where('reports.mesin.0.groups.0.mesin', 'MAK #4')
                ->where('reports.mesin.0.groups.0.judul', 'Rencana HAR P1')
                ->where('reports.listrik.0.groups.0.uraian.0', 'Mengikuti skup P1 MAK #1'));
    }

    public function test_existing_entries_stay_and_nothing_is_duplicated_or_removed_by_mistake(): void
    {
        $own = HarLaporanKegiatan::factory()->create([
            'unit_id' => $this->unit->id, 'source_unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12,
            'sort_order' => 0, 'activity_date' => '2026-12-11',
        ]);
        $otherMonth = HarLaporanKegiatan::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 11]);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(12, HarLaporanKegiatan::query()->count());
        // Appended after the month's own entry.
        $this->assertSame(range(0, 8), HarLaporanKegiatan::query()->where('category', 'mesin')->where('month', 12)->orderBy('sort_order')->pluck('sort_order')->all());
        $this->assertSame(0, $own->fresh()->sort_order);

        // An imported entry completed on the page (hasil filled in) is kept on rollback.
        $completed = HarLaporanKegiatan::query()->whereDate('activity_date', '2026-12-01')->where('category', 'mesin')->sole();
        $completed->update(['hasil_pekerjaan' => 'Baik']);

        $this->migration()->down();
        $this->assertEqualsCanonicalizing(
            [$own->id, $otherMonth->id, $completed->id],
            HarLaporanKegiatan::query()->pluck('id')->all(),
        );
    }

    public function test_an_entry_already_there_with_its_keys_in_another_order_is_not_added_again(): void
    {
        $this->migration()->up();
        $entry = HarLaporanKegiatan::query()->whereDate('activity_date', '2026-12-10')->sole();
        // MySQL returns a JSON object's keys in its own order.
        DB::table('har_laporan_kegiatans')->where('id', $entry->id)->update(['groups' => json_encode(array_map(
            fn (array $group): array => ['uraian' => $group['uraian'], 'mesin' => $group['mesin'], 'jenis_har' => $group['jenis_har'], 'judul' => $group['judul']],
            $entry->groups,
        ))]);

        $this->migration()->up();

        $this->assertSame(1, HarLaporanKegiatan::query()->whereDate('activity_date', '2026-12-10')->count());
    }

    public function test_entries_go_to_the_induk_of_the_ul_and_not_to_a_unit_with_its_own_tl_ophar(): void
    {
        // A UL whose first unit has its own TL Ophar, then the induk, then PLTD Wua-Wua.
        $this->unit->update(['code' => 'PLTD-LAMA', 'service_unit_id' => null]);
        $ophar = Unit::factory()->forServiceUnit($this->serviceUnit)->create(['is_active' => true, 'tl_structure' => UnitTlStructure::Ophar]);
        $inactive = Unit::factory()->forServiceUnit($this->serviceUnit)->create(['is_active' => false, 'tl_structure' => UnitTlStructure::Terpisah]);
        $induk = Unit::factory()->forServiceUnit($this->serviceUnit)->create(['is_active' => true, 'tl_structure' => UnitTlStructure::Containerized]);
        $wuaWua = Unit::factory()->forServiceUnit($this->serviceUnit)->create(['code' => 'PLTD-WUAWUA', 'is_active' => true, 'tl_structure' => UnitTlStructure::Terpisah]);
        $this->assertTrue($ophar->id < $inactive->id && $inactive->id < $induk->id && $induk->id < $wuaWua->id);

        $this->migration()->up();

        $this->assertSame([$induk->id], HarLaporanKegiatan::query()->distinct()->pluck('unit_id')->all());
        $this->assertSame([$wuaWua->id], HarLaporanKegiatan::query()->distinct()->pluck('source_unit_id')->all());
    }

    public function test_nothing_happens_without_the_wua_wua_unit(): void
    {
        $this->unit->update(['code' => 'PLTD-LAIN']);

        $this->migration()->up();

        $this->assertSame(0, HarLaporanKegiatan::query()->count());
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }
}
