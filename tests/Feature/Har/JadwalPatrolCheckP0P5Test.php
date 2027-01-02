<?php

namespace Tests\Feature\Har;

use App\Enums\AttendanceCodeType;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\HarJadwalInventaris;
use App\Models\HarJadwalP0P5;
use App\Models\HarJadwalPatrolCheck;
use App\Models\HarLembarRow;
use App\Models\Machine;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Har\HarDocumentBuilder;
use App\Services\Har\HarReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * User (2027-01-02): "misalkan p1 di mesin MAK, maka otomatis ada jadwal
 * patrol check di mesin tersebut" — the Jadwal Patrol Check Pemeliharaan
 * follows the dates and mesin of the Jadwal P0 - P5.
 */
class JadwalPatrolCheckP0P5Test extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private User $koordinator;

    private Machine $mak1;

    private Machine $mak2;

    private Employee $andi;

    private Employee $budi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['name' => 'PLTD Uji', 'is_active' => true]);
        $this->koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        $this->mak1 = Machine::factory()->create(['unit_id' => $this->unit->id, 'name' => 'MAK #1', 'is_active' => true]);
        $this->mak2 = Machine::factory()->create(['unit_id' => $this->unit->id, 'name' => 'MAK #2', 'is_active' => true]);
        $this->andi = Employee::factory()->create(['unit_id' => $this->unit->id, 'name' => 'ANDI', 'position' => 'Harmes', 'is_active' => true]);
        $this->budi = Employee::factory()->create(['unit_id' => $this->unit->id, 'name' => 'BUDI', 'position' => 'Harmes', 'is_active' => true]);
    }

    public function test_isi_otomatis_plans_only_the_p0_p5_dates_also_on_a_red_day(): void
    {
        // Saturday 5 December has a P2: still a patrol date.
        $this->plan($this->mak1, ['1' => 'P1', '5' => 'P2']);
        $this->plan($this->mak2, ['1' => 'P2', '10' => 'P1']);

        $this->autoFill('patrol-check')
            ->assertSessionHas('toast.message', 'Jadwal Piket Patrol Check Harian diisi otomatis pada 3 tanggal sesuai Jadwal P0 - P5, petugas bergiliran karena Jadwal Shift Harmes / Harlist belum diisi.');

        $this->assertSame([1, 5, 10], $this->plannedDays());
        $this->assertSame([2, 1], [count($this->rencana($this->andi)), count($this->rencana($this->budi))]);

        // The Inventarisasi jadwal is not tied to a mesin: still every working day.
        $this->autoFill('inventaris');
        $this->assertSame(23, HarJadwalInventaris::query()->get()->sum(fn (HarJadwalInventaris $row): int => count($row->rencana ?? [])));
    }

    public function test_isi_otomatis_gives_the_date_to_who_works_that_day(): void
    {
        $this->plan($this->mak1, ['1' => 'P1', '2' => 'P2', '3' => 'P3']);
        $this->shift([[$this->budi, '2026-12-01', true], [$this->andi, '2026-12-01', false], [$this->budi, '2026-12-02', true], [$this->andi, '2026-12-04', true]]);

        $this->autoFill('patrol-check')
            ->assertSessionHas('toast.message', 'Jadwal Piket Patrol Check Harian diisi otomatis pada 3 tanggal sesuai Jadwal P0 - P5, petugas menurut Jadwal Shift Harmes / Harlist.');

        $this->assertSame([1, 2], array_keys($this->rencana($this->budi)));
        // Nobody works on the 3rd: the petugas with the fewest duties takes it. The 4th has no P0 - P5.
        $this->assertSame([3], array_keys($this->rencana($this->andi)));
    }

    public function test_without_a_p0_p5_rencana_isi_otomatis_still_uses_every_working_day(): void
    {
        $this->autoFill('patrol-check')
            ->assertSessionHas('toast.message', 'Jadwal P0 - P5 bulan ini belum diisi. Jadwal Shift Harmes / Harlist belum diisi — Jadwal Piket Patrol Check Harian diisi bergiliran pada hari kerja.');

        $this->assertCount(23, $this->plannedDays());
    }

    public function test_saving_the_jadwal_p0_p5_moves_the_patrol_dates_along(): void
    {
        $this->savePlan([$this->mak1->id => ['1' => 'P1', '8' => 'P2'], $this->mak2->id => ['8' => 'P1']])
            ->assertSessionHas('toast.message', 'Jadwal Kegiatan Pemeliharaan P0 - P5 berhasil disimpan. Jadwal Patrol Check ikut disesuaikan: 2 tanggal ditambah.');
        $this->assertSame([1, 8], $this->plannedDays());

        // P1 moves from the 1st to the 3rd; the 8th stays for MAK #2.
        $this->savePlan([$this->mak1->id => ['3' => 'P1'], $this->mak2->id => ['8' => 'P1']])
            ->assertSessionHas('toast.message', 'Jadwal Kegiatan Pemeliharaan P0 - P5 berhasil disimpan. Jadwal Patrol Check ikut disesuaikan: 1 tanggal ditambah, 1 tanggal dihapus.');
        $this->assertSame([3, 8], $this->plannedDays());

        // Another code on the same date leaves the patrol jadwal alone.
        $this->savePlan([$this->mak1->id => ['3' => 'P4'], $this->mak2->id => ['8' => 'P1']])
            ->assertSessionHas('toast.message', 'Jadwal Kegiatan Pemeliharaan P0 - P5 berhasil disimpan.');
        $this->assertSame([3, 8], $this->plannedDays());
    }

    public function test_a_typed_patrol_date_and_a_done_patrol_are_kept(): void
    {
        $this->plan($this->mak1, ['1' => 'P1', '2' => 'P1', '3' => 'P1']);
        $this->patrol($this->andi, ['1' => '1', '3' => '1'], ['1' => '1']);
        $this->patrol($this->budi, ['2' => '1'], []);
        HarLembarRow::query()->create([
            'unit_id' => $this->unit->id, 'lembar' => 'patrol-check-pemeliharaan', 'year' => 2026, 'month' => 12, 'subject' => (string) $this->mak1->id,
            'section' => '', 'sort_order' => 0, 'fields' => [], 'cells' => ['main' => ['2' => 'N']], 'input_by' => $this->koordinator->id,
        ]);

        // The 1st is realised on the jadwal and the 2nd by the input: only the 3rd leaves.
        $this->savePlan([$this->mak1->id => ['9' => 'P2']]);
        $this->assertSame([1, 2, 9], $this->plannedDays());

        // A date outside the P0 - P5 was typed: nothing is removed any more, new dates are still added.
        HarJadwalPatrolCheck::query()->where('employee_id', $this->budi->id)->firstOrFail()->update(['rencana' => ['2' => '1', '22' => '1']]);
        $this->savePlan([$this->mak1->id => ['10' => 'P2']]);
        $this->assertSame([1, 2, 9, 10, 22], $this->plannedDays());
        $this->assertSame(['1' => '1'], HarJadwalPatrolCheck::query()->where('employee_id', $this->andi->id)->value('realisasi'));
    }

    public function test_the_page_pdf_and_laporan_show_the_mesin_of_the_dates(): void
    {
        $this->plan($this->mak2, ['5' => 'P2']);
        $this->plan($this->mak1, ['1' => 'P1', '7' => null]);
        $retired = Machine::factory()->create(['unit_id' => $this->unit->id, 'name' => 'MAK #9', 'is_active' => false]);
        $this->plan($retired, ['11' => 'P1']);
        $this->patrol($this->andi, ['1' => '1', '5' => '1'], []);

        $this->actingAs($this->koordinator)
            ->get(route('har.jadwal.patrol-check.index', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('machines', 2)
                ->where('machines.0.name', 'MAK #1')
                ->where('machines.0.days', ['1' => 'P1'])
                ->where('machines.1.days', ['5' => 'P2']));
        $this->actingAs($this->koordinator)
            ->get(route('har.jadwal.inventaris.index', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('machines', null));
        $this->actingAs($this->koordinator)
            ->get(route('har.jadwal.patrol-check.pdf', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertSame(['MAK #1', 'MAK #2'], array_column(app(HarReportBuilder::class)->buildJadwalSections($this->unit, 12, 2026)['patrol_check']['machines'], 'name'));

        $builder = app(HarDocumentBuilder::class);
        $body = $builder->bodyHtml($builder->build($this->unit, 12, 2026));
        $section = substr($body, $start = (int) strpos($body, 'id="sec-8"'), (int) strpos($body, 'id="sec-9"') - $start);

        $this->assertStringContainsString('Sesuai Jadwal P0 - P5', $section);
        $this->assertStringContainsString('MAK #2', $section);
        $this->assertStringNotContainsString('MAK #9', $section);
        // Saturday the 5th has a P2, so Andi's patrol of that day is printed too.
        $this->assertSame(2, substr_count($section, '<td class="cell-piket">1</td>'));
    }

    /** @param  array<string, string|null>  $rencana */
    private function plan(Machine $machine, array $rencana): void
    {
        HarJadwalP0P5::query()->create(['unit_id' => $this->unit->id, 'machine_id' => $machine->id, 'year' => 2026, 'month' => 12, 'rencana' => $rencana, 'realisasi' => []]);
    }

    /** @param  array<int, array<string, string>>  $plans  machine id → date → code */
    private function savePlan(array $plans): TestResponse
    {
        return $this->actingAs($this->koordinator)->post(route('har.jadwal.p0-p5.store'), [
            'unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026,
            'rows' => collect($plans)->map(fn (array $rencana, int $machineId): array => ['machine_id' => $machineId, 'rencana' => $rencana, 'realisasi' => []])->values()->all(),
        ])->assertSessionHasNoErrors();
    }

    private function autoFill(string $sheet): TestResponse
    {
        return $this->actingAs($this->koordinator)
            ->post(route("har.jadwal.{$sheet}.auto-fill"), ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026])
            ->assertSessionHas('toast.type', 'success');
    }

    /**
     * @param  array<string, string>  $rencana
     * @param  array<string, string>  $realisasi
     */
    private function patrol(Employee $employee, array $rencana, array $realisasi): void
    {
        HarJadwalPatrolCheck::query()->create(['unit_id' => $this->unit->id, 'employee_id' => $employee->id, 'year' => 2026, 'month' => 12, 'rencana' => $rencana, 'realisasi' => $realisasi]);
    }

    /** @return array<int|string, string> */
    private function rencana(Employee $employee): array
    {
        return HarJadwalPatrolCheck::query()->where('employee_id', $employee->id)->firstOrFail()->rencana ?? [];
    }

    /** @return list<int> */
    private function plannedDays(): array
    {
        return HarJadwalPatrolCheck::query()->get()
            ->flatMap(fn (HarJadwalPatrolCheck $row): array => array_keys($row->rencana ?? []))
            ->map(fn ($day): int => (int) $day)->sort()->values()->all();
    }

    /** @param  list<array{0: Employee, 1: string, 2: bool}>  $entries  petugas, date, works that day */
    private function shift(array $entries): void
    {
        $pagi = AttendanceCode::query()->firstOrCreate(['code' => 'P'], ['label' => 'Pagi', 'type' => AttendanceCodeType::Shift, 'hitung_hadir' => true, 'sort_order' => 1, 'is_active' => true]);
        $off = AttendanceCode::query()->firstOrCreate(['code' => 'OFF'], ['label' => 'Libur', 'type' => AttendanceCodeType::Absence, 'hitung_hadir' => false, 'sort_order' => 9, 'is_active' => true]);
        $schedule = WorkSchedule::query()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'group_type' => ScheduleGroupType::NonShift]);

        foreach ($entries as [$employee, $date, $works]) {
            WorkScheduleEntry::query()->create(['work_schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'work_date' => $date, 'attendance_code_id' => ($works ? $pagi : $off)->id]);
        }
    }
}
