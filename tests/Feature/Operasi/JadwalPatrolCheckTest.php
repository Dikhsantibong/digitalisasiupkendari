<?php

namespace Tests\Feature\Operasi;

use App\Enums\AttendanceCodeType;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\OperasiPatrolCheckEntry;
use App\Models\OperasiPatrolCheckJadwal;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Notifications\ScheduleTaskTracker;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class JadwalPatrolCheckTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private User $koordinator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true, 'name' => 'PLTD Poasia']);
        $this->koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_auto_fill_takes_each_regus_shift_from_the_jadwal_shift_and_keeps_hand_ticks(): void
    {
        // No Jadwal Shift yet: a clean warning, nothing saved.
        $this->actingAs($this->koordinator)
            ->post(route('operasi.jadwal.patrol-check.auto-fill'), ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026])
            ->assertSessionHas('toast.type', 'warning');
        $this->assertSame(0, OperasiPatrolCheckJadwal::query()->count());

        $this->seedShiftSchedule();
        OperasiPatrolCheckJadwal::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'regu' => 'A',
            'rencana' => ['9' => 'P'], 'realisasi' => [9],
        ]);

        $this->actingAs($this->koordinator)
            ->post(route('operasi.jadwal.patrol-check.auto-fill'), ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026])
            ->assertSessionHas('toast.type', 'success');

        $rows = OperasiPatrolCheckJadwal::query()->where('unit_id', $this->unit->id)->orderBy('sort_order')->get()->keyBy('regu');
        $this->assertSame(['A', 'B', 'C', 'D'], $rows->keys()->all());
        // A: Pagi on the 1st, Malam on the 2nd, OFF on the 3rd (left out).
        $this->assertSame(['1' => 'P', '2' => 'M'], $rows['A']->rencana);
        $this->assertSame([9], $rows['A']->realisasi, 'Hand-ticked realisasi is kept.');
        $this->assertSame(['1' => 'S', '3' => 'P'], $rows['B']->rencana);
        $this->assertSame([], $rows['D']->rencana);
    }

    public function test_realisasi_follows_the_patrol_check_input_of_the_regu(): void
    {
        OperasiPatrolCheckJadwal::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'regu' => 'A',
            'rencana' => ['1' => 'P', '2' => 'M', '5' => 'P'], 'realisasi' => [5],
        ]);
        OperasiPatrolCheckJadwal::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'regu' => 'B',
            'rencana' => ['1' => 'S', '2' => 'P'], 'realisasi' => [],
        ]);

        $sheet = OperasiPatrolCheckMesin::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'nama_mesin' => 'MIRRLEES #1',
            'format' => OperasiPatrolCheckMesin::FORMAT_CHECKLIST,
        ]);
        // Regu A on the 1st (names its regu); a period-only entry on the 2nd (Pagi → regu B that day).
        $this->entry($sheet, '2026-12-01', 'Shift A (Pagi)');
        $this->entry($sheet, '2026-12-02', 'Pagi');

        $this->actingAs($this->koordinator)
            ->get(route('operasi.jadwal.patrol-check.index', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operasi/jadwal/patrol-check/index')
                ->has('rows', 4)
                ->where('rows.0.regu', 'A')
                ->where('rows.0.realisasi_input', [1])
                ->where('rows.0.realisasi', [1, 5])
                ->where('rows.0.performance', 67)
                ->where('rows.1.regu', 'B')
                ->where('rows.1.realisasi_input', [2])
                ->where('rows.1.performance', 50)
                ->where('can_write', true));
    }

    public function test_store_saves_plan_and_hand_ticks_and_only_the_koordinator_may_write(): void
    {
        $payload = [
            'unit_id' => $this->unit->id,
            'month' => 12,
            'year' => 2026,
            'rows' => [
                ['regu' => 'A', 'rencana' => ['1' => 'P', '40' => 'P', '2' => 'X'], 'realisasi' => [1]],
            ],
        ];

        // Invalid shift code is rejected.
        $this->actingAs($this->koordinator)->post(route('operasi.jadwal.patrol-check.store'), $payload)
            ->assertSessionHasErrors('rows.0.rencana.2');

        $payload['rows'][0]['rencana'] = ['1' => 'P', '40' => 'P', '3' => 'S'];
        $this->actingAs($this->koordinator)->post(route('operasi.jadwal.patrol-check.store'), $payload)
            ->assertSessionHasNoErrors();

        $row = OperasiPatrolCheckJadwal::query()->where('regu', 'A')->sole();
        $this->assertSame(['1' => 'P', '3' => 'S'], $row->rencana, 'Days outside the month are dropped.');
        $this->assertSame([1], $row->realisasi);

        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->actingAs($operator)->post(route('operasi.jadwal.patrol-check.store'), $payload)->assertForbidden();
        $this->actingAs($operator)->post(route('operasi.jadwal.patrol-check.auto-fill'), $payload)->assertForbidden();
    }

    public function test_the_regu_on_duty_gets_the_patrol_check_task_until_it_is_input(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        Employee::factory()->forUnit($this->unit)->create(['user_id' => $operator->id, 'position' => 'Operator', 'regu' => 'A', 'is_active' => true]);
        $offDuty = $this->userWithRole(RoleName::Operator, $this->unit);
        Employee::factory()->forUnit($this->unit)->create(['user_id' => $offDuty->id, 'position' => 'Operator', 'regu' => 'D', 'is_active' => true]);

        OperasiPatrolCheckJadwal::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'regu' => 'A',
            'rencana' => ['5' => 'P'], 'realisasi' => [],
        ]);

        $at = Carbon::parse('2026-12-05 09:00', PresenceRecorder::TIMEZONE);
        Carbon::setTestNow($at);
        $tracker = app(ScheduleTaskTracker::class);

        $tasks = collect($tracker->forUser($operator, $at))->where('table_key', 'operasi:patrol-check')->values();
        $this->assertCount(1, $tasks);
        $this->assertFalse($tasks[0]['completed']);
        $this->assertStringStartsWith('/operasi/input/patrol-check-mesin?', (string) $tasks[0]['url']);
        $this->assertStringContainsString('tanggal=2026-12-05', (string) $tasks[0]['url']);
        $this->assertCount(0, collect($tracker->forUser($offDuty, $at))->where('table_key', 'operasi:patrol-check'));

        $sheet = OperasiPatrolCheckMesin::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'nama_mesin' => 'MIRRLEES #1',
            'format' => OperasiPatrolCheckMesin::FORMAT_CHECKLIST,
        ]);
        $this->entry($sheet, '2026-12-05', 'Shift A (Pagi)', $operator);

        $done = collect(app(ScheduleTaskTracker::class)->forUser($operator, $at))->where('table_key', 'operasi:patrol-check')->values();
        $this->assertTrue($done[0]['completed']);
    }

    public function test_pdf_renders_the_plan_and_realisasi(): void
    {
        OperasiPatrolCheckJadwal::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'regu' => 'A',
            'rencana' => ['1' => 'P'], 'realisasi' => [1],
        ]);

        $this->actingAs($this->koordinator)
            ->get(route('operasi.jadwal.patrol-check.pdf', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    private function entry(OperasiPatrolCheckMesin $sheet, string $date, string $shift, ?User $by = null): void
    {
        OperasiPatrolCheckEntry::query()->create([
            'patrol_check_mesin_id' => $sheet->id,
            'tanggal' => $date,
            'shift' => $shift,
            'jam' => '09:00',
            'operator_name' => 'Operator',
            'items' => [],
            'input_by' => $by?->id,
        ]);
    }

    private function seedShiftSchedule(): void
    {
        $codes = [];
        foreach ([['P', 'Pagi', '08:00', '16:00', true], ['S', 'Sore', '16:00', '24:00', true], ['M', 'Malam', '00:00', '08:00', true], ['OFF', 'Libur', null, null, false]] as $i => [$code, $label, $from, $to, $hadir]) {
            $codes[$code] = AttendanceCode::query()->firstOrCreate(
                ['code' => $code],
                ['label' => $label, 'type' => $hadir ? AttendanceCodeType::Shift : AttendanceCodeType::Absence, 'jam_mulai' => $from, 'jam_selesai' => $to, 'hitung_hadir' => $hadir, 'sort_order' => $i, 'is_active' => true],
            );
        }

        $schedule = WorkSchedule::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'group_type' => ScheduleGroupType::Shift,
        ]);

        $plan = [
            'A' => ['2026-12-01' => 'P', '2026-12-02' => 'M', '2026-12-03' => 'OFF'],
            'B' => ['2026-12-01' => 'S', '2026-12-03' => 'P'],
        ];

        foreach ($plan as $regu => $days) {
            // Two operators per regu, as on a real roster.
            foreach ([1, 2] as $n) {
                $employee = Employee::factory()->forUnit($this->unit)->create(['name' => "Op {$regu}{$n}", 'regu' => $regu, 'is_active' => true]);
                foreach ($days as $date => $code) {
                    WorkScheduleEntry::query()->create([
                        'work_schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'work_date' => $date,
                        'attendance_code_id' => $codes[$code]->id, 'regu' => $regu,
                    ]);
                }
            }
        }
    }
}
