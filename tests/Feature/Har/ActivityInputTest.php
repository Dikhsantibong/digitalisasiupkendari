<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Enums\UnitTlStructure;
use App\Models\HarJadwalP0P5;
use App\Models\HarLaporanKegiatan;
use App\Models\Machine;
use App\Models\MaintenanceActivity;
use App\Models\MaintenanceType;
use App\Models\ReportPeriod;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Har\HarLogbookAutoFill;
use App\Services\Har\HarReportBuilder;
use App\Services\Monitoring\InputCompleteness;
use Database\Seeders\HarMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The Log Kegiatan input is merged into the Laporan Kegiatan Pemeliharaan
 * (user, 2026-12-23): no menu, old links lead there, its records moved.
 */
class ActivityInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const MOVE = 'migrations/2026_12_23_060000_move_log_kegiatan_to_laporan_kegiatan_pemeliharaan.php';

    private const REALISASI = 'migrations/2026_12_23_061000_record_saved_laporan_kegiatan_p0_p5_as_realisasi.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->seed(HarMasterSeeder::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $tasks
     * @param  list<array<string, mixed>>  $materials
     */
    private function activity(Unit $unit, array $attributes = [], array $tasks = [], array $materials = [], int $month = 8): MaintenanceActivity
    {
        $period = ReportPeriod::query()->firstOrCreate(['unit_id' => $unit->id, 'month' => $month, 'year' => 2026], ['total_days' => 31, 'total_hours' => 744]);
        $activity = MaintenanceActivity::query()->create(['unit_id' => $unit->id, 'report_period_id' => $period->id, 'activity_date' => '2026-08-12', ...$attributes]);
        foreach ($tasks as $order => $task) {
            $activity->tasks()->create(['task_description' => $task, 'sort_order' => $order]);
        }
        foreach ($materials as $material) {
            $activity->materials()->create($material);
        }

        return $activity;
    }

    private function migrate(string $path): void
    {
        (require database_path($path))->up();
    }

    public function test_a_role_without_har_permission_is_forbidden(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Operator, Unit::factory()->create()))
            ->get(route('har.input.activity.index'))
            ->assertForbidden();
    }

    public function test_the_old_links_open_the_laporan_kegiatan_and_nothing_saves_there_anymore(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $query = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $this->actingAs($koordinator)->get(route('har.input.activity.index', $query))
            ->assertRedirect(route('har.pengusahaan.laporan-kegiatan.index', $query));
        $this->actingAs($koordinator)->get(route('har.pengusahaan.laporan-kegiatan.index', $query))
            ->assertOk()->assertInertia(fn ($page) => $page->where('can_write', true));

        // The Project Leader does not open the Pengusahaan page: back to the Input menu.
        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $unit))->get(route('har.input.activity.index', $query))
            ->assertRedirect(route('har.input.index'));

        foreach (['store', 'update', 'destroy'] as $action) {
            $this->assertFalse(Route::has("har.input.activity.{$action}"));
        }
        $this->actingAs($koordinator)->post('/har/input/activity', $query)->assertStatus(405);
    }

    public function test_the_records_move_to_the_laporan_kegiatan_without_losing_anything(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'MIRRLEES #1', 'is_active' => true]);
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $pm = MaintenanceType::query()->where('code', 'PM')->value('id');
        $cm = MaintenanceType::query()->where('code', 'CM')->value('id');
        $kept = HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'sort_order' => 4]);

        $long = str_repeat('Hasil pemeriksaan ', 12);
        $this->activity($unit, [
            'engine_id' => $machine->id, 'maintenance_type_id' => $pm, 'work_result' => $long, 'no_lh05' => 'LH-05/1', 'no_sr' => 'SR-9',
            'no_tug9' => 'TUG-1', 'keterangan' => 'Selesai siang', 'input_by' => $koordinator->id,
        ], ['Bersihkan filter', 'Ganti oli'], [
            ['material_name' => 'Oli', 'part_number' => 'X1', 'quantity' => 2, 'unit_of_measure' => 'L'],
            ['material_name' => 'Majun', 'quantity' => 0.2, 'unit_of_measure' => 'kg'],
        ]);
        // No machine; a tanggal of the previous month stays in the month it was reported in.
        $this->activity($unit, ['activity_date' => '2026-07-31', 'maintenance_type_id' => $cm], ['Bersihkan area']);

        $this->migrate(self::MOVE);
        // Running it again adds nothing.
        $this->migrate(self::MOVE);

        $this->assertSame(3, HarLaporanKegiatan::query()->where(['unit_id' => $unit->id, 'source_unit_id' => $unit->id, 'year' => 2026, 'month' => 8])->count());
        $this->assertSame($kept->groups, $kept->fresh()->groups);
        $entry = HarLaporanKegiatan::query()->whereDate('activity_date', '2026-08-12')->sole();
        $this->assertEquals([['mesin' => 'MIRRLEES #1', 'judul' => '', 'jenis_har' => 'PREVENTIV', 'uraian' => ['Bersihkan filter', 'Ganti oli', 'Keterangan: Selesai siang']]], $entry->groups);
        $this->assertSame(trim($long), $entry->hasil_pekerjaan);
        $this->assertSame(["Oli\nMajun", "X1\n", "2 L\n0,2 kg"], [$entry->material_nama, $entry->material_no_part, $entry->jumlah]);
        $this->assertSame(['LH-05/1', 'SR-9', 'TUG-1'], [$entry->no_lh05, $entry->no_sr_ba, $entry->no_tug9]);
        $this->assertSame($koordinator->id, $entry->input_by);
        $umum = HarLaporanKegiatan::query()->whereDate('activity_date', '2026-07-31')->sole();
        $this->assertSame(['UMUM', 'CM'], [$umum->groups[0]['mesin'], $umum->groups[0]['jenis_har']]);
        $this->assertGreaterThan(4, $entry->sort_order);
        // The old records stay as an archive.
        $this->assertSame(2, MaintenanceActivity::query()->count());

        // The Laporan Pemeliharaan and the logbook show them from there.
        $activities = collect(app(HarReportBuilder::class)->monthly($unit->fresh(), 8, 2026)['activities'])->keyBy('date');
        $this->assertCount(3, $activities);
        $this->assertSame('MIRRLEES #1', $activities['2026-08-12']['engine']);
        $this->assertSame(['name' => 'Oli', 'part_number' => 'X1', 'quantity' => '2 L', 'unit_of_measure' => null], $activities['2026-08-12']['materials'][0]);
        $this->assertStringContainsString('MIRRLEES #1', collect(app(HarLogbookAutoFill::class)->entries($unit, Carbon::parse('2026-08-12'))['non_rutin'])->pluck('uraian')->implode('|'));

        // The moved month can be opened and saved again by the Koordinator, also after the machine is retired.
        $machine->update(['is_active' => false]);
        $query = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $entries = $this->actingAs($koordinator)->get(route('har.pengusahaan.laporan-kegiatan.index', $query))->viewData('page')['props']['reports']['mesin'];
        $entries = json_decode((string) json_encode($entries), true);
        $this->assertCount(3, $entries);
        $entries = array_map(fn (array $row): array => [...$row, 'photos' => [], 'groups' => array_map(fn (array $group): array => [...$group, 'mesin' => $group['mesin'] === 'MAK#3' ? 'UMUM' : $group['mesin']], $row['groups'])], $entries);
        $this->actingAs($koordinator)->post(route('har.pengusahaan.laporan-kegiatan.store'), [...$query, 'category' => 'mesin', 'entries' => $entries])->assertSessionHasNoErrors();
        $this->assertSame(trim($long), HarLaporanKegiatan::query()->whereDate('activity_date', '2026-08-12')->sole()->hasil_pekerjaan);
    }

    /** Each pembangkit keeps its own records: the page files them on the head unit of the TL group. */
    public function test_records_of_a_containerized_and_an_ophar_unit_stay_with_their_pembangkit(): void
    {
        $ul = ServiceUnit::factory()->create();
        $induk = Unit::factory()->create(['service_unit_id' => $ul->id, 'is_active' => true, 'tl_structure' => UnitTlStructure::Terpisah]);
        $containerized = Unit::factory()->create(['service_unit_id' => $ul->id, 'is_active' => true, 'tl_structure' => UnitTlStructure::Containerized]);
        $ophar = Unit::factory()->create(['service_unit_id' => $ul->id, 'is_active' => true, 'tl_structure' => UnitTlStructure::Ophar]);
        foreach ([$induk, $containerized, $ophar] as $unit) {
            $this->activity($unit, [], ["Pekerjaan {$unit->id}"]);
        }

        $this->migrate(self::MOVE);

        $this->assertEquals(
            [[$induk->id, $induk->id], [$induk->id, $containerized->id], [$ophar->id, $ophar->id]],
            HarLaporanKegiatan::query()->orderBy('source_unit_id')->get()->map(fn (HarLaporanKegiatan $entry): array => [$entry->unit_id, $entry->source_unit_id])->all(),
        );

        $input = app(InputCompleteness::class)->build(Unit::query()->whereKey([$induk->id, $containerized->id, $ophar->id])->get(), 8, 2026);
        foreach ([$induk, $containerized, $ophar] as $unit) {
            $tasks = collect(app(HarReportBuilder::class)->monthly($unit->fresh(), 8, 2026)['activities'])->pluck('tasks')->flatten()->all();
            $this->assertSame(["Pekerjaan {$unit->id}"], $tasks);
            $cells = collect($input['units'])->firstWhere('id', $unit->id)['cells'];
            $this->assertSame(1, $cells['har_pengusahaan:har_laporan_kegiatans']['filled'], 'Counted for its own pembangkit.');
        }

        // A user of one pembangkit sees only that pembangkit's entries.
        $this->actingAs($this->userWithRole(RoleName::KoordinatorPemeliharaan, $containerized))
            ->get(route('har.pengusahaan.laporan-kegiatan.index', ['unit_id' => $containerized->id, 'month' => 8, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->has('reports.mesin', 1)->where('reports.mesin.0.groups.0.uraian.0', "Pekerjaan {$containerized->id}"));
    }

    public function test_entries_saved_before_with_a_p_code_fill_only_empty_realisasi_days(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->forUnit($unit)->create(['name' => 'MAK #1', 'is_active' => true]);
        $group = fn (string $code): array => [['mesin' => 'MAK #1', 'judul' => 'Rencana HAR '.$code, 'jenis_har' => $code, 'uraian' => ['Cek']]];
        HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'activity_date' => '2026-08-04', 'groups' => $group('P1')]);
        HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'activity_date' => '2026-08-09', 'groups' => $group('P5')]);
        HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'activity_date' => null, 'groups' => $group('P2')]);
        $jadwal = HarJadwalP0P5::query()->create([
            'unit_id' => $unit->id, 'machine_id' => $machine->id, 'year' => 2026, 'month' => 8,
            'rencana' => ['4' => 'P1'], 'realisasi' => ['9' => 'P2'], 'durasi' => [],
        ]);

        $this->migrate(self::REALISASI);
        $this->migrate(self::REALISASI);

        $this->assertEquals(['4' => 'P1', '9' => 'P2'], $jadwal->fresh()->realisasi);
        $this->assertSame(['4' => 'P1'], $jadwal->fresh()->rencana);
        $this->assertSame(1, HarJadwalP0P5::query()->count());
    }
}
