<?php

namespace Tests\Feature\Settings;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\Role;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Notifications\ProfileReminders;
use App\Services\Notifications\ReminderSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ChangesReminderSettings;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Panel "Lengkapi profil" & Data Pegawai on the profile page (user, 2026-12-28).
 */
class ProfileEmployeeDataTest extends TestCase
{
    use ChangesReminderSettings, InteractsWithAccessControl, RefreshDatabase;

    private const DATA = [
        'contract_status' => 'pkwt',
        'phone' => '+62 812-3456-7890',
        'id_card_number' => '7471 0101 0190 0001',
        'npwp' => '01.234.567.8-901.000',
        'personal_email' => 'pegawai@example.test',
        'address' => 'Jl. Contoh No. 1, Kendari',
        'bpjs_kpj' => 'KPJ-UJI-1',
        'bpjs_member_code' => 'TK-UJI-1',
        'bpjs_health_number' => '0000000000001',
        'dplk_account_number' => '00-UJI-01',
        'education_level' => 's1',
    ];

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        Storage::fake('local');
        Storage::fake('public');
        $this->unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function employeeWithRole(RoleName $role, array $attributes = []): Employee
    {
        $scope = $role === RoleName::ManagerUl ? $this->unit->serviceUnit : $this->unit;

        return Employee::factory()->forUnit($this->unit)->create([
            'user_id' => $this->userWithRole($role, $scope)->id,
            'position' => 'Teknisi',
            ...$attributes,
        ]);
    }

    /**
     * @return array<string, array{RoleName}>
     */
    public static function askedRoles(): array
    {
        return collect([RoleName::Operator, RoleName::KoordinatorK3, RoleName::StafOperasi, RoleName::Harmes, RoleName::ProjectLeaderOperasi])
            ->mapWithKeys(fn (RoleName $role): array => [$role->value => [$role]])->all();
    }

    #[DataProvider('askedRoles')]
    public function test_every_account_is_asked_for_all_the_data_of_master_pegawai(RoleName $role): void
    {
        $this->actingAs($this->employeeWithRole($role)->user)->get(route('profile.edit'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('profileAlert.filled', 0)
                ->where('profileAlert.total', 12)
                ->where('profileAlert.missing', array_values(ProfileReminders::FIELDS))
                ->where('profileAlert.url', '/settings/profile#data-pegawai'));
    }

    public function test_the_panel_can_be_switched_off_in_pengaturan_notifikasi(): void
    {
        $user = $this->employeeWithRole(RoleName::Operator)->user;
        $this->setReminder(ReminderSettings::PROFILE, active: false);

        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('profileAlert', null)->where('employeeStatus.total', 12));
    }

    /**
     * @return array<string, array{RoleName}>
     */
    public static function exemptRoles(): array
    {
        return collect([RoleName::ManagerUl, ...RoleName::teamLeaders()])
            ->mapWithKeys(fn (RoleName $role): array => [$role->value => [$role]])->all();
    }

    #[DataProvider('exemptRoles')]
    public function test_team_leaders_and_the_manager_ul_are_not_asked(RoleName $role): void
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create([
            'role_id' => Role::query()->where('name', $role->value)->firstOrFail()->id,
            'unit_id' => null,
            'service_unit_id' => $role === RoleName::ManagerUl ? $this->unit->service_unit_id : null,
        ]);
        Employee::factory()->forUnit($this->unit)->create(['user_id' => $user->id, 'position' => 'Pegawai']);

        $this->assertNull(app(ProfileReminders::class)->pendingFor($user->fresh()));
    }

    public function test_the_jabatan_of_a_team_leader_or_manager_ul_is_enough_and_an_account_without_pegawai_is_not_asked(): void
    {
        $reminders = app(ProfileReminders::class);

        foreach (['TL Operasi', EmployeePosition::ManagerUl->value] as $position) {
            $employee = $this->employeeWithRole(RoleName::StafOperasi, ['position' => $position]);
            $this->assertNull($reminders->pendingFor($employee->user), $position);
        }

        $this->assertNull($reminders->pendingFor($this->employeeWithRole(RoleName::Operator, ['is_active' => false])->user));

        $account = $this->userWithRole(RoleName::AkunUnit, $this->unit);
        $this->assertNull($reminders->pendingFor($account));
        $this->actingAs($account)->get(route('profile.edit'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('employeeData', null)->where('employeeStatus', null)->where('profileAlert', null));
        $this->actingAs($account)->post(route('profile.update.employee'), self::DATA)->assertForbidden();
        $this->assertSame(3, Employee::query()->count());
    }

    public function test_the_pegawai_with_the_nip_of_the_account_is_found_before_they_are_linked(): void
    {
        $user = $this->userWithRole(RoleName::Operator, $this->unit);
        $user->update(['employee_id' => 'OPR-UJI-1']);
        $employee = Employee::factory()->forUnit($this->unit)->create(['nip' => 'OPR-UJI-1', 'position' => 'Operator']);

        $this->assertCount(12, app(ProfileReminders::class)->pendingFor($user->fresh())['missing']);

        $this->actingAs($user)->post(route('profile.update.employee'), ['phone' => '081234567890'])->assertSessionHasNoErrors();
        $this->assertSame('081234567890', $employee->fresh()->phone);
        $this->assertSame($user->id, $employee->fresh()->user_id);
    }

    public function test_the_panel_leaves_once_the_user_filled_in_everything(): void
    {
        $employee = $this->employeeWithRole(RoleName::Operator);
        $user = $employee->user;

        // In steps: what is saved counts, the rest is still asked.
        $this->actingAs($user)->post(route('profile.update.employee'), Arr::only(self::DATA, ['phone', 'address']))
            ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
        $this->assertSame(2, app(ProfileReminders::class)->pendingFor($user->fresh())['filled']);

        $this->actingAs($user)->post(route('profile.update.employee'), self::DATA)->assertSessionHasNoErrors();
        $this->assertSame(['Tanda Tangan Digital'], app(ProfileReminders::class)->pendingFor($user->fresh())['missing']);

        $this->actingAs($user)->post(route('profile.update.signature'), [
            'signature' => UploadedFile::fake()->image('ttd.png', 20, 10),
        ])->assertSessionHasNoErrors();

        $this->actingAs($user->fresh())->get(route('profile.edit'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('profileAlert', null)
                ->where('employeeStatus.missing', [])
                ->where('employeeData.id_card_number', '7471010101900001')
                ->missing('employeeData.notes'));

        $log = ActivityLog::query()->where('description', 'like', 'Melengkapi data pegawai sendiri%')->latest('id')->firstOrFail();
        $this->assertContains('id_card_number', $log->properties['changed']);
        $this->assertStringNotContainsString('7471010101900001', (string) json_encode($log->properties));
    }

    public function test_a_number_the_pegawai_does_not_have_counts_as_filled_in(): void
    {
        $employee = $this->employeeWithRole(RoleName::Operator, ['npwp' => '012345678901000', 'signature_path' => 'signatures/a.png']);
        $filled = Arr::except(self::DATA, ProfileReminders::MAY_BE_ABSENT);

        $this->actingAs($employee->user)->post(route('profile.update.employee'), [...$filled, 'not_owned_data' => ProfileReminders::MAY_BE_ABSENT])
            ->assertSessionHasNoErrors();

        $employee->refresh();
        $this->assertNull($employee->npwp);
        $this->assertSame([], ProfileReminders::status($employee)['missing']);

        // Taken back: asked again.
        $this->actingAs($employee->user->fresh())->post(route('profile.update.employee'), $filled)->assertSessionHasNoErrors();
        $this->assertNull($employee->fresh()->not_owned_data);
        $this->assertCount(5, ProfileReminders::status($employee->fresh())['missing']);

        // Everyone has a KTP, an address and a phone.
        $this->actingAs($employee->user->fresh())->post(route('profile.update.employee'), ['not_owned_data' => ['id_card_number']])
            ->assertSessionHasErrors('not_owned_data.0');
    }

    public function test_only_the_own_personal_data_is_saved(): void
    {
        $employee = $this->employeeWithRole(RoleName::Operator, ['nip' => 'OPR-1', 'notes' => 'Catatan pengelola', 'regu' => 'A']);
        $other = $this->employeeWithRole(RoleName::Operator, ['phone' => '081100000000']);

        $this->actingAs($employee->user)->post(route('profile.update.employee'), [
            ...self::DATA,
            'id' => $other->id, 'user_id' => $other->user_id, 'name' => 'Orang Lain', 'nip' => 'X', 'position' => 'Manager UL',
            'regu' => 'B', 'unit_id' => 999, 'notes' => 'Diubah', 'is_active' => '0',
        ])->assertSessionHasNoErrors();

        $saved = $employee->fresh();
        $this->assertSame([$employee->name, 'OPR-1', 'Teknisi', 'A', $this->unit->id, 'Catatan pengelola', true], [$saved->name, $saved->nip, $saved->position, $saved->regu, $saved->unit_id, $saved->notes, $saved->is_active]);
        $this->assertSame('081100000000', $other->fresh()->phone);

        $this->actingAs($employee->user)->post(route('profile.update.employee'), ['id_card_number' => '123', 'phone' => 'abc', 'npwp' => '12'])
            ->assertSessionHasErrors(['id_card_number', 'phone', 'npwp']);
    }

    public function test_certificates_are_the_own_ones_only(): void
    {
        $employee = $this->employeeWithRole(RoleName::Operator);
        $foreign = EmployeeCertificate::factory()->for($this->employeeWithRole(RoleName::Operator))->create(['name' => 'Welder', 'file_path' => 'pegawai/9/s.pdf']);
        Storage::disk('local')->put('pegawai/9/s.pdf', 'orang lain');

        $this->actingAs($employee->user)->post(route('profile.update.employee'), [
            'sync_certificates' => '1',
            'certificates' => [['id' => '', 'name' => 'Ahli K3', 'valid_until' => '2027-05-01', 'file' => UploadedFile::fake()->create('k3.pdf', 10, 'application/pdf')]],
        ])->assertSessionHasNoErrors();

        $certificate = $employee->certificates()->firstOrFail();
        $this->assertStringStartsWith("pegawai/{$employee->id}/", (string) $certificate->file_path);
        $url = route('profile.certificate', $certificate, absolute: false);
        $this->actingAs($employee->user)->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('employeeData.certificates.0.url', $url));
        $this->actingAs($employee->user)->get($url)->assertOk();

        $this->actingAs($employee->user)->get(route('profile.certificate', $foreign))->assertNotFound();
        $this->actingAs($employee->user)->post(route('profile.update.employee'), [
            'sync_certificates' => '1', 'certificates' => [['id' => $foreign->id, 'name' => 'Diambil']],
        ])->assertSessionHasErrors('certificates.0.id');
        $this->assertSame('Welder', $foreign->fresh()->name);

        // A save without the list leaves the sertifikat alone.
        $this->actingAs($employee->user)->post(route('profile.update.employee'), ['phone' => '081234567890'])->assertSessionHasNoErrors();
        $this->assertSame(1, $employee->certificates()->count());
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        $this->post(route('profile.update.employee'), self::DATA)->assertRedirect(route('login'));
    }
}
