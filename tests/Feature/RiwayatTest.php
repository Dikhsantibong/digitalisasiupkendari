<?php

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RiwayatTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('riwayat.index'))->assertRedirect(route('login'));
    }

    public function test_riwayat_lists_only_the_accounts_own_activity_newest_first_without_sign_ins(): void
    {
        Carbon::setTestNow('2026-12-22 10:00:00');
        $user = User::factory()->create();
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia']);

        ActivityLog::factory()->for($user)->forUnit($unit)->event(ActivityEvent::Updated)->create([
            'description' => 'Menyimpan Logsheet Mesin',
            'created_at' => '2026-12-22 08:00:00',
        ]);
        ActivityLog::factory()->for($user)->event(ActivityEvent::Created)->create([
            'description' => 'Membuat pengajuan izin',
            'created_at' => '2026-12-21 08:00:00',
        ]);
        ActivityLog::factory()->for($user)->event(ActivityEvent::LoggedIn)->create(['created_at' => '2026-12-22 07:00:00']);
        ActivityLog::factory()->for($user)->event(ActivityEvent::LoggedOut)->create(['created_at' => '2026-12-22 07:30:00']);
        ActivityLog::factory()->event(ActivityEvent::Updated)->create([
            'description' => 'Aktivitas akun lain',
            'created_at' => '2026-12-22 09:00:00',
        ]);

        $this->actingAs($user)
            ->get(route('riwayat.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('riwayat/index')
                ->where('days', 30)
                ->where('periods', [7, 30, 90])
                ->where('total', 2)
                ->has('items', 2)
                ->where('items.0.description', 'Menyimpan Logsheet Mesin')
                ->where('items.0.event', 'updated')
                ->where('items.0.event_label', 'Diubah')
                ->where('items.0.tone', 'warning')
                ->where('items.0.unit', 'PLTD Poasia')
                ->where('items.1.description', 'Membuat pengajuan izin')
                ->where('items.1.unit', null));
    }

    public function test_riwayat_shows_only_the_picked_period(): void
    {
        Carbon::setTestNow('2026-12-22 10:00:00');
        $user = User::factory()->create();

        ActivityLog::factory()->for($user)->event(ActivityEvent::Updated)->create(['created_at' => '2026-12-16 00:00:00']);
        ActivityLog::factory()->for($user)->event(ActivityEvent::Updated)->create(['created_at' => '2026-12-15 23:59:59']);
        ActivityLog::factory()->for($user)->event(ActivityEvent::Updated)->create(['created_at' => '2026-10-01 12:00:00']);

        $this->actingAs($user)
            ->get(route('riwayat.index', ['hari' => 7]))
            ->assertInertia(fn (Assert $page) => $page->where('days', 7)->where('total', 1)->has('items', 1));

        $this->actingAs($user)
            ->get(route('riwayat.index', ['hari' => 90]))
            ->assertInertia(fn (Assert $page) => $page->where('days', 90)->where('total', 3)->has('items', 3));
    }

    public function test_an_unknown_period_falls_back_to_thirty_days(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('riwayat.index', ['hari' => 365]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('days', 30)->where('total', 0)->has('items', 0));
    }

    public function test_riwayat_caps_the_list_but_reports_the_full_count(): void
    {
        $user = User::factory()->create();

        ActivityLog::factory()->for($user)->event(ActivityEvent::Updated)->count(205)->create(['created_at' => now()->subHour()]);

        $this->actingAs($user)
            ->get(route('riwayat.index'))
            ->assertInertia(fn (Assert $page) => $page->where('total', 205)->where('limit', 200)->has('items', 200));
    }
}
