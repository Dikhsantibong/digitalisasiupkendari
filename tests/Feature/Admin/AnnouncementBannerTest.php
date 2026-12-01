<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\AnnouncementBanner;
use App\Models\ServiceUnit;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class AnnouncementBannerTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_only_super_admin_can_manage_announcement_banners(): void
    {
        $serviceUnit = ServiceUnit::factory()->create();
        $unit = Unit::factory()->create(['service_unit_id' => $serviceUnit->id]);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $superAdmin->forceFill(['password' => Hash::make('rahasia-admin')])->save();

        $banner = AnnouncementBanner::query()->create([
            'title' => 'Info Uji',
            'content_type' => 'text',
            'message' => 'Pesan uji.',
            'tone' => 'info',
            'is_active' => true,
            'created_by' => $superAdmin->id,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/announcements/index')
                ->has('banners', 1)
                ->has('roles'));

        foreach ([
            RoleName::Operator,
            RoleName::ProjectLeaderOperasi,
            RoleName::KoordinatorOperasi,
            RoleName::TeamLeaderOperasi,
            RoleName::ManagerUl,
        ] as $role) {
            $scope = $role === RoleName::ManagerUl ? $serviceUnit : $unit;
            $user = $this->userWithRole($role, $scope);

            $this->actingAs($user)->get(route('admin.announcements.index'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.announcements.store'), [
                'title' => 'Coba',
                'content_type' => 'text',
                'message' => 'Test',
                'tone' => 'info',
            ])->assertForbidden();
            $this->actingAs($user)->put(route('admin.announcements.update', $banner), [
                'title' => 'Edit',
                'content_type' => 'text',
                'message' => 'Test',
                'tone' => 'info',
            ])->assertForbidden();
            $this->actingAs($user)->patch(route('admin.announcements.toggle', $banner))->assertForbidden();
            $this->actingAs($user)->delete(route('admin.announcements.destroy', $banner))->assertForbidden();
        }

        // Impersonation also blocks Super Admin banner management while acting as another user.
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $this->actingAs($superAdmin)
            ->post(route('admin.impersonation.start', $operator), ['password' => 'rahasia-admin'])
            ->assertRedirect();

        $this->get(route('admin.announcements.index'))->assertForbidden();
        $this->post(route('impersonation.stop'))->assertRedirect();
        $this->get(route('admin.announcements.index'))->assertOk();
    }

    public function test_super_admin_can_create_text_image_and_combined_banners_with_validation(): void
    {
        Storage::fake('local');
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        // Validation: text requires message, image requires file.
        $this->actingAs($superAdmin)
            ->post(route('admin.announcements.store'), [
                'title' => 'Tanpa Pesan',
                'content_type' => 'text',
                'tone' => 'info',
            ])
            ->assertSessionHasErrors(['message']);

        $this->actingAs($superAdmin)
            ->post(route('admin.announcements.store'), [
                'title' => 'Tanpa Gambar',
                'content_type' => 'image',
                'tone' => 'warning',
            ])
            ->assertSessionHasErrors(['image']);

        // Create text-only banner.
        $this->actingAs($superAdmin)
            ->post(route('admin.announcements.store'), [
                'title' => 'Briefing Pagi',
                'content_type' => 'text',
                'message' => 'Pastikan APD lengkap sebelum masuk area mesin.',
                'tone' => 'warning',
                'target_roles' => [RoleName::Operator->value],
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.announcements.index'));

        // Create combined image + text banner.
        $firstImage = UploadedFile::fake()->image('spanduk-1.png', 1200, 600);
        $this->actingAs($superAdmin)
            ->post(route('admin.announcements.store'), [
                'title' => 'Jadwal Pemeliharaan Bulanan',
                'content_type' => 'both',
                'message' => 'Silakan cek jadwal mesin di masing-masing unit.',
                'image' => $firstImage,
                'tone' => 'info',
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.announcements.index'));

        $combined = AnnouncementBanner::query()->where('title', 'Jadwal Pemeliharaan Bulanan')->firstOrFail();
        $oldImagePath = $combined->image_path;
        $this->assertNotNull($oldImagePath);
        Storage::disk('local')->assertExists($oldImagePath);

        // Update with replacement image deletes the previous file.
        $newImage = UploadedFile::fake()->image('spanduk-2.png', 900, 900);
        $this->actingAs($superAdmin)
            ->post(route('admin.announcements.update', $combined), [
                '_method' => 'PUT',
                'title' => 'Jadwal Pemeliharaan Revisi',
                'content_type' => 'image',
                'image' => $newImage,
                'tone' => 'danger',
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.announcements.index'));

        $combined->refresh();
        $this->assertSame('image', $combined->content_type);
        $this->assertNull($combined->message);
        $this->assertNotSame($oldImagePath, $combined->image_path);
        Storage::disk('local')->assertMissing($oldImagePath);
        Storage::disk('local')->assertExists((string) $combined->image_path);

        // Toggle active status.
        $this->actingAs($superAdmin)
            ->patch(route('admin.announcements.toggle', $combined))
            ->assertRedirect(route('admin.announcements.index'));
        $this->assertFalse($combined->fresh()->is_active);

        // Delete removes DB record and stored file.
        $pathToDelete = (string) $combined->image_path;
        $this->actingAs($superAdmin)
            ->delete(route('admin.announcements.destroy', $combined))
            ->assertRedirect(route('admin.announcements.index'));

        $this->assertDatabaseMissing('announcement_banners', ['id' => $combined->id]);
        Storage::disk('local')->assertMissing($pathToDelete);
    }

    public function test_banner_visibility_respects_target_roles_schedule_and_active_flag(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', 'Asia/Makassar'));

        $serviceUnit = ServiceUnit::factory()->create();
        $unit = Unit::factory()->create(['service_unit_id' => $serviceUnit->id]);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $managerUl = $this->userWithRole(RoleName::ManagerUl, $serviceUnit);

        $imagePath = UploadedFile::fake()->image('operator-info.png', 800, 500)->store('announcement-banners', 'local');

        $operatorBanner = AnnouncementBanner::query()->create([
            'title' => 'Khusus Operator',
            'content_type' => 'both',
            'message' => 'Pengumuman khusus regu shift operator.',
            'image_path' => $imagePath,
            'tone' => 'info',
            'target_roles' => [RoleName::Operator->value],
            'is_active' => true,
            'sort_order' => 1,
            'created_by' => $superAdmin->id,
        ]);

        $globalBanner = AnnouncementBanner::query()->create([
            'title' => 'Untuk Semua Role',
            'content_type' => 'text',
            'message' => 'Pembaruan sistem selesai diterapkan.',
            'tone' => 'success',
            'target_roles' => null,
            'is_active' => true,
            'sort_order' => 2,
            'created_by' => $superAdmin->id,
        ]);

        // Inactive and future/expired banners should stay hidden.
        AnnouncementBanner::query()->create([
            'title' => 'Nonaktif',
            'content_type' => 'text',
            'message' => 'Tidak boleh tampil.',
            'tone' => 'info',
            'is_active' => false,
        ]);

        AnnouncementBanner::query()->create([
            'title' => 'Belum Mulai',
            'content_type' => 'text',
            'message' => 'Besok baru tayang.',
            'tone' => 'info',
            'starts_at' => now()->addDay(),
            'is_active' => true,
        ]);

        // Operator gets both Operator-specific and All-role banners.
        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('announcements', 2)
                ->where('announcements.0.id', $operatorBanner->id)
                ->where('announcements.1.id', $globalBanner->id));

        // Koordinator Operasi gets only the All-role banner.
        $this->actingAs($koordinator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('announcements', 1)
                ->where('announcements.0.id', $globalBanner->id));

        // Portal Manager UL also receives the All-role banner.
        $this->actingAs($managerUl)
            ->get(route('portal.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('announcements', 1)
                ->where('announcements.0.id', $globalBanner->id));

        // Image route: accessible to targeted Operator & Super Admin, forbidden for untargeted Koordinator.
        $this->actingAs($operator)->get(route('announcements.image', $operatorBanner))->assertOk();
        $this->actingAs($superAdmin)->get(route('announcements.image', $operatorBanner))->assertOk();
        $this->actingAs($koordinator)->get(route('announcements.image', $operatorBanner))->assertForbidden();

        Carbon::setTestNow();
    }

    public function test_dismissing_banner_hides_it_for_session_and_reappears_on_update_or_fresh_login(): void
    {
        $unit = Unit::factory()->create();
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $operator->forceFill(['password' => Hash::make('secret123')])->save();

        $banner = AnnouncementBanner::query()->create([
            'title' => 'Pengumuman Login',
            'content_type' => 'text',
            'message' => 'Mohon periksa logsheet.',
            'tone' => 'warning',
            'target_roles' => [RoleName::Operator->value],
            'is_active' => true,
            'created_by' => $superAdmin->id,
        ]);

        // 1. After login, banner appears.
        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('announcements', 1)
                ->where('announcements.0.token', $banner->dismissToken()));

        // 2. User closes modal -> dismissed for current session.
        $this->actingAs($operator)
            ->postJson(route('announcements.dismiss'), ['tokens' => [$banner->dismissToken()]])
            ->assertOk()
            ->assertJsonPath('dismissed', true);

        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('announcements', 0));

        // 3. Updating banner content changes its token so it reappears even in the same session.
        $this->actingAs($superAdmin)
            ->put(route('admin.announcements.update', $banner), [
                'title' => 'Pengumuman Login (Revisi)',
                'content_type' => 'text',
                'message' => 'Mohon periksa logsheet dan mutasi.',
                'tone' => 'danger',
                'target_roles' => [RoleName::Operator->value],
                'is_active' => true,
            ])
            ->assertRedirect();

        // Simulate timestamp advance for SQLite 1-second resolution stability.
        $banner->forceFill(['updated_at' => now()->addSeconds(5)])->saveQuietly();

        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('announcements', 1)
                ->where('announcements.0.title', 'Pengumuman Login (Revisi)'));

        // 4. Dismiss, flush session (fresh login), and verify banner appears again.
        $this->actingAs($operator)
            ->postJson(route('announcements.dismiss'), ['tokens' => [$banner->fresh()->dismissToken()]])
            ->assertOk();

        $this->flushSession();

        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('announcements', 1));
    }
}
