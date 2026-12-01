<?php

namespace Tests\Feature\Operasi;

use App\Enums\AttendanceCodeType;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Http\Controllers\Operasi\FlmController;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\OperasiFlmJadwal;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FlmJadwalTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_index_renders_default_flm_rows_including_shift_schedule_row(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'PLTD Bau-Bau', 'is_active' => true]);

        $response = $this->actingAs($superAdmin)->get(route('operasi.jadwal.flm.index', [
            'unit_id' => $unit->id,
            'month' => 11,
            'year' => 2026,
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('operasi/jadwal/flm/index')
            ->where('filters.unit_id', $unit->id)
            ->where('filters.month', 11)
            ->where('filters.year', 2026)
            ->where('rows.0.section', 'rutin')
            ->where('rows.0.row_type', 'mark')
            ->where('rows.1.section', 'rutin')
            ->where('rows.1.row_type', 'shift')
            ->where('rows.1.label', '08:00 sd 15:00')
        );
    }

    public function test_store_normalizes_shift_letters_to_uppercase_and_renders_pdf(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'PLTD Bau-Bau', 'is_active' => true]);

        $response = $this->actingAs($superAdmin)->post(route('operasi.jadwal.flm.store'), [
            'unit_id' => $unit->id,
            'month' => 11,
            'year' => 2026,
            'rows' => [
                [
                    'section' => 'rutin',
                    'shift' => 'JADWAL',
                    'label' => 'REALISASI',
                    'row_type' => 'mark',
                    'days' => ['1' => '1', '2' => '1'],
                    'target' => 30,
                ],
                [
                    'section' => 'rutin',
                    'shift' => '',
                    'label' => '08:00 sd 15:00',
                    'row_type' => 'shift',
                    'days' => ['1' => 'a', '2' => 'b', '3' => 'c', '4' => 'd'],
                    'target' => 0,
                ],
                [
                    'section' => 'non_rutin',
                    'shift' => 'A',
                    'label' => 'Waktu tentatif',
                    'row_type' => 'minutes',
                    'days' => ['1' => '45'],
                    'target' => 900,
                ],
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('toast.type', 'success');

        $shiftRow = OperasiFlmJadwal::query()
            ->where('unit_id', $unit->id)
            ->where('year', 2026)
            ->where('month', 11)
            ->where('row_type', 'shift')
            ->firstOrFail();

        $this->assertSame(['1' => 'A', '2' => 'B', '3' => 'C', '4' => 'D'], $shiftRow->days);

        [$view, $data] = app(FlmController::class)->pdfView($unit, 11, 2026);
        $html = view($view, $data)->render();
        $this->assertStringContainsString('08:00 sd 15:00', $html);

        $pdfResponse = $this->actingAs($superAdmin)->get(route('operasi.jadwal.flm.pdf', [
            'unit_id' => $unit->id,
            'month' => 11,
            'year' => 2026,
        ]));

        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', $pdfResponse->headers->get('content-type') ?? '');
    }

    public function test_unit_user_cannot_access_or_store_another_unit(): void
    {
        $unit1 = Unit::factory()->create(['is_active' => true]);
        $unit2 = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit1);

        $this->actingAs($user)
            ->get(route('operasi.jadwal.flm.index', ['unit_id' => $unit1->id, 'month' => 11, 'year' => 2026]))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('operasi.jadwal.flm.index', ['unit_id' => $unit2->id, 'month' => 11, 'year' => 2026]))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('operasi.jadwal.flm.store'), [
                'unit_id' => $unit2->id,
                'month' => 11,
                'year' => 2026,
                'rows' => [],
            ])
            ->assertForbidden();
    }

    public function test_auto_fill_populates_rutin_shift_row_from_morning_shift_schedule_and_preserves_other_rows(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        // Without a shift WorkSchedule for the month, auto-fill warns cleanly without overwriting.
        $this->actingAs($user)
            ->post(route('operasi.jadwal.flm.auto-fill'), [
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

        $empA = Employee::factory()->forUnit($unit)->create(['regu' => 'A', 'is_active' => true]);
        $empB = Employee::factory()->forUnit($unit)->create(['regu' => 'B', 'is_active' => true]);

        $schedule = WorkSchedule::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 12,
            'group_type' => ScheduleGroupType::Shift,
        ]);

        // Day 1: Regu A Pagi, Regu B Sore -> must pick A.
        WorkScheduleEntry::query()->create([
            'work_schedule_id' => $schedule->id, 'employee_id' => $empA->id, 'work_date' => '2026-12-01', 'attendance_code_id' => $pagi->id, 'regu' => 'A',
        ]);
        WorkScheduleEntry::query()->create([
            'work_schedule_id' => $schedule->id, 'employee_id' => $empB->id, 'work_date' => '2026-12-01', 'attendance_code_id' => $sore->id, 'regu' => 'B',
        ]);
        // Day 2: Regu B Pagi -> must pick B.
        WorkScheduleEntry::query()->create([
            'work_schedule_id' => $schedule->id, 'employee_id' => $empB->id, 'work_date' => '2026-12-02', 'attendance_code_id' => $pagi->id, 'regu' => 'B',
        ]);

        $this->actingAs($user)
            ->post(route('operasi.jadwal.flm.auto-fill'), [
                'unit_id' => $unit->id,
                'month' => 12,
                'year' => 2026,
                'rows' => [
                    ['section' => 'rutin', 'shift' => 'JADWAL', 'label' => 'REALISASI', 'row_type' => 'mark', 'days' => ['1' => '1'], 'target' => 31],
                    ['section' => 'rutin', 'shift' => '', 'label' => '08:00 sd 15:00', 'row_type' => 'shift', 'days' => ['1' => 'D'], 'target' => 0],
                    ['section' => 'non_rutin', 'shift' => 'A', 'label' => 'REALISASI', 'row_type' => 'mark', 'days' => ['3' => '1'], 'target' => 15],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('toast.type', 'success');

        $rows = OperasiFlmJadwal::query()->where('unit_id', $unit->id)->where('year', 2026)->where('month', 12)->orderBy('sort_order')->get();
        $this->assertSame(['1' => '1'], $rows[0]->days);
        $this->assertSame(['1' => 'A', '2' => 'B'], $rows[1]->days);
        $this->assertSame(['3' => '1'], $rows[2]->days);
    }
}
