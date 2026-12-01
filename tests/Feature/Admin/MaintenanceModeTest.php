<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\MaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class MaintenanceModeTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        app(MaintenanceMode::class)->disable();
    }

    protected function tearDown(): void
    {
        app(MaintenanceMode::class)->disable();

        parent::tearDown();
    }

    public function test_only_super_admin_can_view_and_toggle_maintenance_mode(): void
    {
        $serviceUnit = ServiceUnit::factory()->create();
        $unit = Unit::factory()->create(['service_unit_id' => $serviceUnit->id]);

        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($superAdmin)
            ->get(route('admin.maintenance.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/maintenance/index')
                ->where('maintenance.enabled', false));

        foreach ([
            RoleName::Operator,
            RoleName::ProjectLeaderOperasi,
            RoleName::KoordinatorOperasi,
            RoleName::ManagerUl,
        ] as $role) {
            $scope = $role === RoleName::ManagerUl ? $serviceUnit : $unit;
            $user = $this->userWithRole($role, $scope);

            $this->actingAs($user)
                ->get(route('admin.maintenance.index'))
                ->assertForbidden();

            $this->actingAs($user)
                ->post(route('admin.maintenance.update'), ['enabled' => true])
                ->assertForbidden();
        }

        $this->assertFalse(app(MaintenanceMode::class)->isEnabled());
    }

    public function test_maintenance_mode_blocks_other_users_while_keeping_super_admin_and_auth_working(): void
    {
        $unit = Unit::factory()->create();
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $leader = $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit);

        // Super Admin activates maintenance mode with custom details.
        $this->actingAs($superAdmin)
            ->post(route('admin.maintenance.update'), [
                'enabled' => true,
                'title' => 'Pemeliharaan Terjadwal',
                'message' => 'Sedang dilakukan pembaruan database.',
                'estimated_end' => 'Pukul 12:00 WITA',
            ])
            ->assertRedirect();

        $this->assertTrue(app(MaintenanceMode::class)->isEnabled());

        // Super Admin keeps full access to dashboard, maintenance settings and operator pages.
        $this->actingAs($superAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('maintenance.enabled', true));

        $this->actingAs($superAdmin)
            ->get(route('admin.maintenance.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('maintenance.enabled', true)
                ->where('maintenance.title', 'Pemeliharaan Terjadwal')
                ->where('maintenance.estimated_end', 'Pukul 12:00 WITA')
                ->where('maintenance.enabled_by.id', $superAdmin->id));

        $this->actingAs($superAdmin)
            ->get(route('operator.absensi.index', ['unit_id' => $unit->id]))
            ->assertOk();

        // Regular users receive HTTP 503 with the maintenance Inertia page on page visits.
        foreach ([$operator, $leader] as $user) {
            $this->actingAs($user)
                ->get(route('dashboard'))
                ->assertStatus(503)
                ->assertInertia(fn ($page) => $page
                    ->component('maintenance')
                    ->where('maintenance.enabled', true)
                    ->where('maintenance.title', 'Pemeliharaan Terjadwal')
                    ->where('signed_in', true));
        }

        // Non-Inertia JSON requests by non-Super Admin return HTTP 503 JSON.
        $this->actingAs($operator)
            ->getJson(route('notifications.feed'))
            ->assertStatus(503)
            ->assertJsonPath('maintenance', true);

        // Allowlisted routes (login, session heartbeat, public signature verification) stay accessible.
        auth()->logout();
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('maintenance.enabled', true));

        $this->actingAs($operator)
            ->getJson(route('session.check'))
            ->assertOk()
            ->assertJsonPath('authenticated', true);

        $verifyResponse = $this->get(route('signature.verify', [
            'ref' => '999999',
            'token' => str_repeat('a', 32),
        ]));
        $this->assertNotSame(503, $verifyResponse->status()); // Passed maintenance middleware rather than returning 503.

        // Disabling maintenance restores normal access for everyone.
        $this->actingAs($superAdmin)
            ->post(route('admin.maintenance.update'), ['enabled' => false])
            ->assertRedirect();

        $this->assertFalse(app(MaintenanceMode::class)->isEnabled());

        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('maintenance.enabled', false));
    }

    public function test_super_admin_can_exit_impersonation_even_while_maintenance_is_active(): void
    {
        $unit = Unit::factory()->create();
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $superAdmin->forceFill(['password' => Hash::make('rahasia-admin')])->save();
        $operator = $this->userWithRole(RoleName::Operator, $unit);

        $this->actingAs($superAdmin)
            ->post(route('admin.impersonation.start', $operator), ['password' => 'rahasia-admin'])
            ->assertRedirect();
        $this->assertAuthenticatedAs($operator);

        app(MaintenanceMode::class)->enable($superAdmin);

        // While impersonating operator during maintenance, operator routes show 503 with impersonating = true.
        $this->get(route('dashboard'))
            ->assertStatus(503)
            ->assertInertia(fn ($page) => $page
                ->component('maintenance')
                ->where('impersonating', true));

        // Super Admin can still exit impersonation back to their own account and retain access.
        $this->post(route('impersonation.stop'))
            ->assertRedirect(route('admin.users.index'));

        $this->get(route('admin.maintenance.index'))->assertOk();
    }
}
