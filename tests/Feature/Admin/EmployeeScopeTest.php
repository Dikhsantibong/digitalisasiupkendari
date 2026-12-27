<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Data Pegawai: a Manager UL fills in the pegawai of the own UL only, and links
 * them only to accounts of that UL. The account decides who may sign the
 * reports of a jabatan, so the server checks it, not just the list in the form.
 */
class EmployeeScopeTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private ServiceUnit $ownUl;

    private ServiceUnit $otherUl;

    private Unit $ownUnit;

    private Unit $otherUnit;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seedAccessControl();
        [$this->ownUl, $this->otherUl] = ServiceUnit::factory()->count(2)->create()->all();
        $this->ownUnit = Unit::factory()->forServiceUnit($this->ownUl)->create();
        $this->otherUnit = Unit::factory()->forServiceUnit($this->otherUl)->create();
        $this->manager = $this->userWithRole(RoleName::ManagerUl, $this->ownUl);
    }

    /** @param array<string, mixed> $input */
    private function store(User $by, array $input): TestResponse
    {
        return $this->actingAs($by)->post(route('admin.employees.store'), ['name' => 'Pegawai Uji', 'is_active' => '1', ...$input]);
    }

    /** @param array<string, mixed> $input */
    private function change(User $by, Employee $employee, array $input): TestResponse
    {
        return $this->actingAs($by)->put(route('admin.employees.update', $employee), [
            'name' => $employee->name, 'is_active' => '1', 'unit_id' => $employee->unit_id, 'service_unit_id' => $employee->service_unit_id, 'user_id' => $employee->user_id, ...$input,
        ]);
    }

    /** An account the Manager UL may not link: of another UL, of the whole organisation, or without any role. */
    private function foreignAccount(string $kind): User
    {
        return match ($kind) {
            'super admin' => $this->userWithRole(RoleName::SuperAdmin),
            'manager up' => $this->userWithRole(RoleName::ManagerUp),
            'manager of another ul' => $this->userWithRole(RoleName::ManagerUl, $this->otherUl),
            'staff of another ul' => $this->userWithRole(RoleName::KoordinatorOperasi, $this->otherUnit),
            'without a role' => User::factory()->create(),
        };
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function foreignAccounts(): iterable
    {
        foreach (['super admin', 'manager up', 'manager of another ul', 'staff of another ul', 'without a role'] as $kind) {
            yield $kind => [$kind];
        }
    }

    public function test_a_manager_cannot_place_an_employee_outside_the_ul(): void
    {
        $this->store($this->manager, ['unit_id' => $this->otherUnit->id])->assertSessionHasErrors('unit_id');
        $this->store($this->manager, ['service_unit_id' => $this->otherUl->id])->assertSessionHasErrors('service_unit_id');
        // One field inside does not cover for the other.
        $this->store($this->manager, ['unit_id' => $this->ownUnit->id, 'service_unit_id' => $this->otherUl->id])->assertSessionHasErrors('service_unit_id');
        $this->assertSame(0, Employee::query()->count());

        $employee = Employee::factory()->forUnit($this->ownUnit)->create();
        $this->change($this->manager, $employee, ['unit_id' => $this->otherUnit->id])->assertSessionHasErrors('unit_id');
        $this->change($this->manager, $employee, ['service_unit_id' => $this->otherUl->id])->assertSessionHasErrors('service_unit_id');
        $this->assertSame($this->ownUnit->id, $employee->fresh()->unit_id);
    }

    #[DataProvider('foreignAccounts')]
    public function test_a_manager_cannot_link_an_account_outside_the_ul(string $kind): void
    {
        $account = $this->foreignAccount($kind);

        $this->store($this->manager, ['unit_id' => $this->ownUnit->id, 'user_id' => $account->id])->assertSessionHasErrors('user_id');
        $this->assertSame(0, Employee::query()->count());

        $employee = Employee::factory()->forUnit($this->ownUnit)->create(['user_id' => null]);
        $this->change($this->manager, $employee, ['user_id' => $account->id])->assertSessionHasErrors('user_id');
        $this->assertNull($employee->fresh()->user_id);
    }

    /** The holder of a jabatan in another UL is not told either. */
    public function test_a_refusal_does_not_name_an_employee_of_another_ul(): void
    {
        Employee::factory()->forUnit($this->otherUnit)->create(['name' => 'Nama Rahasia', 'position' => 'Project Leader', 'is_active' => true]);

        $this->store($this->manager, ['unit_id' => $this->otherUnit->id, 'position' => 'Project Leader'])
            ->assertSessionHasErrors('unit_id')->assertSessionDoesntHaveErrors('position');
    }

    public function test_the_form_offers_a_manager_only_accounts_of_the_ul(): void
    {
        $inUnit = $this->userWithRole(RoleName::KoordinatorOperasi, $this->ownUnit);
        foreach (self::foreignAccounts() as [$kind]) {
            $this->foreignAccount($kind);
        }

        $ids = $this->actingAs($this->manager)->get(route('admin.employees.create'))->assertOk()->inertiaProps('options.users');
        $this->assertEqualsCanonicalizing([$this->manager->id, $inUnit->id], array_column($ids, 'id'));
    }

    public function test_a_manager_still_manages_the_own_ul(): void
    {
        $second = Unit::factory()->forServiceUnit($this->ownUl)->create();
        $account = $this->userWithRole(RoleName::KoordinatorOperasi, $this->ownUnit);

        $this->store($this->manager, ['unit_id' => $this->ownUnit->id, 'service_unit_id' => $this->ownUl->id, 'user_id' => $account->id])->assertSessionHasNoErrors();
        $employee = Employee::query()->sole();
        $this->assertSame([$this->ownUnit->id, $this->ownUl->id, $account->id], [$employee->unit_id, $employee->service_unit_id, $employee->user_id]);

        // To another unit of the same UL, and without an account.
        $this->change($this->manager, $employee, ['unit_id' => $second->id, 'user_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame([$second->id, null], [$employee->fresh()->unit_id, $employee->fresh()->user_id]);

        // The Manager UL is a pegawai too.
        $this->store($this->manager, ['name' => 'Manager', 'service_unit_id' => $this->ownUl->id, 'user_id' => $this->manager->id])->assertSessionHasNoErrors();
    }

    /** What an administrator linked earlier stays, also when the Manager UL could not have chosen it. */
    public function test_an_existing_link_survives_an_edit(): void
    {
        $account = $this->foreignAccount('staff of another ul');
        $employee = Employee::factory()->forUnit($this->ownUnit)->create(['user_id' => $account->id, 'service_unit_id' => $this->otherUl->id]);

        $ids = $this->actingAs($this->manager)->get(route('admin.employees.edit', $employee))->assertOk()->inertiaProps('options.users');
        $this->assertContains($account->id, array_column($ids, 'id'));

        $this->change($this->manager, $employee, ['name' => 'Nama Baru'])->assertSessionHasNoErrors();
        $this->assertSame(['Nama Baru', $account->id, $this->otherUl->id], [$employee->fresh()->name, $employee->fresh()->user_id, $employee->fresh()->service_unit_id]);
    }

    public function test_an_inactive_linked_account_stays_in_the_form(): void
    {
        $account = $this->userWithRole(RoleName::KoordinatorOperasi, $this->ownUnit);
        $account->update(['is_active' => false]);
        $employee = Employee::factory()->forUnit($this->ownUnit)->create(['user_id' => $account->id]);

        foreach ([$this->manager, $this->userWithRole(RoleName::SuperAdmin)] as $editor) {
            $ids = $this->actingAs($editor)->get(route('admin.employees.edit', $employee))->assertOk()->inertiaProps('options.users');
            $this->assertContains($account->id, array_column($ids, 'id'));
        }
    }

    public function test_a_super_admin_may_choose_any_unit_and_account(): void
    {
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $account = $this->foreignAccount('without a role');

        $this->store($admin, ['unit_id' => $this->otherUnit->id, 'service_unit_id' => $this->ownUl->id, 'user_id' => $account->id])->assertSessionHasNoErrors();
        $this->change($admin, Employee::query()->sole(), ['unit_id' => $this->ownUnit->id, 'user_id' => $admin->id])->assertSessionHasNoErrors();
        $this->assertSame($admin->id, Employee::query()->sole()->user_id);

        $users = $this->actingAs($admin)->get(route('admin.employees.create'))->inertiaProps('options.users');
        $this->assertCount(User::query()->where('is_active', true)->count(), $users);
    }
}
