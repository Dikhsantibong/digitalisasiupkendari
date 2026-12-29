<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\HarJadwal5s5r;
use App\Models\Unit;
use App\Services\Notifications\ScheduleTaskTracker;
use App\Services\Operator\PresenceRecorder;
use App\Support\HarProgram5s5r;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Jadwal Pelaksanaan 5S 5R Pemeliharaan (user, 2026-12-21): linked to the Input
 * Program 5S 5R Pemeliharaan (realisasi), the notification panel (reminders) and
 * the Jadwal Pemeliharaan hub.
 */
class JadwalProgram5s5rTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return array<string, int>
     */
    private function period(): array
    {
        return ['unit_id' => $this->unit->id, 'month' => 10, 'year' => 2026];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function jadwalRow(array $row = []): array
    {
        return [
            'id' => null,
            'employee_id' => null,
            'uraian' => 'Pelaksanaan 5S 5R Pemeliharaan',
            'target' => 4,
            'rencana' => ['5' => 1, '12' => 1],
            'realisasi' => [],
            'keterangan' => '',
            ...$row,
        ];
    }

    public function test_the_page_opens_with_a_weekly_default_row_and_the_link_to_the_input(): void
    {
        $this->actingAs($this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit))
            ->get(route('har.jadwal.program-5s-5r.index', $this->period()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('har/jadwal/program-5s-5r/index')
                ->has('days', 31)
                ->has('rows', 1)
                ->where('rows.0.uraian', 'Pelaksanaan 5S 5R Pemeliharaan')
                ->where('rows.0.target', 5)
                ->where('links.input', route('har.input.program-5s5r.index', $this->period()))
                ->where('can_write', true));
    }

    public function test_the_jadwal_is_saved_and_the_input_marks_the_realisasi_on_the_jadwal_and_pdf(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);

        $this->actingAs($koordinator)
            ->post(route('har.jadwal.program-5s-5r.store'), $this->period() + ['rows' => [$this->jadwalRow()]])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $saved = HarJadwal5s5r::query()->sole();
        $this->assertEquals(['5' => 1, '12' => 1], $saved->rencana);

        // Input Program 5S 5R on the 5th.
        $this->actingAs($koordinator)
            ->post(route('har.input.program-5s5r.store'), $this->period() + ['rows' => [
                [...HarProgram5s5r::blankRow(5, HarProgram5s5r::DAILY_SHIFT, 'ringkas'), 'kondisi_awal' => 'Baik', 'membersihkan' => true],
            ], 'evidence' => ['5_Pagi' => [UploadedFile::fake()->image('eviden.jpg')]]])
            ->assertSessionHasNoErrors();

        $this->actingAs($koordinator)
            ->get(route('har.jadwal.program-5s-5r.index', $this->period()))
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.realisasi_input', [5])
                ->where('rows.0.realisasi.5', 1)
                ->missing('rows.0.realisasi.12'));

        $this->actingAs($koordinator)
            ->get(route('har.jadwal.program-5s-5r.pdf', $this->period()))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_access_follows_the_har_permissions(): void
    {
        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $this->unit))
            ->get(route('har.jadwal.program-5s-5r.index', $this->period()))
            ->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $this->unit))
            ->post(route('har.jadwal.program-5s-5r.store'), $this->period() + ['rows' => [$this->jadwalRow()]])
            ->assertForbidden();

        $this->assertDatabaseCount('har_jadwal_5s5rs', 0);
    }

    public function test_the_pic_is_notified_reminded_and_the_task_completes_when_the_input_is_filled(): void
    {
        $now = Carbon::parse('2026-10-05 07:00', PresenceRecorder::TIMEZONE)->utc();
        Carbon::setTestNow($now);

        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        $harmes = $this->userWithRole(RoleName::Harmes, $this->unit);
        $employee = Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $harmes->id, 'position' => 'Harmes', 'is_active' => true]);

        $this->actingAs($koordinator)
            ->post(route('har.jadwal.program-5s-5r.store'), $this->period() + ['rows' => [$this->jadwalRow(['employee_id' => $employee->id])]])
            ->assertSessionHasNoErrors();

        $keys = $harmes->notifications()->get()->map(fn ($n): string => (string) $n->data['key'])->all();
        $this->assertTrue(
            collect($keys)->contains(fn (string $key): bool => str_starts_with($key, "jadwal-baru:har:5s-5r:{$this->unit->id}:2026-10-05:")),
            'Expected a new-schedule notification: '.json_encode($keys),
        );

        $tracker = app(ScheduleTaskTracker::class);
        $pending = collect($tracker->forUser($harmes, $now))->where('table_key', 'har:5s-5r')->values();
        $this->assertCount(1, $pending);
        $this->assertTrue($pending[0]['requires_input']);
        $this->assertFalse($pending[0]['completed']);
        $this->assertStringStartsWith('/har/input/program-5s5r?', (string) $pending[0]['url']);
        $this->assertStringContainsString('day=5', (string) $pending[0]['url']);

        $this->actingAs($harmes)
            ->post(route('har.input.program-5s5r.store'), $this->period() + ['rows' => [
                [...HarProgram5s5r::blankRow(5, HarProgram5s5r::DAILY_SHIFT, 'rapi'), 'kondisi_awal' => 'Baik', 'merapikan' => true],
            ], 'evidence' => ['5_Pagi' => [UploadedFile::fake()->image('eviden.jpg')]]])
            ->assertSessionHasNoErrors();

        $done = collect($tracker->forUser($harmes, $now))->where('table_key', 'har:5s-5r')->values();
        $this->assertTrue($done[0]['completed']);
    }

    public function test_a_row_without_pic_is_the_task_of_every_harmes_and_harlist_of_the_unit(): void
    {
        $now = Carbon::parse('2026-10-05 07:00', PresenceRecorder::TIMEZONE)->utc();
        Carbon::setTestNow($now);

        $harlist = $this->userWithRole(RoleName::Harlist, $this->unit);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $harlist->id, 'position' => 'Harlist', 'is_active' => true]);
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        Employee::factory()->create(['unit_id' => $this->unit->id, 'user_id' => $operator->id, 'position' => 'Operator', 'is_active' => true]);

        HarJadwal5s5r::query()->create([
            'unit_id' => $this->unit->id,
            'year' => 2026,
            'month' => 10,
            'uraian' => 'Pelaksanaan 5S 5R Pemeliharaan',
            'target' => 4,
            'rencana' => ['5' => 1],
            'realisasi' => [],
        ]);

        $tracker = app(ScheduleTaskTracker::class);
        $this->assertCount(1, collect($tracker->forUser($harlist, $now))->where('table_key', 'har:5s-5r'));
        $this->assertCount(0, collect($tracker->forUser($operator, $now))->where('table_key', 'har:5s-5r'));
    }
}
