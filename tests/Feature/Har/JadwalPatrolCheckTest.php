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
use App\Services\Har\HarDocumentBuilder;
use App\Services\Har\HarReportBuilder;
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

    /** The petugas are the unit's Harmes / Harlist only — never the shift operators (user, 2026-12-10). */
    public function test_super_admin_can_view_jadwal_patrol_check_page_listing_only_harmes_and_harlist(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia Containerized', 'is_active' => true]);

        Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'RIDWAN B.', 'position' => 'Harlist', 'is_active' => true]);
        Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'AMIRULLAH', 'position' => 'Harmes', 'is_active' => true]);
        // A shift operator (with regu) and a Harmes account with another jabatan text.
        Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'OPERATOR SHIFT', 'position' => 'Operator', 'regu' => 'A', 'is_active' => true]);
        $harmesAccount = $this->userWithRole(RoleName::Harmes, $unit);
        Employee::factory()->create(['unit_id' => $unit->id, 'user_id' => $harmesAccount->id, 'name' => 'BAHAR', 'position' => 'Teknisi Mesin', 'is_active' => true]);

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
            ->has('rows', 3)
            ->where('rows.0.name', 'AMIRULLAH')
            ->where('rows.1.name', 'BAHAR')
            ->where('rows.2.name', 'RIDWAN B.')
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
            'position' => 'Harmes',
            'is_active' => true,
        ]);
        $shiftOperator = Employee::factory()->create(['unit_id' => $unit->id, 'position' => 'Operator', 'regu' => 'B', 'is_active' => true]);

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
                // Not a Harmes / Harlist: ignored.
                ['employee_id' => $shiftOperator->id, 'rencana' => ['4' => '1']],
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

        $this->assertDatabaseMissing('har_jadwal_patrol_checks', ['employee_id' => $shiftOperator->id]);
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

        // Nothing in the Jadwal Shift yet: the petugas take turns over the working days (Mon–Fri).
        $this->actingAs($koordinator)
            ->post(route('har.jadwal.patrol-check.auto-fill'), ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026])
            ->assertSessionHas('toast.type', 'success');
        $rotation = HarJadwalPatrolCheck::query()->get()->flatMap(fn (HarJadwalPatrolCheck $r): array => array_map('intval', array_keys($r->rencana ?? [])));
        $this->assertSame(23, $rotation->count());
        $this->assertSame($rotation->count(), $rotation->unique()->count());
        $this->assertNotContains(5, $rotation->all()); // Saturday 5 December
        $this->assertTrue(HarJadwalPatrolCheck::query()->get()->every(fn (HarJadwalPatrolCheck $r): bool => in_array(count($r->rencana ?? []), [7, 8], true)));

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
        HarJadwalPatrolCheck::query()->updateOrCreate(['unit_id' => $unit->id, 'employee_id' => $budi->id, 'year' => 2026, 'month' => 12], ['rencana' => ['20' => '1'], 'realisasi' => ['1' => '1']]);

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

    /**
     * User (2027-01-02, "ada tabel yang berantakan"): the Laporan Pemeliharaan
     * printed the shift operators with their old plan instead of the people of
     * the jadwal page, and the table ran past the paper.
     */
    public function test_the_laporan_pemeliharaan_prints_the_people_of_the_page_in_sheets_that_fit(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $record = fn (Employee $employee, array $rencana, array $realisasi): HarJadwalPatrolCheck => HarJadwalPatrolCheck::create([
            'unit_id' => $unit->id, 'employee_id' => $employee->id, 'month' => 12, 'year' => 2026,
            'rencana' => $rencana, 'realisasi' => $realisasi, 'input_by' => $superAdmin->id,
        ]);

        $operator = Employee::factory()->create(['unit_id' => $unit->id, 'name' => 'Operator Shift', 'position' => 'Operator', 'regu' => 'A', 'is_active' => true]);
        $record($operator, ['1' => '1', '7' => '1'], ['1' => '1']);
        $this->assertFalse(
            app(HarReportBuilder::class)->buildJadwalSections($unit, 12, 2026)['patrol_check']['saved'],
            'The old plan of an operator is no input of this jadwal.',
        );

        $staff = collect(range(1, 14))->map(fn (int $n): Employee => Employee::factory()->create([
            'unit_id' => $unit->id, 'name' => sprintf('Petugas %02d', $n), 'position' => $n === 14 ? 'ASME & Elec' : 'Harmes', 'is_active' => true,
        ]));
        $record($staff[0], ['2' => '1', '3' => '1'], ['2' => '1']);
        $record($staff[13], ['4' => '1'], []);

        $page = $this->actingAs($superAdmin)
            ->get(route('har.jadwal.patrol-check.index', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()->viewData('page')['props']['rows'];
        $patrol = app(HarReportBuilder::class)->buildJadwalSections($unit, 12, 2026)['patrol_check'];

        $this->assertSame(array_column($page, 'name'), array_column($patrol['rows'], 'name'));
        $this->assertCount(14, $patrol['rows']);
        $this->assertSame([true, 3, 1], [$patrol['saved'], $patrol['total_rencana'], $patrol['total_realisasi']]);

        $builder = app(HarDocumentBuilder::class);
        $body = $builder->bodyHtml($builder->build($unit, 12, 2026));
        $section = substr($body, $start = (int) strpos($body, 'id="sec-8"'), (int) strpos($body, 'id="sec-9"') - $start);

        $this->assertStringNotContainsString('Operator Shift', $section);
        $this->assertStringContainsString('<h3>PERIODE : DESEMBER 2026</h3>', $section);
        $this->assertStringNotContainsString('DESEMBER 2026 2026', $body);
        // 13 petugas per sheet, every column a share of the sheet.
        $this->assertSame(2, substr_count($section, '<table class="data-table" style="table-layout: fixed;'));
        $this->assertSame(4, substr_count($section, 'rowspan="26" class="recap-cell"'));
        $this->assertSame(4, substr_count($section, 'rowspan="2" class="recap-cell"'));
        $this->assertDoesNotMatchRegularExpression('/<th[^>]*width: [\d.]+px/', $section);
    }

    public function test_can_download_jadwal_patrol_check_pdf(): void
    {
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia Containerized', 'is_active' => true]);
        $operator = Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'AMIRULLAH',
            'position' => 'Harmes',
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
