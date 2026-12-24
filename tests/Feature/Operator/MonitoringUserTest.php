<?php

namespace Tests\Feature\Operator;

use App\Enums\AttendanceCodeType;
use App\Enums\RoleName;
use App\Enums\RoleScope;
use App\Enums\ScheduleGroupType;
use App\Models\ActivityLog;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Operator\PresenceRecorder;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Monitoring User (ex Resume Statistik; user, 2026-12-24): the jam datang, jam
 * pulang & jam kerja of every employee, corrected by the Super Admin only.
 */
class MonitoringUserTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->travelTo(Carbon::parse('2026-12-24 18:00', PresenceRecorder::TIMEZONE));
        $this->unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create(['is_active' => true, 'name' => 'PLTD Uji', 'latitude' => -3.9778, 'longitude' => 122.515]);
        $this->admin = $this->userWithRole(RoleName::SuperAdmin);

        foreach ([['P', 'Pagi', '08:00', '16:00'], ['S', 'Sore', '16:00', '24:00'], ['M', 'Malam', '00:00', '08:00'], ['OFF', 'Libur', null, null]] as [$code, $label, $start, $end]) {
            AttendanceCode::query()->updateOrCreate(['code' => $code], [
                'label' => $label,
                'type' => $start === null ? AttendanceCodeType::Absence : AttendanceCodeType::Shift,
                'jam_mulai' => $start,
                'jam_selesai' => $end,
                'hitung_hadir' => $start !== null,
                'is_active' => true,
            ]);
        }
    }

    public function test_only_the_super_admin_corrects_the_jam_kerja(): void
    {
        $employee = $this->employee('Andi');
        $payload = ['employee_id' => $employee->id, 'date' => '2026-12-24', 'check_in' => '08:00', 'check_out' => '16:00'];

        $this->put(route('operator.resume.hours'), $payload)->assertRedirect(route('login'));

        // Every other role, the ones that edit the Jadwal Shift included.
        foreach (RoleName::cases() as $role) {
            if ($role === RoleName::SuperAdmin) {
                continue;
            }

            $user = $this->userWithRole($role, match ($role->scope()) {
                RoleScope::Global => null,
                RoleScope::ServiceUnit => $this->unit->serviceUnit,
                RoleScope::Unit => $this->unit,
            });
            $this->actingAs($user)->put(route('operator.resume.hours'), $payload)->assertForbidden();
        }

        $this->assertSame(0, EmployeePresence::query()->count());
        $this->index()->assertInertia(fn ($page) => $page->where('can_edit_hours', true));
        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $this->unit))->get(route('operator.resume.index'))
            ->assertInertia(fn ($page) => $page->where('sees_all', true)->where('can_edit_hours', false)->has('hours'));
    }

    public function test_an_employee_still_reads_only_their_own_resume(): void
    {
        $employee = $this->employee('Andi');
        $other = $this->employee('Budi');
        $this->presence($employee, '2026-12-23', '2026-12-23 07:52', '2026-12-23 16:05', 'P');

        $this->actingAs($employee->user)->get(route('operator.resume.index', ['employee_id' => $other->id, 'date' => '2026-12-23']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operator/resume/index')
                ->where('sees_all', false)
                ->where('can_edit_hours', false)
                ->where('detail_open', false)
                ->where('hours', null)
                ->has('employees', 1)
                ->where('selected.name', 'Andi')
                ->where('days.22.hours.minutes', 493));
    }

    public function test_the_table_shows_the_jam_kerja_of_the_date_and_of_the_month(): void
    {
        $done = $this->employee('Andi', 'A');
        $open = $this->employee('Budi', 'B');
        $absent = $this->employee('Citra', 'C');
        $night = $this->employee('Dewi', 'D');
        $this->schedule([[$done, 'P'], [$open, 'P'], [$absent, 'P'], [$night, 'M']], '2026-12-23');
        $this->schedule([[$done, 'P']], '2026-12-22');
        $this->presence($done, '2026-12-22', '2026-12-22 08:00', '2026-12-22 16:00', 'P');
        $this->presence($done, '2026-12-23', '2026-12-23 07:52', '2026-12-23 16:05', 'P');
        $this->presence($open, '2026-12-23', '2026-12-23 08:20', null, 'P', 20);
        $this->presence($night, '2026-12-23', '2026-12-22 23:40', '2026-12-23 08:10', 'M');
        // Another month stays out of the total.
        $this->presence($done, '2026-11-30', '2026-11-30 08:00', '2026-11-30 16:00', 'P');

        $hours = fn (Employee $employee): string => "hours.{$employee->id}";
        $this->index(['date' => '2026-12-23'])
            ->assertInertia(fn ($page) => $page
                ->where('date_label', 'Rabu, 23 Desember 2026')
                ->where('filters.date', '2026-12-23')
                ->where('detail_open', false)
                ->has('hours', 4)
                ->where($hours($done).'.shift.start', '08:00')
                ->where($hours($done).'.check_in', ['time' => '07:52', 'other_day' => null])
                ->where($hours($done).'.check_out', ['time' => '16:05', 'other_day' => null])
                ->where($hours($done).'.minutes', 493)
                ->where($hours($done).'.status', 'hadir')
                ->where($hours($open).'.check_out', null)
                ->where($hours($open).'.minutes', null)
                ->where($hours($open).'.late_minutes', 20)
                ->where($hours($open).'.status', 'terlambat')
                ->where($hours($absent).'.check_in', null)
                ->where($hours($absent).'.status', 'tidak_hadir')
                ->where($hours($night).'.check_in', ['time' => '23:40', 'other_day' => '22 Des'])
                ->where($hours($night).'.minutes', 510)
                ->where('employees.0.name', 'Andi')
                ->where('employees.0.jam_kerja', ['minutes' => 973, 'days' => 2])
                ->where('employees.1.jam_kerja', ['minutes' => 0, 'days' => 0]));

        $this->index(['employee_id' => $night->id])
            ->assertInertia(fn ($page) => $page
                ->where('detail_open', true)
                ->where('selected.name', 'Dewi')
                ->where('days.22.hours.shift.opens_evening_before', true)
                ->where('days.22.hours.minutes', 510)
                ->where('days.21.hours.check_in', null));
    }

    public function test_the_date_stays_in_the_month_and_is_never_one_to_come(): void
    {
        $date = fn (array $query): string => $this->index($query)->viewData('page')['props']['filters']['date'];

        $this->assertSame('2026-12-24', $date([]));
        $this->assertSame('2026-12-10', $date(['date' => '2026-12-10']));
        $this->assertSame('2026-12-24', $date(['date' => '2026-12-25']));
        $this->assertSame('2026-12-24', $date(['date' => '2026-12-00']));
        $this->assertSame('2026-12-24', $date(['date' => 'besok']));
        $this->assertSame('2026-12-24', $date(['date' => ['2026-12-10']]));
        // The month wins over a date left from another one.
        $this->assertSame('2026-11-30', $date(['month' => 11, 'year' => 2026, 'date' => '2026-12-10']));
        $this->assertSame('2026-02-28', $date(['month' => 2, 'year' => 2026, 'date' => '2026-02-31']));
        $this->assertSame('2027-01-01', $date(['month' => 1, 'year' => 2027]));

        // Tonight's absen for tomorrow's Malam shift belongs to tomorrow.
        $this->travelTo(Carbon::parse('2026-12-24 21:30', PresenceRecorder::TIMEZONE));
        $this->assertSame('2026-12-25', $date(['date' => '2026-12-25']));
        $this->assertSame('2026-12-24', $date([]));
    }

    public function test_changing_the_times_keeps_the_rest_of_the_absen_and_is_logged(): void
    {
        $employee = $this->employee('Andi');
        $this->schedule([[$employee, 'P']], '2026-12-23');
        $presence = $this->presence($employee, '2026-12-23', '2026-12-23 08:30:15', '2026-12-23 16:05:40', 'P', 30);
        $presence->update(['check_out_latitude' => -3.97, 'check_out_longitude' => 122.51, 'check_out_distance_m' => 12]);

        $this->save($employee, '2026-12-23', '07:55', '16:05')->assertSessionHasNoErrors()->assertRedirect();

        $presence->refresh();
        $this->assertSame('2026-12-23 07:55:00', $this->local($presence->check_in_at));
        $this->assertSame('2026-12-23 16:05:40', $this->local($presence->check_out_at), 'An unchanged time keeps its seconds.');
        $this->assertSame(0, $presence->late_minutes);
        $this->assertSame([25, 12], [$presence->check_in_distance_m, $presence->check_out_distance_m]);
        $this->assertSame('Diubah manual oleh Super Admin', $presence->check_in_note);
        $this->assertSame(1, EmployeePresence::query()->count());

        $log = ActivityLog::query()->latest('id')->first();
        $this->assertSame('Mengubah jam kerja Andi (23 Desember 2026): datang 08:30 → 07:55, pulang 16:05', $log->description);
        $this->assertSame([$this->admin->id, $this->unit->id], [$log->user_id, $log->unit_id]);
        $this->assertSame(['check_in' => '08:30', 'check_out' => '16:05'], $log->properties['before']);

        $this->index(['date' => '2026-12-23'])->assertInertia(fn ($page) => $page
            ->where("hours.{$employee->id}.status", 'hadir')
            ->where("hours.{$employee->id}.minutes", 490)
            ->where('employees.0.kehadiran.terlambat', 0));
    }

    public function test_only_the_jam_pulang_leaves_the_late_mark_and_the_note_of_the_employee(): void
    {
        $employee = $this->employee('Andi');
        $this->schedule([[$employee, 'P']], '2026-12-23');
        $presence = $this->presence($employee, '2026-12-23', '2026-12-23 08:30:15', null, 'P', 30);
        $presence->update(['check_in_note' => 'Ban bocor']);

        $this->save($employee, '2026-12-23', '08:30', '17:10')->assertSessionHasNoErrors();
        $presence->refresh();
        $this->assertSame(['2026-12-23 08:30:15', '2026-12-23 17:10:00'], [$this->local($presence->check_in_at), $this->local($presence->check_out_at)]);
        $this->assertSame([30, 'Ban bocor'], [$presence->late_minutes, $presence->check_in_note]);

        // Emptying it opens the absen again.
        $this->save($employee, '2026-12-23', '08:30', null)->assertSessionHasNoErrors();
        $this->assertNull($presence->refresh()->check_out_at);
        $this->assertSame(30, $presence->late_minutes);

        // Nothing changed: nothing written, nothing logged.
        $logs = ActivityLog::query()->count();
        $this->save($employee, '2026-12-23', '08:30', null)->assertSessionHasNoErrors();
        $this->assertSame($logs, ActivityLog::query()->count());
    }

    /**
     * @return array<string, array{0: string|null, 1: string, 2: string|null, 3: string, 4: string|null, 5: int|null}>
     */
    public static function shiftTimes(): array
    {
        return [
            'pagi, terlambat' => ['P', '08:12', '16:03', '2026-12-23 08:12:00', '2026-12-23 16:03:00', 12],
            'sore, pulang lewat tengah malam' => ['S', '15:50', '00:10', '2026-12-23 15:50:00', '2026-12-24 00:10:00', 0],
            'malam, masuk malam sebelumnya' => ['M', '23:40', '08:05', '2026-12-22 23:40:00', '2026-12-23 08:05:00', 0],
            'malam, masuk lewat tengah malam' => ['M', '00:15', '08:05', '2026-12-23 00:15:00', '2026-12-23 08:05:00', 15],
            'libur' => ['OFF', '20:00', '23:00', '2026-12-23 20:00:00', '2026-12-23 23:00:00', null],
            'belum dijadwalkan, belum pulang' => [null, '09:00', null, '2026-12-23 09:00:00', null, null],
        ];
    }

    #[DataProvider('shiftTimes')]
    public function test_an_employee_without_absen_gets_one_on_the_right_day(?string $code, string $in, ?string $out, string $inAt, ?string $outAt, ?int $late): void
    {
        $employee = $this->employee('Andi');
        if ($code !== null) {
            $this->schedule([[$employee, $code]], '2026-12-23');
        }

        $this->save($employee, '2026-12-23', $in, $out)->assertSessionHasNoErrors();

        $presence = EmployeePresence::query()->sole();
        $this->assertSame('2026-12-23', $presence->work_date->toDateString());
        $this->assertSame([$inAt, $outAt], [$this->local($presence->check_in_at), $this->local($presence->check_out_at)]);
        $this->assertSame([$late, $code], [$presence->late_minutes, $presence->shift_code]);
        $this->assertSame([$this->unit->id, $employee->user_id], [$presence->unit_id, $presence->user_id]);
        $this->assertStringStartsWith('Mengisi jam kerja Andi', ActivityLog::query()->latest('id')->value('description'));
    }

    public function test_impossible_times_are_refused_and_change_nothing(): void
    {
        $employee = $this->employee('Andi');
        $this->schedule([[$employee, 'P']], '2026-12-24');
        $presence = $this->presence($employee, '2026-12-24', '2026-12-24 08:00', null, 'P');
        $before = $presence->fresh()->getAttributes();

        $this->save($employee, '2026-12-24', '', '16:00')->assertSessionHasErrors('check_in');
        $this->save($employee, '2026-12-24', '25:00', '16:00')->assertSessionHasErrors('check_in');
        $this->save($employee, '2026-12-24', '08:00', 'sore')->assertSessionHasErrors('check_out');
        // It is 18:00 now.
        $this->save($employee, '2026-12-24', '18:30', null)->assertSessionHasErrors('check_in');
        $this->save($employee, '2026-12-24', '08:00', '18:30')->assertSessionHasErrors('check_out');
        // Jam pulang before (or at) jam masuk would be nearly a day of work.
        $this->save($employee, '2026-12-24', '08:00', '07:00')->assertSessionHasErrors('check_out');
        $this->save($employee, '2026-12-24', '08:00', '08:00')->assertSessionHasErrors('check_out');
        $this->save($employee, '2026-12-25', '08:00', null)->assertSessionHasErrors('date');
        $this->actingAs($this->admin)->put(route('operator.resume.hours'), ['employee_id' => 999999, 'date' => '2026-12-24', 'check_in' => '08:00'])->assertNotFound();

        $this->assertSame($before, $presence->fresh()->getAttributes());
        $this->assertSame(1, EmployeePresence::query()->count());

        $gone = $this->employee('Gina');
        $gone->update(['is_active' => false]);
        $this->save($gone, '2026-12-23', '08:00', '16:00')->assertSessionHasErrors('check_in');
        $this->assertSame(1, EmployeePresence::query()->count());
    }

    public function test_a_record_with_jam_pulang_before_jam_masuk_is_shown_and_can_be_put_right(): void
    {
        $employee = $this->employee('Andi');
        $this->schedule([[$employee, 'P']], '2026-12-23');
        $presence = $this->presence($employee, '2026-12-23', '2026-12-23 08:00', '2026-12-22 16:00', 'P');

        $this->index(['date' => '2026-12-23'])->assertInertia(fn ($page) => $page
            ->where("hours.{$employee->id}.minutes", null)
            ->where('employees.0.jam_kerja.days', 0));

        // The same clock times, saved again.
        $this->save($employee, '2026-12-23', '08:00', '16:00')->assertSessionHasNoErrors();
        $this->assertSame('2026-12-23 16:00:00', $this->local($presence->refresh()->check_out_at));
    }

    public function test_an_absen_opened_by_the_super_admin_is_closed_by_the_employee(): void
    {
        $employee = $this->employee('Andi');
        $this->schedule([[$employee, 'P']], '2026-12-24');
        $this->save($employee, '2026-12-24', '08:00', null)->assertSessionHasNoErrors();

        $this->actingAs($employee->user)->post(route('operator.presensi.check-out'), ['latitude' => -3.9778, 'longitude' => 122.515, 'accuracy' => 5])
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-12-24 18:00:00', $this->local(EmployeePresence::query()->sole()->check_out_at));
    }

    private function index(array $query = []): TestResponse
    {
        return $this->actingAs($this->admin)->get(route('operator.resume.index', ['unit_id' => $this->unit->id, ...$query]))->assertOk();
    }

    private function employee(string $name, string $regu = 'A'): Employee
    {
        return Employee::factory()->forUnit($this->unit)->create([
            'name' => $name,
            'position' => 'Operator',
            'regu' => $regu,
            'is_active' => true,
            'user_id' => $this->userWithRole(RoleName::Operator, $this->unit)->id,
        ]);
    }

    /** @param  list<array{0: Employee, 1: string}>  $cells */
    private function schedule(array $cells, string $date): void
    {
        $day = Carbon::parse($date);
        $schedule = WorkSchedule::query()->firstOrCreate(['unit_id' => $this->unit->id, 'year' => $day->year, 'month' => $day->month, 'group_type' => ScheduleGroupType::Shift]);

        foreach ($cells as [$employee, $code]) {
            $schedule->entries()->create([
                'employee_id' => $employee->id,
                'work_date' => $date,
                'attendance_code_id' => AttendanceCode::query()->where('code', $code)->value('id'),
            ]);
        }
    }

    private function presence(Employee $employee, string $date, string $in, ?string $out, string $code, int $late = 0): EmployeePresence
    {
        $utc = fn (string $local): Carbon => Carbon::parse($local, PresenceRecorder::TIMEZONE)->utc();

        return EmployeePresence::factory()->create([
            'unit_id' => $employee->unit_id,
            'employee_id' => $employee->id,
            'user_id' => $employee->user_id,
            'work_date' => $date,
            'shift_code' => $code,
            'check_in_at' => $utc($in),
            'check_out_at' => $out === null ? null : $utc($out),
            'late_minutes' => $late,
        ]);
    }

    private function save(Employee $employee, string $date, string $in, ?string $out): TestResponse
    {
        return $this->actingAs($this->admin)->from(route('operator.resume.index', ['date' => $date]))
            ->put(route('operator.resume.hours'), ['employee_id' => $employee->id, 'date' => $date, 'check_in' => $in, 'check_out' => $out]);
    }

    private function local(?CarbonInterface $at): ?string
    {
        return $at?->toImmutable()->setTimezone(PresenceRecorder::TIMEZONE)->format('Y-m-d H:i:s');
    }
}
