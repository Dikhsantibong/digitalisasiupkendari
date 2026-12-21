<?php

namespace Tests\Feature\Operasi;

use App\Enums\AttendanceCodeType;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Http\Controllers\Operasi\JadwalPatrolCheckController;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\Machine;
use App\Models\OperasiPatrolCheckEntry;
use App\Models\OperasiPatrolCheckJadwal;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Notifications\ScheduleCatalog;
use App\Services\Notifications\ScheduleReminders;
use App\Services\Notifications\ScheduleTaskTracker;
use App\Services\Operasi\PatrolCheckMachineState;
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
        $operator1 = $this->userWithRole(RoleName::Operator, $this->unit);
        Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $operator1->id, 'name' => 'Muh. Zainuddin', 'position' => 'Operator',
            'regu' => 'A', 'is_shift_leader' => true, 'is_active' => true,
        ]);
        $operator2 = $this->userWithRole(RoleName::Operator, $this->unit);
        Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $operator2->id, 'name' => 'La Ode', 'position' => 'Operator',
            'regu' => 'A', 'is_shift_leader' => false, 'is_active' => true,
        ]);
        $operatorB = $this->userWithRole(RoleName::Operator, $this->unit);
        Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $operatorB->id, 'name' => 'Yan Kristo', 'position' => 'Operator',
            'regu' => 'B', 'is_shift_leader' => true, 'is_active' => true,
        ]);
        $offDuty = $this->userWithRole(RoleName::Operator, $this->unit);
        Employee::factory()->forUnit($this->unit)->create(['user_id' => $offDuty->id, 'position' => 'Operator', 'regu' => 'D', 'is_active' => true]);

        OperasiPatrolCheckJadwal::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'regu' => 'A',
            'rencana' => ['5' => 'P'], 'realisasi' => [],
        ]);
        OperasiPatrolCheckJadwal::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'regu' => 'B',
            'rencana' => ['5' => 'S'], 'realisasi' => [],
        ]);

        // Even with a shift leader assigned to Regu A, Jadwal & PDF show "Regu A" without user names.
        $this->actingAs($this->koordinator)
            ->get(route('operasi.jadwal.patrol-check.index', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.pelaksana', 'Regu A')
                ->where('rows.1.pelaksana', 'Regu B'));

        [$pdfView, $pdfData] = app(JadwalPatrolCheckController::class)->pdfView($this->unit, 12, 2026);
        $pdfHtml = view($pdfView, $pdfData)->render();
        $this->assertStringContainsString('Regu A', $pdfHtml);
        $this->assertStringNotContainsString('Muh. Zainuddin', $pdfHtml);

        $at = Carbon::parse('2026-12-05 07:00', PresenceRecorder::TIMEZONE);
        Carbon::setTestNow($at);

        // Notifications are dispatched to EVERY user in the scheduled shift/regu, without leader names.
        app(ScheduleReminders::class)->run($at);
        foreach ([$operator1, $operator2] as $op) {
            $notif = $op->notifications()->where('data->module', 'operasi')->firstOrFail();
            $this->assertStringContainsString('Regu A', (string) $notif->data['title']);
            $this->assertStringContainsString('Regu A', (string) $notif->data['body']);
            $this->assertStringNotContainsString('Muh. Zainuddin', (string) $notif->data['body']);
        }
        $this->assertGreaterThan(0, $operatorB->notifications()->count());
        $this->assertSame(0, $offDuty->notifications()->count());

        $tracker = app(ScheduleTaskTracker::class);
        foreach ([$operator1, $operator2] as $op) {
            $tasks = collect($tracker->forUser($op, $at))->where('table_key', 'operasi:patrol-check')->values();
            $this->assertCount(1, $tasks);
            $this->assertFalse($tasks[0]['completed']);
            $this->assertStringStartsWith('/operasi/input/patrol-check-mesin?', (string) $tasks[0]['url']);
            $this->assertStringContainsString('tanggal=2026-12-05', (string) $tasks[0]['url']);
        }
        $this->assertCount(0, collect($tracker->forUser($offDuty, $at))->where('table_key', 'operasi:patrol-check'));

        // One operator in Regu A submits Patrol Check Mesin -> completed for ALL operators in Regu A, while Regu B stays pending.
        $sheet = OperasiPatrolCheckMesin::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'nama_mesin' => 'MIRRLEES #1',
            'format' => OperasiPatrolCheckMesin::FORMAT_CHECKLIST,
        ]);
        $this->entry($sheet, '2026-12-05', 'Shift A (Pagi)', $operator1);

        $freshTracker = app(ScheduleTaskTracker::class);
        foreach ([$operator1, $operator2] as $op) {
            $done = collect($freshTracker->forUser($op, $at))->where('table_key', 'operasi:patrol-check')->values();
            $this->assertTrue($done[0]['completed']);
        }
        $reguBTasks = collect($freshTracker->forUser($operatorB, $at))->where('table_key', 'operasi:patrol-check')->values();
        $this->assertFalse($reguBTasks[0]['completed']);

        // Repeat reminder cycle (+2h): Regu A receives no further repeat reminders, while Regu B still does.
        $later = Carbon::parse('2026-12-05 11:05', PresenceRecorder::TIMEZONE);
        Carbon::setTestNow($later);
        $beforeOp2 = $operator2->notifications()->count();
        $beforeOpB = $operatorB->notifications()->count();
        app(ScheduleReminders::class)->run($later);
        $this->assertSame($beforeOp2, $operator2->notifications()->count());
        $this->assertGreaterThan($beforeOpB, $operatorB->notifications()->count());
    }

    public function test_kepatuhan_skips_the_patrol_check_of_a_shift_when_every_machine_was_not_operating(): void
    {
        $m1 = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MIRRLEES #1']);
        $m2 = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true, 'name' => 'MIRRLEES #2']);
        Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => false, 'name' => 'RUSAK']);

        OperasiPatrolCheckJadwal::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'regu' => 'A',
            'rencana' => ['10' => 'P', '11' => 'S', '12' => 'M', '15' => 'P'], 'realisasi' => [],
        ]);
        OperasiPatrolCheckJadwal::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'regu' => 'B',
            'rencana' => ['10' => 'S', '11' => 'P'], 'realisasi' => [],
        ]);

        $status = fn (Machine $machine, string $date, array $statuses) => OperatorLogsheet::factory()->create([
            'unit_id' => $this->unit->id, 'engine_id' => $machine->id, 'log_date' => $date,
            'slot_statuses' => $statuses, 'machine_status' => end($statuses),
        ]);
        // 10th: both machines stopped all day (RSH / FO) -> no patrol check due.
        $status($m1, '2026-12-10', ['01:00' => 'RSH']);
        $status($m2, '2026-12-10', ['01:00' => 'FO']);
        // 11th: MIRRLEES #1 goes OPS at 17:00 -> Sore (A) is due, Pagi (B) is not.
        $status($m1, '2026-12-11', ['01:00' => 'RSH', '17:00' => 'OPS']);
        $status($m2, '2026-12-11', ['01:00' => 'FO']);
        // 12th Malam runs to 08:00 on the 13th; MIRRLEES #1 starts at 06:00 on the 13th -> due.
        $status($m1, '2026-12-12', ['01:00' => 'RSH', '17:30' => 'RSH']);
        $status($m2, '2026-12-12', ['01:00' => 'FO']);
        $status($m1, '2026-12-13', ['06:00' => 'OPS']);
        // 15th: MIRRLEES #1 MO; MIRRLEES #2 has no logsheet but stays FO from the days before -> not due.
        $status($m1, '2026-12-15', ['01:00' => 'MO']);

        $table = collect(app(ScheduleCatalog::class)->tables())->firstWhere('key', 'operasi:patrol-check');
        $dates = collect([10, 11, 12, 15])->map(fn (int $day): Carbon => Carbon::create(2026, 12, $day, 0, 0, 0, PresenceRecorder::TIMEZONE))->all();
        $missed = app(ScheduleTaskTracker::class)->auditMissedTasksForTable($table, $dates, [$this->unit->id], [$this->unit->id => $this->unit->name]);

        $this->assertEqualsCanonicalizing(
            ['2026-12-11|A', '2026-12-12|A'],
            collect($missed)->map(fn (array $item): string => $item['date'].'|'.$item['regu'])->all(),
        );

        // The state service on its own.
        $state = app(PatrolCheckMachineState::class);
        $this->assertTrue($state->noMachineRunning($this->unit->id, Carbon::parse('2026-12-11'), 'P'));
        $this->assertFalse($state->noMachineRunning($this->unit->id, Carbon::parse('2026-12-11'), 'S'));
        $this->assertFalse($state->noMachineRunning($this->unit->id, Carbon::parse('2026-12-11'), null));
        $this->assertFalse(app(PatrolCheckMachineState::class)->noMachineRunning(Unit::factory()->create()->id, Carbon::parse('2026-12-10'), 'P'), 'A unit without machines stays due.');
        $unknown = Unit::factory()->create();
        Machine::factory()->create(['unit_id' => $unknown->id, 'is_active' => true]);
        $this->assertFalse(app(PatrolCheckMachineState::class)->noMachineRunning($unknown->id, Carbon::parse('2026-12-10'), 'P'), 'A machine without any status counts as operating.');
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
