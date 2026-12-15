<?php

namespace Tests\Feature\Har;

use App\Enums\MaintenanceScope;
use App\Enums\RoleName;
use App\Enums\SchedulePlanType;
use App\Models\Employee;
use App\Models\HarJadwalP0P5;
use App\Models\HarLubeQuality;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Models\Unit;
use App\Models\User;
use App\Services\Notifications\ScheduleTaskTracker;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Rencana & Realisasi Pemeliharaan (Akses 2) shares its P0 - P5 days with the
 * Jadwal / Laporan P0 - P5 (Akses 1), and the air / pelumas sheets are also the
 * Jadwal Pengukuran Kualitas Air / Monitoring Pelumas (user, 2026-12-10).
 */
class RencanaRealisasiSyncTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $machine;

    /** @var array{unit_id: int, month: int, year: int} */
    private array $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
        $this->machine = Machine::factory()->forUnit($this->unit)->create(['is_active' => true]);
        $this->period = ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026];
    }

    public function test_the_jadwal_p0_p5_fills_the_pengusahaan_sheets(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);

        $this->actingAs($koordinator)->post(route('har.jadwal.p0-p5.store'), $this->period + ['rows' => [[
            'machine_id' => $this->machine->id,
            'rencana' => ['3' => 'P1', '17' => 'P2'],
            'realisasi' => ['3' => 'P1'],
            'durasi' => ['3' => '2'],
        ]]])->assertSessionHasNoErrors();

        $sheet = fn (SchedulePlanType $plan): MaintenanceSchedule => MaintenanceSchedule::query()
            ->where('engine_id', $this->machine->id)->where('scope', MaintenanceScope::Har->value)->where('plan_type', $plan->value)->sole();
        $this->assertSame(['3' => 'P1', '17' => 'P2'], $sheet(SchedulePlanType::Rencana)->schedule_data);
        $this->assertSame(['3' => 'P1'], $sheet(SchedulePlanType::Realisasi)->schedule_data);
        $this->assertSame(['3' => '2'], $sheet(SchedulePlanType::Realisasi)->durasi_data);

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unit))
            ->get(route('har.pengusahaan.rencana-realisasi.index', $this->period))
            ->assertInertia(fn ($page) => $page
                ->where('scopes.har.0.rencana.days.17', 'P2')
                ->where('scopes.har.0.realisasi.days.3', 'P1')
                ->where('scopes.har.0.realisasi.durasi.3', '2'));
    }

    public function test_pengusahaan_sheets_save_independently_without_mutating_jadwal_p0_p5(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        $this->actingAs($koordinator)->post(route('har.jadwal.p0-p5.store'), $this->period + ['rows' => [[
            'machine_id' => $this->machine->id,
            'rencana' => ['3' => 'P1'],
            'realisasi' => ['3' => 'P1'],
            'durasi' => ['3' => '2'],
        ]]])->assertSessionHasNoErrors();

        $tl = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unit);
        $row = fn (array $days, array $durasi = []): array => [
            'engine_id' => $this->machine->id, 'days' => $days, 'durasi' => $durasi,
            'jam_operasi' => '18500', 'keterangan' => 'Catatan TL', 'status_note' => '',
        ];

        $this->actingAs($tl)->post(route('har.pengusahaan.rencana-realisasi.store'), $this->period + ['sheets' => [
            ['scope' => 'har', 'plan_type' => 'rencana', 'rows' => [$row(['8' => 'P0', '22' => 'P3'])]],
            ['scope' => 'har', 'plan_type' => 'realisasi', 'rows' => [$row(['8' => 'P0'], ['8' => '1'])]],
            ['scope' => 'air', 'plan_type' => 'rencana', 'rows' => [$row(['5' => 'v'])]],
        ]])->assertSessionHasNoErrors();

        // Source Jadwal P0-P5 in Akses 1 remains untouched by Pengusahaan edits.
        $jadwal = HarJadwalP0P5::query()->where('machine_id', $this->machine->id)->sole();
        $this->assertSame(['3' => 'P1'], $jadwal->rencana);
        $this->assertSame(['3' => 'P1'], $jadwal->realisasi);
        $this->assertSame(['3' => '2'], $jadwal->durasi);
        $this->assertSame('Catatan TL', MaintenanceSchedule::query()->where('scope', 'har')->where('plan_type', 'rencana')->sole()->keterangan);

        // Reloading Pengusahaan keeps its own saved edits instead of re-overwriting from Jadwal P0-P5.
        $this->actingAs($tl)
            ->get(route('har.pengusahaan.rencana-realisasi.index', $this->period))
            ->assertInertia(fn ($page) => $page
                ->where('scopes.har.0.rencana.days.22', 'P3')
                ->missing('scopes.har.0.rencana.days.3')
                ->where('scopes.har.0.realisasi.days.8', 'P0'));

        // Akses 1 Jadwal P0-P5 page still shows the original Akses 1 values.
        $this->actingAs($koordinator)
            ->get(route('har.jadwal.p0-p5.index', $this->period))
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.rencana.3', 'P1')
                ->missing('rows.0.rencana.22'));
    }

    public function test_the_air_and_pelumas_jadwal_edit_the_same_sheets_only(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        MaintenanceSchedule::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'engine_id' => $this->machine->id,
            'scope' => 'pelumas', 'plan_type' => 'rencana', 'schedule_data' => ['4' => 'v'],
        ]);

        $this->actingAs($koordinator)->get(route('har.jadwal.monitoring-pelumas.index', $this->period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('har/jadwal/monitoring-pelumas/index')
                ->where('jadwal.scope', 'pelumas')
                ->where('scopes.pelumas.0.rencana.days.4', 'v')
                ->where('can_write', true));

        $this->actingAs($koordinator)->post(route('har.jadwal.pengukuran-air.store'), $this->period + ['sheets' => [
            ['scope' => 'air', 'plan_type' => 'rencana', 'rows' => [['engine_id' => $this->machine->id, 'days' => ['9' => 'v']]]],
            ['scope' => 'air', 'plan_type' => 'realisasi', 'rows' => [['engine_id' => $this->machine->id, 'days' => ['9' => 'v']]]],
        ]])->assertSessionHasNoErrors();

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->unit))
            ->get(route('har.pengusahaan.rencana-realisasi.index', $this->period))
            ->assertInertia(fn ($page) => $page->where('scopes.air.0.realisasi.days.9', 'v')->where('scopes.pelumas.0.rencana.days.4', 'v'));

        // The air jadwal cannot write another scope.
        $this->actingAs($koordinator)->post(route('har.jadwal.pengukuran-air.store'), $this->period + ['sheets' => [
            ['scope' => 'har', 'plan_type' => 'rencana', 'rows' => [['engine_id' => $this->machine->id, 'days' => ['1' => 'P1']]]],
        ]])->assertSessionHasErrors('sheets.0.scope');
        $this->assertFalse(HarJadwalP0P5::query()->exists());

        $this->actingAs($this->userWithRole(RoleName::Operator, $this->unit))
            ->get(route('har.jadwal.pengukuran-air.index', $this->period))->assertForbidden();
    }

    public function test_the_pdm_lube_quality_test_dates_are_pelumas_realisasi(): void
    {
        HarLubeQuality::query()->create(['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-12-11', 'parameters' => []]);
        MaintenanceSchedule::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'engine_id' => $this->machine->id,
            'scope' => 'pelumas', 'plan_type' => 'realisasi', 'schedule_data' => ['2' => 'v'],
        ]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit))
            ->get(route('har.jadwal.monitoring-pelumas.index', $this->period))
            ->assertInertia(fn ($page) => $page
                ->where('scopes.pelumas.0.realisasi.days.2', 'v')
                ->where('scopes.pelumas.0.realisasi.days.11', 'v')
                ->missing('scopes.pelumas.0.rencana.days.11')
                ->missing('scopes.air.0.realisasi.days.11'));
    }

    public function test_the_air_and_pelumas_jadwal_show_in_tugas_hari_ini_until_realised(): void
    {
        $now = Carbon::parse('2026-12-11 07:00', PresenceRecorder::TIMEZONE)->utc();
        Carbon::setTestNow($now);

        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $koordinator->id, 'is_active' => true]);
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $operator->id, 'is_active' => true]);

        foreach (['air', 'pelumas'] as $scope) {
            MaintenanceSchedule::query()->create([
                'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'engine_id' => $this->machine->id,
                'scope' => $scope, 'plan_type' => 'rencana', 'schedule_data' => ['11' => 'v'],
            ]);
        }

        $tracker = app(ScheduleTaskTracker::class);
        $task = fn (User $user, string $key) => collect($tracker->forUser($user, $now))->firstWhere('table_key', $key);

        $air = $task($koordinator, 'har:pengukuran-air');
        $pelumas = $task($koordinator, 'har:monitoring-pelumas');
        $this->assertNotNull($air);
        $this->assertNotNull($pelumas);
        $this->assertFalse($air['completed']);
        $this->assertFalse($pelumas['completed']);
        $this->assertTrue($pelumas['requires_input']);
        $this->assertNull($task($operator, 'har:pengukuran-air'));

        // Air: done once the realisasi of that mesin & day is marked.
        $this->actingAs($koordinator)->post(route('har.jadwal.pengukuran-air.store'), $this->period + ['sheets' => [[
            'scope' => 'air', 'plan_type' => 'realisasi', 'rows' => [['engine_id' => $this->machine->id, 'days' => ['11' => 'v']]],
        ]]])->assertSessionHasNoErrors();
        $this->assertTrue($task($koordinator, 'har:pengukuran-air')['completed']);
        $this->assertFalse($task($koordinator, 'har:monitoring-pelumas')['completed']);

        // Pelumas: done by the Formulir PdM Pengukuran Kualitas Pelumas of that mesin & day.
        HarLubeQuality::query()->create(['unit_id' => $this->unit->id, 'machine_id' => $this->machine->id, 'test_date' => '2026-12-11', 'parameters' => []]);
        $this->assertTrue($task($koordinator, 'har:monitoring-pelumas')['completed']);

        Carbon::setTestNow();
    }
}
