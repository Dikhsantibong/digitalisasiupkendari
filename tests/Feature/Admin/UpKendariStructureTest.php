<?php

namespace Tests\Feature\Admin;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Enums\UpKendariPosition;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Operator\AttendanceRoster;
use App\Services\Pdm\PdmPersonnel;
use Database\Seeders\AttendanceCodeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Structure of UP Kendari (user, 2026-12-23): Project and Tim CBM PDM, moved
 * from PLTD Wua-Wua; since 2026-12-28 with Agung Saputra and one role per jabatan.
 */
class UpKendariStructureTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const STRUCTURE = [
        'Drajat Fadillah' => ['Project Koordinator', null],
        'Annisa Putri Amalia' => ['Admin Project', null],
        'Ikbal Patappoi' => ['Koordinator Tim CBM PDM', 'pdm'],
        'Lathifah Zahrani Madjid' => ['Officer CBM PDM', 'pdm'],
        'Rahma Yulia Umar' => ['Officer CBM PDM', 'pdm'],
        'Triono' => ['Officer CBM PDM', 'pdm'],
    ];

    private const ROLES_MIGRATION = '2026_12_28_130000_give_up_kendari_project_and_cbm_pdm_team_their_own_roles';

    private Unit $wuawua;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->wuawua = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua']);
    }

    public function test_the_officers_of_wua_wua_move_to_up_kendari_with_their_own_account(): void
    {
        $this->seedWuawuaOfficers();
        $before = Employee::query()->whereIn('name', array_keys(self::STRUCTURE))->get()->keyBy('name');
        User::query()->where('name', 'Triono')->sole()->forceFill(['password' => Hash::make('sudah-diganti')])->save();
        $userCount = User::query()->count();

        $up = $this->moveToUpKendari();
        $this->runMigration('2026_12_23_080000_move_project_and_cbm_pdm_team_to_up_kendari');

        $this->assertSame($userCount, User::query()->count(), 'no second account');
        $this->assertSame(6, $up->employees()->count());
        foreach (self::STRUCTURE as $name => [$position, $division]) {
            $employee = Employee::query()->where('name', $name)->sole();
            $this->assertSame($before[$name]->id, $employee->id, 'the same row, so its history stays linked');
            $this->assertSame([$before[$name]->user_id, $before[$name]->nip], [$employee->user_id, $employee->nip]);
            $this->assertSame([$up->id, $position, $division, true], [$employee->unit_id, $employee->position, $employee->division, $employee->is_active]);

            $this->assertSame($position, $employee->user->position);
            $assignment = $employee->user->roleAssignments()->with('role')->sole();
            $this->assertSame([RoleName::PegawaiUp->value, $up->id], [$assignment->role->name, $assignment->unit_id]);
        }

        $triono = User::query()->where('name', 'Triono')->sole();
        $this->assertSame('triono.wuawua@upkendari.co.id', $triono->email, 'the login stays');
        $this->assertTrue(Hash::check('sudah-diganti', $triono->password));
    }

    public function test_wua_wua_keeps_only_who_is_not_in_the_structure(): void
    {
        $this->seedWuawuaOfficers();
        $this->moveToUpKendari();

        $agung = User::query()->where('name', 'Agung Saputra')->sole();
        $this->assertTrue($agung->hasRole(RoleName::KoordinatorPdm->value));
        $this->assertSame(['Agung Saputra'], PdmPersonnel::unitMembers($this->wuawua)->pluck('name')->all());
    }

    public function test_another_role_and_the_past_jadwal_at_wua_wua_are_left_alone(): void
    {
        $this->seedWuawuaOfficers();
        $this->seed(AttendanceCodeSeeder::class);
        $ikbal = Employee::query()->where('name', 'Ikbal Patappoi')->sole();
        $ikbal->user->assignRole(RoleName::KoordinatorK3, $this->wuawua);
        $schedule = WorkSchedule::query()->create(['unit_id' => $this->wuawua->id, 'year' => 2026, 'month' => 11, 'group_type' => 'non_shift']);
        $entry = $schedule->entries()->create([
            'employee_id' => $ikbal->id,
            'work_date' => '2026-11-02',
            'attendance_code_id' => AttendanceCode::query()->where('code', 'P')->value('id'),
            'regu' => null,
        ]);

        $this->moveToUpKendari();

        $this->assertModelExists($entry);
        $this->assertEqualsCanonicalizing(
            [RoleName::KoordinatorK3->value, RoleName::PegawaiUp->value],
            $ikbal->user->roles()->pluck('roles.name')->all(),
        );
    }

    public function test_who_has_no_account_or_employee_row_yet_gets_one(): void
    {
        $namesake = Employee::factory()->create(['unit_id' => Unit::factory()->create()->id, 'name' => 'Triono', 'nip' => 'LAIN-1']);

        $up = $this->moveToUpKendari();
        $this->runMigration('2026_12_23_080000_move_project_and_cbm_pdm_team_to_up_kendari');

        $this->assertSame(6, $up->employees()->count());
        $user = User::query()->where('email', 'drajat-fadillah.upkendari@upkendari.co.id')->sole();
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertTrue($user->is_active);
        $this->assertSame('Project Koordinator', $user->employee->position);
        $this->assertSame('9226212KDN', $up->employees()->where('name', 'Triono')->sole()->nip);
        $this->assertNotSame($up->id, $namesake->refresh()->unit_id, 'a namesake of another unit is someone else');

        $this->actingAs($user)->get(route('operator.presensi.index'))->assertOk();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_the_jadwal_non_shift_lists_them_in_the_order_of_the_structure(): void
    {
        $this->seedWuawuaOfficers();
        $up = $this->moveToUpKendari();

        $this->assertSame(
            array_keys(self::STRUCTURE),
            app(AttendanceRoster::class)->employees($up, ScheduleGroupType::NonShift)->pluck('name')->all(),
        );
        $this->assertSame(
            ['Project', 'Project', 'Tim CBM PDM', 'Tim CBM PDM'],
            array_map(fn (UpKendariPosition $p): string => $p->team(), UpKendariPosition::cases()),
        );
    }

    public function test_a_database_without_the_unit_is_left_as_it_is(): void
    {
        $this->seedWuawuaOfficers();
        $this->runMigration('2026_12_23_080000_move_project_and_cbm_pdm_team_to_up_kendari');

        $this->assertSame(7, $this->wuawua->employees()->count());
    }

    public function test_every_jabatan_gets_its_own_role_and_the_whole_team_leaves_wua_wua(): void
    {
        $this->seedWuawuaOfficers();
        User::query()->where('name', 'Triono')->sole()->forceFill(['password' => Hash::make('sudah-diganti')])->save();
        $agung = Employee::query()->where('name', 'Agung Saputra')->sole();
        $up = $this->moveToUpKendari();
        // An account given the old role at Wua-Wua again after the first move.
        User::query()->where('name', 'Annisa Putri Amalia')->sole()->assignRole(RoleName::KoordinatorPdm, $this->wuawua);
        $userCount = User::query()->count();

        $this->runMigration(self::ROLES_MIGRATION);
        $this->runMigration(self::ROLES_MIGRATION);

        $this->assertSame($userCount, User::query()->count(), 'no second account');
        $this->assertSame(7, $up->employees()->count());
        $this->assertSame($agung->id, $up->employees()->where('name', 'Agung Saputra')->sole()->id);
        foreach ([...self::STRUCTURE, 'Agung Saputra' => ['Officer CBM PDM', 'pdm']] as $name => [$position, $division]) {
            $employee = Employee::query()->where('name', $name)->sole();
            $this->assertSame([$position, $division], [$employee->position, $employee->division]);
            $assignment = $employee->user->roleAssignments()->with('role')->sole();
            $this->assertSame([UpKendariPosition::from($position)->role()->value, $position, $up->id], [$assignment->role->name, $assignment->role->display_name, $assignment->unit_id], $name);
        }

        $this->assertTrue(Hash::check('sudah-diganti', User::query()->where('email', 'triono.wuawua@upkendari.co.id')->sole()->password));
        $this->assertSame(0, PdmPersonnel::unitMembers($this->wuawua)->count());
        $this->actingAs($agung->user->fresh())->get(route('dashboard'))->assertOk();
        $this->actingAs($agung->user->fresh())->get(route('up-kendari.jadwal.index'))->assertOk();
    }

    public function test_who_has_no_account_yet_gets_one_with_the_new_role(): void
    {
        $this->runMigration('2026_12_21_104253_create_up_kendari_unit_and_pegawai_up_role');
        $this->runMigration(self::ROLES_MIGRATION);

        $agung = User::query()->where('email', 'agung-saputra.upkendari@upkendari.co.id')->sole();
        $this->assertTrue($agung->hasRole(RoleName::OfficerCbmPdmUp->value));
        $this->assertTrue(Hash::check('password', $agung->password));
        $this->assertSame('Officer CBM PDM', $agung->employee->position);
        $this->assertSame(7, User::query()->whereHas('roleAssignments.role', fn ($query) => $query->where('name', 'like', '%_up'))->count());
    }

    public function test_every_account_of_a_person_is_moved_and_others_of_wua_wua_stay(): void
    {
        $this->seedWuawuaOfficers();
        $pic = User::factory()->create(['name' => 'PIC PdM Wua-Wua']);
        $pic->assignRole(RoleName::KoordinatorPdm, $this->wuawua);
        $second = User::factory()->create(['name' => 'Triono', 'email' => 'triono.upkendari@upkendari.co.id', 'employee_id' => null]);
        $this->moveToUpKendari();
        $second->assignRole(RoleName::KoordinatorPdm, $this->wuawua);

        $this->runMigration(self::ROLES_MIGRATION);

        $this->assertSame([RoleName::OfficerCbmPdmUp->value], $second->fresh()->roles()->pluck('roles.name')->all());
        $this->assertSame([$pic->id], User::query()->whereHas('roleAssignments', fn ($query) => $query
            ->where('unit_id', $this->wuawua->id)
            ->whereRelation('role', 'name', RoleName::KoordinatorPdm->value))->pluck('id')->all());
    }

    public function test_the_new_roles_take_over_what_role_and_akses_gave_pegawai_up_kendari(): void
    {
        $this->runMigration('2026_12_21_104253_create_up_kendari_unit_and_pegawai_up_role');
        $names = array_map(fn (UpKendariPosition $position): string => $position->role()->value, UpKendariPosition::cases());
        Role::query()->whereIn('name', $names)->delete();
        $pegawai = Role::query()->where('name', RoleName::PegawaiUp->value)->sole();
        $pegawai->permissions()->detach($pegawai->permissions()->where('name', PermissionName::UpKendariLaporanWrite->value)->value('permissions.id'));

        $this->runMigration(self::ROLES_MIGRATION);

        foreach ($names as $name) {
            $role = Role::query()->where('name', $name)->sole();
            $this->assertTrue($role->is_system);
            $this->assertEqualsCanonicalizing($pegawai->permissions()->pluck('name')->all(), $role->permissions()->pluck('name')->all());
        }
    }

    public function test_the_lists_filter_by_the_new_roles_and_jabatan(): void
    {
        $this->seedWuawuaOfficers();
        $up = $this->moveToUpKendari();
        $this->runMigration(self::ROLES_MIGRATION);
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $officer = Role::query()->where('name', RoleName::OfficerCbmPdmUp->value)->sole();
        $officers = ['Agung Saputra', 'Lathifah Zahrani Madjid', 'Rahma Yulia Umar', 'Triono'];

        $this->actingAs($admin)->get(route('admin.users.index', ['role_id' => $officer->id, 'unit_id' => $up->id]))
            ->assertInertia(fn ($page) => $page
                ->where('users.data', fn ($users): bool => collect($users)->pluck('name')->all() === $officers)
                ->where('users.data.0.assignments.0.role', 'Officer CBM PDM')
                ->where('users.data.0.assignments.0.scope_label', 'UP Kendari')
                ->where('options.roles', fn ($roles): bool => collect($roles)->pluck('display_name')
                    ->intersect(array_column(UpKendariPosition::cases(), 'value'))->count() === 4));
        $this->actingAs($admin)->get(route('admin.users.index', ['unit_id' => $this->wuawua->id]))
            ->assertInertia(fn ($page) => $page->has('users.data', 0));

        $this->actingAs($admin)->get(route('admin.employees.index', ['position' => 'Officer CBM PDM']))
            ->assertInertia(fn ($page) => $page->where('employees.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === $officers));
        Employee::query()->delete();
        $this->actingAs($admin)->get(route('admin.employees.index'))
            ->assertInertia(fn ($page) => $page->where('options.positions', fn ($positions): bool => collect(array_column(UpKendariPosition::cases(), 'value'))->diff($positions)->isEmpty()));
    }

    private function seedWuawuaOfficers(): void
    {
        $this->runMigration('2026_12_11_020159_seed_pltd_wua_wua_officer_pdm_accounts');
        $this->runMigration('2026_12_14_022311_seed_additional_pltd_wua_wua_officer_pdm_accounts');
    }

    private function moveToUpKendari(): Unit
    {
        $this->runMigration('2026_12_21_104253_create_up_kendari_unit_and_pegawai_up_role');
        $this->runMigration('2026_12_23_080000_move_project_and_cbm_pdm_team_to_up_kendari');

        return Unit::query()->where('code', 'UP-KENDARI')->sole();
    }

    private function runMigration(string $name): void
    {
        (require database_path("migrations/{$name}.php"))->up();
    }
}
