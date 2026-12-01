<?php

namespace Tests\Feature\Har;

use App\Enums\AttendanceCodeType;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\HarJadwalPatrolCheck;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class JadwalPatrolCheckTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_super_admin_can_view_jadwal_patrol_check_page_and_filters_operators(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia Containerized', 'is_active' => true]);

        // Create Operator (should appear)
        $operator1 = Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'AMIRULLAH',
            'position' => 'Operator',
            'is_active' => true,
        ]);
        $operator2 = Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'RIDWAN B.',
            'position' => 'Operator',
            'is_active' => true,
        ]);

        // Create Manager UL, Staf, TL (should NOT appear)
        Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'MANAGER JOHN',
            'position' => 'Manager UL',
            'is_active' => true,
        ]);
        Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'STAF JANE',
            'position' => 'Staf Pemeliharaan',
            'is_active' => true,
        ]);
        Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'TL BOB',
            'position' => 'Team Leader Pemeliharaan',
            'is_active' => true,
        ]);

        $response = $this->actingAs($superAdmin)->get(route('har.jadwal.patrol-check.index', [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('har/jadwal/patrol-check/index')
            ->has('unit')
            ->has('days')
            ->has('target_working_days')
            ->has('rows', 2)
            ->where('rows.0.name', 'AMIRULLAH')
            ->where('rows.1.name', 'RIDWAN B.')
        );
    }

    public function test_unit_user_can_only_access_their_unit(): void
    {
        $unit1 = Unit::factory()->create(['name' => 'Unit 1', 'is_active' => true]);
        $unit2 = Unit::factory()->create(['name' => 'Unit 2', 'is_active' => true]);

        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit1);

        // Accessing unit1 succeeds
        $response = $this->actingAs($user)->get(route('har.jadwal.patrol-check.index', [
            'unit_id' => $unit1->id,
            'month' => 8,
            'year' => 2026,
        ]));
        $response->assertOk();

        // Accessing unit2 is forbidden
        $responseForbidden = $this->actingAs($user)->get(route('har.jadwal.patrol-check.index', [
            'unit_id' => $unit2->id,
            'month' => 8,
            'year' => 2026,
        ]));
        $responseForbidden->assertForbidden();
    }

    public function test_can_save_and_retrieve_jadwal_patrol_check(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['is_active' => true]);
        $operator = Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'AMIRULLAH',
            'position' => 'Operator',
            'is_active' => true,
        ]);

        $payload = [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
            'rows' => [
                [
                    'employee_id' => $operator->id,
                    'rencana' => ['3' => '1', '7' => '1', '13' => '1', '20' => '1', '27' => '1'],
                    'realisasi' => ['3' => '1', '7' => '1', '13' => '1', '20' => '1', '27' => '1'],
                ],
            ],
        ];

        $response = $this->actingAs($superAdmin)->post(route('har.jadwal.patrol-check.store'), $payload);

        $response->assertRedirect();
        $response->assertSessionHas('toast.type', 'success');

        $this->assertDatabaseHas('har_jadwal_patrol_checks', [
            'unit_id' => $unit->id,
            'employee_id' => $operator->id,
            'month' => 8,
            'year' => 2026,
        ]);

        $record = HarJadwalPatrolCheck::query()->first();
        $this->assertNotNull($record);
        $this->assertEquals(['3' => '1', '7' => '1', '13' => '1', '20' => '1', '27' => '1'], $record->rencana);
        $this->assertEquals(['3' => '1', '7' => '1', '13' => '1', '20' => '1', '27' => '1'], $record->realisasi);

        // Retrieve and check via index
        $indexResponse = $this->actingAs($superAdmin)->get(route('har.jadwal.patrol-check.index', [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
        ]));

        $indexResponse->assertOk();
        $indexResponse->assertInertia(fn ($page) => $page
            ->where('rows.0.rencana.3', '1')
            ->where('rows.0.realisasi.3', '1')
        );
    }

    public function test_auto_fill_gives_each_working_shift_one_petugas_from_the_jadwal_shift(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);

        $budi = Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'BUDI', 'position' => 'Harmes', 'is_active' => true]);
        $andi = Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'ANDI', 'position' => 'Harlist', 'is_active' => true]);
        $cici = Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'CICI', 'position' => 'Harlist', 'is_active' => true]);

        // Nothing in the Jadwal Shift yet: a warning, nothing saved.
        $this->actingAs($koordinator)
            ->post(route('har.jadwal.patrol-check.auto-fill'), ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026])
            ->assertSessionHas('toast.type', 'warning');
        $this->assertSame(0, HarJadwalPatrolCheck::query()->count());

        $pagi = AttendanceCode::query()->firstOrCreate(['code' => 'P'], ['label' => 'Pagi', 'type' => AttendanceCodeType::Shift, 'jam_mulai' => '08:00', 'jam_selesai' => '16:00', 'hitung_hadir' => true, 'sort_order' => 1, 'is_active' => true]);
        $sore = AttendanceCode::query()->firstOrCreate(['code' => 'S'], ['label' => 'Sore', 'type' => AttendanceCodeType::Shift, 'jam_mulai' => '16:00', 'jam_selesai' => '24:00', 'hitung_hadir' => true, 'sort_order' => 2, 'is_active' => true]);
        $off = AttendanceCode::query()->firstOrCreate(['code' => 'OFF'], ['label' => 'Libur', 'type' => AttendanceCodeType::Absence, 'jam_mulai' => null, 'jam_selesai' => null, 'hitung_hadir' => false, 'sort_order' => 9, 'is_active' => true]);

        $schedule = WorkSchedule::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 12, 'group_type' => ScheduleGroupType::NonShift]);
        $plan = [
            // Day 1: all three on Pagi -> one petugas. Day 2: Andi & Cici Pagi, Budi Sore -> one per shift. Day 3: Budi OFF only.
            [$budi, '2026-12-01', $pagi], [$andi, '2026-12-01', $pagi], [$cici, '2026-12-01', $pagi],
            [$andi, '2026-12-02', $pagi], [$cici, '2026-12-02', $pagi], [$budi, '2026-12-02', $sore],
            [$budi, '2026-12-03', $off],
        ];
        foreach ($plan as [$employee, $date, $code]) {
            WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'work_date' => $date, 'attendance_code_id' => $code->id]);
        }

        // Budi's realisasi typed earlier is kept.
        HarJadwalPatrolCheck::query()->create(['unit_id' => $unit->id, 'employee_id' => $budi->id, 'year' => 2026, 'month' => 12, 'rencana' => ['20' => '1'], 'realisasi' => ['1' => '1']]);

        $this->actingAs($koordinator)
            ->post(route('har.jadwal.patrol-check.auto-fill'), ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026])
            ->assertSessionHas('toast.type', 'success');

        $saved = HarJadwalPatrolCheck::query()->where('unit_id', $unit->id)->get()->keyBy('employee_id');
        $plans = $saved->map(fn (HarJadwalPatrolCheck $r): array => $r->rencana ?? []);

        // Exactly one petugas per working shift per day; OFF days stay empty.
        $perDay = [];
        foreach ($plans as $days) {
            foreach (array_keys($days) as $day) {
                $perDay[(int) $day] = ($perDay[(int) $day] ?? 0) + 1;
            }
        }
        ksort($perDay);
        $this->assertSame([1 => 1, 2 => 2], $perDay);
        // Day 2 Sore can only be Budi; nobody takes every duty.
        $this->assertArrayHasKey('2', $plans[$budi->id]);
        $this->assertTrue($plans->every(fn (array $days): bool => count($days) <= 2));
        $this->assertSame(['1' => '1'], $saved[$budi->id]->realisasi);

        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $this->actingAs($operator)
            ->post(route('har.jadwal.patrol-check.auto-fill'), ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026])
            ->assertForbidden();
    }

    public function test_can_download_jadwal_patrol_check_pdf(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia Containerized', 'is_active' => true]);
        $operator = Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'AMIRULLAH',
            'position' => 'Operator',
            'is_active' => true,
        ]);

        HarJadwalPatrolCheck::create([
            'unit_id' => $unit->id,
            'employee_id' => $operator->id,
            'month' => 8,
            'year' => 2026,
            'rencana' => ['3' => '1', '7' => '1'],
            'realisasi' => ['3' => '1', '7' => '1'],
            'input_by' => $superAdmin->id,
        ]);

        $response = $this->actingAs($superAdmin)->get(route('har.jadwal.patrol-check.pdf', [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
        ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }
}
