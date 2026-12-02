<?php

namespace Tests\Feature\Operasi;

use App\Enums\AttendanceCodeType;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Http\Controllers\Operasi\Program5s5rController;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\Operasi5s5rJadwal;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class Program5s5rJadwalTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
    }

    public function test_default_pelaksana_rows_are_pulled_from_unit_shift_operators_ordered_by_shift(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $otherUnit = Unit::factory()->create(['is_active' => true]);

        $opB = Employee::factory()->forUnit($unit)->create([
            'name' => 'Budi Shift B', 'position' => 'Operator', 'regu' => 'B', 'is_shift_leader' => true, 'is_active' => true,
        ]);
        $opAMember = Employee::factory()->forUnit($unit)->create([
            'name' => 'Agus Shift A', 'position' => 'Operator', 'regu' => 'A', 'is_shift_leader' => false, 'is_active' => true,
        ]);
        $opALeader = Employee::factory()->forUnit($unit)->create([
            'name' => 'Zain Shift A', 'position' => 'Operator', 'regu' => 'A', 'is_shift_leader' => true, 'is_active' => true,
        ]);
        $nonShift = Employee::factory()->forUnit($unit)->create([
            'name' => 'La Aka Fuel', 'position' => 'Teknisi Administrasi Fuel Facility', 'regu' => null, 'is_active' => true,
        ]);
        Employee::factory()->forUnit($unit)->create([
            'name' => 'Operator Nonaktif', 'position' => 'Operator', 'regu' => 'C', 'is_active' => false,
        ]);
        Employee::factory()->forUnit($otherUnit)->create([
            'name' => 'Operator Unit Lain', 'position' => 'Operator', 'regu' => 'A', 'is_active' => true,
        ]);

        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        $this->actingAs($user)
            ->get(route('operasi.jadwal.program-5s-5r.index', ['unit_id' => $unit->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operasi/jadwal/program-5s-5r/index')
                ->has('rows', 3)
                ->where('rows.0.employee_id', $opALeader->id)
                ->where('rows.0.shift', 'A')
                ->where('rows.0.pelaksana', 'Zain Shift A')
                ->where('rows.1.employee_id', $opAMember->id)
                ->where('rows.1.shift', 'A')
                ->where('rows.1.pelaksana', 'Agus Shift A')
                ->where('rows.2.employee_id', $opB->id)
                ->where('rows.2.shift', 'B')
                ->where('rows.2.pelaksana', 'Budi Shift B')
                ->has('options.operators', 3)
                ->has('options.employees', 1)
                ->where('options.employees.0.id', $nonShift->id)
            );
    }

    public function test_user_can_save_both_shift_operator_rows_and_custom_pelaksana_rows(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $opA = Employee::factory()->forUnit($unit)->create([
            'name' => 'Muh. Zainuddin', 'position' => 'Operator', 'regu' => 'A', 'is_shift_leader' => true, 'is_active' => true,
        ]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        $this->actingAs($user)
            ->post(route('operasi.jadwal.program-5s-5r.store'), [
                'unit_id' => $unit->id,
                'month' => 11,
                'year' => 2026,
                'rows' => [
                    [
                        'employee_id' => $opA->id,
                        'shift' => 'A',
                        'pelaksana' => 'Muh. Zainuddin',
                        'rencana' => [3, 10, 17, 24],
                        'realisasi' => [3, 10],
                        'target' => 4,
                    ],
                    [
                        'employee_id' => null,
                        'shift' => null,
                        'pelaksana' => 'Tim Kebersihan Custom',
                        'rencana' => [5, 12],
                        'realisasi' => [5],
                        'target' => 2,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $saved = Operasi5s5rJadwal::query()
            ->where('unit_id', $unit->id)
            ->where('year', 2026)
            ->where('month', 11)
            ->orderBy('sort_order')
            ->get();

        $this->assertCount(2, $saved);
        $this->assertSame($opA->id, $saved[0]->employee_id);
        $this->assertSame('A', $saved[0]->shift);
        $this->assertSame('Muh. Zainuddin', $saved[0]->pelaksana);
        $this->assertSame('Muh. Zainuddin (Shift A)', $saved[0]->displayPelaksana());

        $this->assertNull($saved[1]->employee_id);
        $this->assertNull($saved[1]->shift);
        $this->assertSame('Tim Kebersihan Custom', $saved[1]->pelaksana);
        $this->assertSame('Tim Kebersihan Custom', $saved[1]->displayPelaksana());

        // PDF export renders cleanly with both shift operator and custom pelaksana, without a separate Shift column.
        $this->actingAs($user)
            ->get(route('operasi.jadwal.program-5s-5r.pdf', ['unit_id' => $unit->id, 'month' => 11, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        [$view, $data] = app(Program5s5rController::class)->pdfView($unit, 11, 2026);
        $html = view($view, $data)->render();
        $this->assertStringContainsString('Muh. Zainuddin', $html);
        $this->assertStringContainsString('Tim Kebersihan Custom', $html);
        $this->assertStringNotContainsString('>Shift<', $html);
    }

    public function test_employee_id_from_another_unit_is_rejected(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $otherUnit = Unit::factory()->create(['is_active' => true]);
        $foreignEmp = Employee::factory()->forUnit($otherUnit)->create(['regu' => 'A', 'is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        $this->actingAs($user)
            ->post(route('operasi.jadwal.program-5s-5r.store'), [
                'unit_id' => $unit->id,
                'month' => 11,
                'year' => 2026,
                'rows' => [
                    [
                        'employee_id' => $foreignEmp->id,
                        'shift' => 'A',
                        'pelaksana' => $foreignEmp->name,
                        'rencana' => [1],
                        'realisasi' => [],
                        'target' => 1,
                    ],
                ],
            ])
            ->assertSessionHasErrors('rows.0.employee_id');
    }

    public function test_auto_fill_fills_only_rencana_from_morning_shift_days_and_preserves_realisasi_and_custom_rows(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        // No Jadwal Shift yet -> warns cleanly.
        $this->actingAs($user)
            ->post(route('operasi.jadwal.program-5s-5r.auto-fill'), [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
            ])
            ->assertRedirect()
            ->assertSessionHas('toast.type', 'warning');

        $pagi = AttendanceCode::query()->firstOrCreate(
            ['code' => 'P'],
            ['label' => 'Pagi', 'type' => AttendanceCodeType::Shift, 'jam_mulai' => '08:00', 'jam_selesai' => '16:00', 'hitung_hadir' => true, 'sort_order' => 1, 'is_active' => true],
        );
        $sore = AttendanceCode::query()->firstOrCreate(
            ['code' => 'S'],
            ['label' => 'Sore', 'type' => AttendanceCodeType::Shift, 'jam_mulai' => '16:00', 'jam_selesai' => '22:00', 'hitung_hadir' => true, 'sort_order' => 2, 'is_active' => true],
        );
        $malam = AttendanceCode::query()->firstOrCreate(
            ['code' => 'M'],
            ['label' => 'Malam', 'type' => AttendanceCodeType::Shift, 'jam_mulai' => '22:00', 'jam_selesai' => '08:00', 'hitung_hadir' => true, 'sort_order' => 3, 'is_active' => true],
        );
        $off = AttendanceCode::query()->firstOrCreate(
            ['code' => 'OFF'],
            ['label' => 'Libur', 'type' => AttendanceCodeType::Absence, 'jam_mulai' => null, 'jam_selesai' => null, 'hitung_hadir' => false, 'sort_order' => 4, 'is_active' => true],
        );

        $opA = Employee::factory()->forUnit($unit)->create(['name' => 'Op A', 'regu' => 'A', 'is_active' => true]);
        $opB = Employee::factory()->forUnit($unit)->create(['name' => 'Op B', 'regu' => 'B', 'is_active' => true]);

        $schedule = WorkSchedule::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'group_type' => ScheduleGroupType::Shift,
        ]);

        // Only Shift Pagi ('P') dates count: Op A gets [1], Op B gets [3]; Sore ('S'), Malam ('M'), and OFF are excluded.
        WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $opA->id, 'work_date' => '2026-12-01', 'attendance_code_id' => $pagi->id, 'regu' => 'A']);
        WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $opA->id, 'work_date' => '2026-12-02', 'attendance_code_id' => $malam->id, 'regu' => 'A']);
        WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $opA->id, 'work_date' => '2026-12-03', 'attendance_code_id' => $off->id, 'regu' => 'A']);
        WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $opB->id, 'work_date' => '2026-12-01', 'attendance_code_id' => $off->id, 'regu' => 'B']);
        WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $opB->id, 'work_date' => '2026-12-02', 'attendance_code_id' => $sore->id, 'regu' => 'B']);
        WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $opB->id, 'work_date' => '2026-12-03', 'attendance_code_id' => $pagi->id, 'regu' => 'B']);

        $this->actingAs($user)
            ->post(route('operasi.jadwal.program-5s-5r.auto-fill'), [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
                'rows' => [
                    ['employee_id' => $opA->id, 'shift' => 'A', 'pelaksana' => 'Op A', 'rencana' => [1, 2], 'realisasi' => [1], 'target' => 4],
                    ['employee_id' => $opB->id, 'shift' => 'B', 'pelaksana' => 'Op B', 'rencana' => [2, 3], 'realisasi' => [], 'target' => 4],
                    ['employee_id' => null, 'shift' => 'A', 'pelaksana' => 'Regu A', 'rencana' => [], 'realisasi' => [], 'target' => 0],
                    ['employee_id' => null, 'shift' => null, 'pelaksana' => 'Tim Custom', 'rencana' => [10, 20], 'realisasi' => [10], 'target' => 2],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('toast.type', 'success');

        $saved = Operasi5s5rJadwal::query()->where('unit_id', $unit->id)->where('year', 2026)->where('month', 12)->orderBy('sort_order')->get();
        $this->assertCount(4, $saved);
        $this->assertSame([1], $saved[0]->rencana);
        $this->assertSame([1], $saved[0]->realisasi);
        $this->assertSame(1, $saved[0]->target);

        $this->assertSame([3], $saved[1]->rencana);
        $this->assertSame(1, $saved[1]->target);

        $this->assertSame([1], $saved[2]->rencana);
        $this->assertSame(1, $saved[2]->target);

        $this->assertSame([10, 20], $saved[3]->rencana);
        $this->assertSame([10], $saved[3]->realisasi);
        $this->assertSame(2, $saved[3]->target);
    }
}
