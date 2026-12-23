<?php

namespace Tests\Feature\Operator;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\RoleScope;
use App\Enums\UnitType;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use Database\Seeders\AttendanceCodeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Unit UP Kendari & role Pegawai UP Kendari (user, 2026-12-21): a unit without
 * machines whose non-shift employees have Absensi, Pengajuan Absensi, Resume
 * Saya and (2026-12-24, UpKendari\JadwalTest) their own Jadwal.
 */
class PegawaiUpKendariTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const OFFICE = ['latitude' => -3.9700, 'longitude' => 122.5100];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->seed(AttendanceCodeSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_migration_creates_the_up_kendari_unit_without_machines(): void
    {
        // An empty (test) database gets no unit; one holding the generating units does, once.
        $this->runMigration();
        $this->assertFalse(Unit::query()->where('code', 'UP-KENDARI')->exists());

        Unit::factory()->create(['code' => 'PLTD-POASIA']);
        $this->runMigration();
        $this->runMigration();
        $unit = Unit::query()->where('code', 'UP-KENDARI')->sole();

        $this->assertSame('UP Kendari', $unit->name);
        $this->assertSame(UnitType::Up, $unit->type);
        $this->assertTrue($unit->is_active);
        $this->assertNull($unit->service_unit_id);
        $this->assertFalse($unit->operator_pengusahaan);
        $this->assertSame(0, $unit->machines()->count());
    }

    public function test_the_pegawai_up_role_is_a_unit_scoped_non_shift_role_with_attendance_and_its_own_jadwal(): void
    {
        $role = Role::query()->where('name', RoleName::PegawaiUp->value)->sole();

        $this->assertSame(RoleScope::Unit, $role->scope);
        $this->assertSame('Pegawai UP Kendari', $role->display_name);
        $this->assertContains(RoleName::PegawaiUp, RoleName::nonShiftPresensiRoles());
        $this->assertSame(
            [PermissionName::OperatorPresensi->value, PermissionName::UpKendariJadwalView->value, PermissionName::UpKendariJadwalWrite->value, PermissionName::UpKendariFormulirView->value, PermissionName::UpKendariFormulirWrite->value, PermissionName::UpKendariProjectView->value, PermissionName::UpKendariProjectWrite->value, PermissionName::UpKendariLaporanView->value, PermissionName::UpKendariLaporanWrite->value, ...array_map(fn (PermissionName $p): string => $p->value, PermissionName::notifications())],
            array_map(fn (PermissionName $p): string => $p->value, RoleName::PegawaiUp->defaultPermissions()),
        );
    }

    public function test_a_pegawai_up_opens_absensi_pengajuan_and_resume_and_checks_in_on_the_non_shift_schedule(): void
    {
        Carbon::setTestNow('2026-12-21 00:05:00'); // 08:05 WITA, Monday
        [$user, $employee, $unit] = $this->pegawai();
        $schedule = WorkSchedule::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 12, 'group_type' => 'non_shift']);
        $schedule->entries()->create([
            'employee_id' => $employee->id,
            'work_date' => '2026-12-21',
            'attendance_code_id' => AttendanceCode::query()->where('code', 'P')->value('id'),
            'regu' => null,
        ]);

        $this->actingAs($user)->get(route('operator.presensi.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('operator/presensi/index')->where('office.unit', 'UP Kendari'));
        $this->actingAs($user)->get(route('operator.pengajuan.index'))->assertOk();
        $this->actingAs($user)->get(route('operator.resume.index'))->assertOk();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $this->actingAs($user)->post(route('operator.presensi.check-in'), [
            'latitude' => self::OFFICE['latitude'] + 50 / 111_195,
            'longitude' => self::OFFICE['longitude'],
            'accuracy' => 8,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $presence = EmployeePresence::query()->where('employee_id', $employee->id)->sole();
        $this->assertSame($unit->id, $presence->unit_id);
        $this->assertSame('P', $presence->shift_code);
    }

    public function test_a_pegawai_up_cannot_open_other_menus(): void
    {
        [$user] = $this->pegawai();

        $this->assertFalse($user->hasPermissionTo(PermissionName::OperatorLogsheetView));
        $this->assertFalse($user->hasPermissionTo(PermissionName::OperatorAbsensiView));
        $this->assertFalse($user->hasPermissionTo(PermissionName::OperatorMutasiView));

        $this->actingAs($user)->get(route('operator.logsheet.index'))->assertForbidden();
        $this->actingAs($user)->get(route('operator.absensi.index'))->assertForbidden();
        $this->actingAs($user)->get(route('laporan.hub'))->assertForbidden();
    }

    /**
     * A Pegawai UP Kendari account linked to a non-shift employee of the unit.
     *
     * @return array{0: User, 1: Employee, 2: Unit}
     */
    private function pegawai(): array
    {
        Unit::factory()->create(['code' => 'PLTD-POASIA']);
        $this->runMigration();
        $unit = Unit::query()->where('code', 'UP-KENDARI')->sole();
        $unit->update([...self::OFFICE, 'attendance_radius_m' => 300]);

        $user = $this->userWithRole(RoleName::PegawaiUp, $unit);
        $employee = Employee::factory()->create([
            'unit_id' => $unit->id,
            'user_id' => $user->id,
            'is_active' => true,
            'regu' => null,
            'position' => 'Staf UP Kendari',
        ]);

        return [$user, $employee, $unit->fresh()];
    }

    private function runMigration(): void
    {
        (require database_path('migrations/2026_12_21_104253_create_up_kendari_unit_and_pegawai_up_role.php'))->up();
    }
}
