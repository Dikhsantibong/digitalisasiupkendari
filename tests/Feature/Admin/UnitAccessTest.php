<?php

namespace Tests\Feature\Admin;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Enums\UnitType;
use App\Models\ActivityLog;
use App\Models\BroadcastLog;
use App\Models\BroadcastSchedule;
use App\Models\BroadcastTarget;
use App\Models\BroadcastTemplate;
use App\Models\Employee;
use App\Models\Machine;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserFeedback;
use App\Services\Broadcast\Bot\BotNumbers;
use App\Services\Broadcast\BroadcastDispatcher;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Akses unit (user, 2026-12-28): only the units the Super Admin has opened
 * exist for the application. A closed unit, its data and its accounts are
 * hidden everywhere but in the menu Unit Pembangkit, and nothing is deleted.
 */
class UnitAccessTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_28_230000_open_only_the_socialized_units.php';

    private User $admin;

    private ServiceUnit $ulOpen;

    private ServiceUnit $ulClosed;

    private Unit $open;

    private Unit $closed;

    /** A closed unit in the UL of an open one (e.g. PLTM Langara in UL Wua-Wua). */
    private Unit $closedSibling;

    protected function setUp(): void
    {
        parent::setUp();
        // The pages must not ask a running Vite for their HTML.
        config(['inertia.ssr.enabled' => false]);
        $this->seedAccessControl();

        $this->ulOpen = ServiceUnit::factory()->create(['name' => 'UL Terbuka']);
        $this->ulClosed = ServiceUnit::factory()->create(['name' => 'UL Rahasia']);
        $this->open = $this->unit('PLTD Terbuka', $this->ulOpen, true);
        $this->closedSibling = $this->unit('PLTM Rahasia Satu', $this->ulOpen, false);
        $this->closed = $this->unit('PLTD Rahasia Dua', $this->ulClosed, false);
        $this->admin = $this->userWithRole(RoleName::SuperAdmin);
    }

    private function unit(string $name, ServiceUnit $ul, bool $open): Unit
    {
        $unit = Unit::factory()->forServiceUnit($ul)->ofType(UnitType::Pltd)->create(['name' => $name, 'is_active' => $open]);
        Machine::factory()->create(['unit_id' => $unit->id, 'name' => "Mesin {$name}", 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => "Pegawai {$name}", 'is_active' => true]);
        $this->userWithRole(RoleName::Operator, $unit)->update(['name' => "Akun {$name}", 'phone' => '08120000'.str_pad((string) $unit->id, 4, '0', STR_PAD_LEFT)]);
        ActivityLog::factory()->create(['unit_id' => $unit->id, 'service_unit_id' => $ul->id, 'description' => "Catatan {$name}"]);
        UserFeedback::query()->create([
            'user_id' => User::query()->where('name', "Akun {$name}")->value('id'), 'unit_id' => $unit->id,
            'category' => 'saran', 'subject' => "Saran {$name}", 'message' => 'Isi', 'status' => UserFeedback::STATUS_OPEN,
        ]);

        return $unit;
    }

    private function account(Unit $unit): User
    {
        return User::query()->where('name', "Akun {$unit->name}")->firstOrFail();
    }

    public function test_a_closed_unit_is_nowhere_for_the_super_admin(): void
    {
        $this->actingAs($this->admin);

        foreach ([
            'dashboard', 'admin.machines.index', 'admin.employees.index', 'admin.users.index', 'admin.activity-logs.index',
            'admin.attendance-locations.index', 'admin.master-import.index', 'admin.report-signers.index', 'admin.feedback.index',
            'admin.users.create', 'admin.employees.create', 'admin.machines.create', 'admin.broadcast.index', 'admin.reminder-settings.index', 'monitoring.index',
            'monitoring.input', 'monitoring.laporan', 'monitoring.kehadiran', 'laporan-ul.index', 'approvals.index', 'operator.logsheet.index',
            'operasi.input.index', 'har.input.index', 'k3.input.index', 'logistik.input.index', 'pdm.input.index', 'keuangan.cash-card.index',
            'up-kendari.koordinator.absensi.index', 'up-kendari.koordinator.tenaga-kerja.index', 'sla.combined.index',
        ] as $route) {
            $content = (string) $this->get(route($route))->assertOk()->getContent();

            $this->assertStringContainsString('Terbuka', $content, $route);
            $this->assertStringNotContainsString('Rahasia', $content, $route);
        }
    }

    public function test_the_super_admin_opens_and_closes_a_unit(): void
    {
        $this->actingAs($this->admin)->get(route('admin.units.index'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('units.total', 3)
            ->has('options.serviceUnits', 2));
        $this->get(route('admin.units.index', ['access' => 'closed']))->assertInertia(fn ($page) => $page->where('units.total', 2));
        $this->get(route('admin.units.show', $this->closed))->assertOk();
        $this->get(route('admin.units.edit', $this->closed))->assertOk();
        $this->get(route('admin.service-units.index'))->assertInertia(fn ($page) => $page
            ->has('serviceUnits.data', 2)
            ->where('serviceUnits.data.1.open_units_count', 1)
            ->where('serviceUnits.data.1.units_count', 2));

        $this->patch(route('admin.units.access', $this->closed), ['is_active' => true])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue($this->closed->fresh()->is_active);
        $this->assertTrue($this->admin->canAccessUnit($this->closed));
        $this->get(route('admin.machines.index'))->assertOk()->assertSee('PLTD Rahasia Dua')->assertDontSee('PLTM Rahasia Satu');
        $this->get(route('admin.service-units.index'))->assertSee('UL Rahasia');
        $this->get(route('admin.activity-logs.index'))->assertSee('Membuka akses unit PLTD Rahasia Dua');

        $this->patch(route('admin.units.access', $this->closed), ['is_active' => false])->assertRedirect();

        $this->assertFalse($this->admin->canAccessUnit($this->closed->fresh()));
        $this->get(route('admin.machines.index'))->assertDontSee('Mesin PLTD Rahasia Dua');
        // Who closed a unit stays readable.
        $this->get(route('admin.activity-logs.index'))->assertSee('Menutup akses unit PLTD Rahasia Dua')->assertDontSee('Catatan PLTD Rahasia Dua');
        $this->assertSame(1, Machine::query()->where('unit_id', $this->closed->id)->count(), 'Closing deletes nothing.');
    }

    public function test_only_the_super_admin_opens_a_unit(): void
    {
        $manager = $this->userWithRole(RoleName::ManagerUl, $this->ulOpen);
        $this->actingAs($manager);

        $this->patch(route('admin.units.access', $this->closedSibling), ['is_active' => true])->assertForbidden();
        $this->patch(route('admin.units.access', $this->open), ['is_active' => false])->assertForbidden();
        $this->get(route('admin.units.show', $this->closedSibling))->assertForbidden();
        $this->get(route('admin.units.index'))->assertOk()->assertSee('PLTD Terbuka')->assertDontSee('Rahasia');
        $this->get(route('admin.service-units.show', $this->ulOpen))->assertOk()->assertDontSee('Rahasia');
        $this->get(route('admin.employees.index'))->assertOk()->assertSee('Pegawai PLTD Terbuka')->assertDontSee('Rahasia');

        // The Manager UL may edit the unit, but the form does not switch its access.
        $this->put(route('admin.units.update', $this->open), [
            'code' => $this->open->code, 'name' => 'PLTD Terbuka', 'type' => $this->open->type->value,
            'status' => $this->open->status->value, 'service_unit_id' => $this->ulOpen->id, 'is_active' => '0',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($this->open->fresh()->is_active);
    }

    public function test_an_account_of_a_closed_unit_cannot_work_until_it_is_opened(): void
    {
        $account = $this->account($this->closed);
        $account->forceFill(['password' => Hash::make('kata-sandi')])->save();

        $this->post(route('login.store'), ['email' => $account->email, 'password' => 'kata-sandi']);
        $this->get(route('dashboard'))->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Akses unit Anda belum dibuka. Hubungi Super Admin.']);
        $this->assertGuest();

        // A session that is already open ends too, also for a fetch.
        $this->actingAs($account)->getJson(route('dashboard'))->assertForbidden()->assertJson(['message' => 'Akses unit Anda belum dibuka. Hubungi Super Admin.']);
        $this->assertGuest();

        $this->closed->update(['is_active' => true]);
        $this->actingAs($account->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_who_is_locked_out(): void
    {
        $mixed = $this->userWithRole(RoleName::Operator, $this->closed);
        $mixed->assignRole(RoleName::Operator, $this->open);
        $empty = ServiceUnit::factory()->create(['name' => 'UL Tanpa Unit']);

        $locked = [
            $this->account($this->closed), $this->account($this->closedSibling),
            $this->userWithRole(RoleName::ManagerUl, $this->ulClosed), $this->userWithRole(RoleName::AdminUl, $this->ulClosed),
        ];
        $free = [
            $this->admin, $mixed, $this->account($this->open), User::factory()->create(),
            $this->userWithRole(RoleName::ManagerUl, $this->ulOpen), $this->userWithRole(RoleName::ManagerUl, $empty), $this->userWithRole(RoleName::ManagerUp),
        ];

        foreach ($locked as $user) {
            $this->assertTrue($user->isLockedOut(), $user->name);
        }
        foreach ($free as $user) {
            $this->assertFalse($user->isLockedOut(), $user->name);
        }
        // The query for the lists follows the same rule.
        $this->assertEqualsCanonicalizing(array_column($free, 'id'), User::query()->withOpenAccess()->whereKey(array_column([...$locked, ...$free], 'id'))->pluck('id')->all());

        $this->assertSame([$this->open->id], $mixed->accessibleUnitIds());
        $this->assertSame([$this->open->id], $this->userWithRole(RoleName::ManagerUp)->accessibleUnitIds());
        $this->assertFalse($this->userWithRole(RoleName::ManagerUp)->canAccessUnit($this->closed));
        $this->assertFalse($this->admin->isAssignedToUnit($this->closed));
        $this->assertFalse($this->admin->canAccessServiceUnit($this->ulClosed));
        $this->assertEqualsCanonicalizing(['UL Terbuka', 'UL Tanpa Unit'], ServiceUnit::query()->visibleTo($this->admin)->pluck('name')->all());
    }

    public function test_pindah_akun_does_not_offer_an_account_of_a_closed_unit(): void
    {
        $this->actingAs($this->admin);

        $names = collect($this->getJson(route('admin.impersonation.users'))->assertOk()->json('users'))->pluck('name');
        $this->assertContains('Akun PLTD Terbuka', $names);
        $this->assertNotContains('Akun PLTD Rahasia Dua', $names);
        $this->post(route('admin.impersonation.start', $this->account($this->closed)), ['password' => 'password'])->assertForbidden();
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_records_without_a_unit_stay_visible(): void
    {
        ActivityLog::factory()->create(['unit_id' => null, 'service_unit_id' => null, 'description' => 'Catatan umum']);
        Employee::factory()->create(['unit_id' => null, 'service_unit_id' => $this->ulOpen->id, 'name' => 'Pegawai UL Terbuka', 'position' => EmployeePosition::ManagerUl->value]);
        Employee::factory()->create(['unit_id' => null, 'service_unit_id' => $this->ulClosed->id, 'name' => 'Pegawai UL Rahasia', 'position' => EmployeePosition::ManagerUl->value]);

        $this->assertEqualsCanonicalizing(['Catatan umum', 'Catatan PLTD Terbuka'], ActivityLog::query()->visibleTo($this->admin)->where('description', 'like', 'Catatan%')->pluck('description')->all());
        $this->assertEqualsCanonicalizing(['Pegawai PLTD Terbuka', 'Pegawai UL Terbuka'], Employee::query()->visibleTo($this->admin)->pluck('name')->all());
    }

    public function test_the_broadcast_and_the_bot_leave_a_closed_unit_out(): void
    {
        $schedule = BroadcastSchedule::factory()->create([
            'broadcast_template_id' => BroadcastTemplate::factory()->create(['body' => 'Data {unit}'])->id, 'per_unit' => true, 'unit_ids' => [],
        ]);
        $targets = collect([null, $this->open->id, $this->closed->id])
            ->map(fn (?int $unitId): BroadcastTarget => BroadcastTarget::factory()->create(['unit_id' => $unitId]));
        $schedule->targets()->sync($targets->pluck('id'));

        app(BroadcastDispatcher::class)->queueSchedule($schedule->fresh(['template', 'targets.unit']), Carbon::parse('2026-12-28 07:00', 'Asia/Makassar'));

        $this->assertSame(['PLTD Terbuka', 'PLTD Terbuka'], BroadcastLog::query()->pluck('unit_name')->all());

        $numbers = app(BotNumbers::class);
        $registered = $numbers->registered();
        $this->assertTrue($numbers->accounts((string) BotNumbers::normalize($this->account($this->closed)->phone))->sole()->isLockedOut(), 'Known, so that it is told why.');
        $this->closed->update(['is_active' => true]);
        $this->assertSame($registered + 1, $numbers->registered());
    }

    public function test_the_migration_opens_the_four_socialized_units_only(): void
    {
        /** @var Migration $migration */
        $migration = require database_path(self::MIGRATION);

        // Without those units (a new installation) nothing is closed.
        $migration->up();
        $this->assertTrue($this->open->fresh()->is_active);

        $codes = ['PLTD-POASIA', 'PLTD-POASIA-CONT', 'PLTD-WUAWUA', 'PLTD-LANGARA', 'PLTM-LANGARA', 'PLTD-KOLAKA'];
        foreach ($codes as $code) {
            Unit::factory()->create(['code' => $code, 'type' => 'pltd', 'is_active' => true]);
        }
        Unit::query()->where('code', 'UP-KENDARI')->first() ?? Unit::factory()->create(['code' => 'UP-KENDARI', 'type' => 'up', 'is_active' => true]);

        $migration->up();

        $this->assertEqualsCanonicalizing(
            ['PLTD-POASIA', 'PLTD-POASIA-CONT', 'PLTD-WUAWUA', 'PLTD-LANGARA', 'UP-KENDARI'],
            Unit::query()->where('is_active', true)->pluck('code')->all(),
        );

        // Seeding the master units again keeps what is closed.
        $this->seed(OrganizationSeeder::class);
        $this->assertFalse(Unit::query()->where('code', 'PLTD-KOLAKA')->sole()->is_active);
        $this->assertTrue(Unit::query()->where('code', 'PLTD-POASIA')->sole()->is_active);
    }
}
