<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\RoleScope;
use App\Models\ActivityLog;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\UserFeedback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class FeedbackTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        Storage::fake('local');
    }

    public function test_allowed_submitter_roles_can_access_and_submit_feedback_with_attachment(): void
    {
        $unit = Unit::factory()->create();
        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $allowedRoles = [
            RoleName::Operator,
            RoleName::Harmes,
            RoleName::Harlist,
            RoleName::KoordinatorOperasi,
            RoleName::KoordinatorPemeliharaan,
            RoleName::KoordinatorK3,
            RoleName::KoordinatorLogistik,
            RoleName::KoordinatorPdm,
            RoleName::KoordinatorFuelFacility,
        ];

        foreach ($allowedRoles as $role) {
            $user = $this->userWithRole($role, $unit);

            $this->actingAs($user)
                ->get(route('feedback.index'))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->component('feedback/index'));

            $this->actingAs($user)
                ->post(route('feedback.store'), [
                    'category' => 'saran',
                    'subject' => "Saran dari {$role->value}",
                    'message' => "Mohon perbaikan tampilan untuk {$role->label()}.",
                    'attachment' => UploadedFile::fake()->image('bukti.png', 200, 200),
                ])
                ->assertSessionHasNoErrors()
                ->assertRedirect();

            $feedback = UserFeedback::query()->where('user_id', $user->id)->sole();
            $this->assertSame(UserFeedback::STATUS_OPEN, $feedback->status);
            $this->assertSame($unit->id, $feedback->unit_id);
            $this->assertNotNull($feedback->attachment_path);
            Storage::disk('local')->assertExists($feedback->attachment_path);
        }

        $this->assertSame(count($allowedRoles), UserFeedback::query()->count());
        $this->assertSame(count($allowedRoles), $admin->notifications()->count());
        $this->assertSame(
            count($allowedRoles),
            ActivityLog::query()->where('subject_type', (new UserFeedback)->getMorphClass())->count(),
        );
    }

    public function test_non_submitter_roles_cannot_access_user_or_admin_feedback(): void
    {
        $serviceUnit = ServiceUnit::factory()->create();
        $unit = Unit::factory()->create(['service_unit_id' => $serviceUnit->id]);

        foreach ([
            RoleName::TeamLeaderOperasi,
            RoleName::StafOperasi,
            RoleName::ManagerUl,
            RoleName::PegawaiUp,
        ] as $role) {
            $scope = match ($role->scope()) {
                RoleScope::Global => null,
                RoleScope::ServiceUnit => $serviceUnit,
                RoleScope::Unit => $unit,
            };
            $user = $this->userWithRole($role, $scope);

            $this->actingAs($user)->get(route('feedback.index'))->assertForbidden();
            $this->actingAs($user)->post(route('feedback.store'), [
                'category' => 'pertanyaan',
                'subject' => 'Test',
                'message' => 'Test message',
            ])->assertForbidden();
            $this->actingAs($user)->get(route('admin.feedback.index'))->assertForbidden();
        }
    }

    public function test_user_can_only_access_own_feedback_and_cannot_delete_after_reply_or_close(): void
    {
        $unit = Unit::factory()->create();
        $alice = $this->userWithRole(RoleName::Operator, $unit);
        $bob = $this->userWithRole(RoleName::Harmes, $unit);
        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($alice)->post(route('feedback.store'), [
            'category' => 'kendala',
            'subject' => 'Lampiran Alice',
            'message' => 'Ada kendala saat simpan.',
            'attachment' => UploadedFile::fake()->image('alice.png', 100, 100),
        ])->assertSessionHasNoErrors();

        $feedback = UserFeedback::query()->sole();

        // Bob cannot download Alice's attachment or delete Alice's feedback.
        $this->actingAs($bob)->get(route('feedback.attachment', $feedback))->assertForbidden();
        $this->actingAs($bob)->delete(route('feedback.destroy', $feedback))->assertForbidden();

        // Bob's index only lists Bob's own items (empty).
        $this->actingAs($bob)->get(route('feedback.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));

        // Alice and Super Admin can download the attachment.
        $this->actingAs($alice)->get(route('feedback.attachment', $feedback))->assertOk();
        $this->actingAs($admin)->get(route('feedback.attachment', $feedback))->assertOk();

        // Admin replies & closes: Alice can no longer delete it.
        $this->actingAs($admin)->patch(route('admin.feedback.update', $feedback), [
            'status' => 'closed',
            'admin_reply' => 'Sudah diperbaiki di versi terbaru.',
        ])->assertSessionHasNoErrors();

        $this->actingAs($alice)->delete(route('feedback.destroy', $feedback))->assertForbidden();

        // Another open unanswered feedback can be deleted by its owner.
        $this->actingAs($alice)->post(route('feedback.store'), [
            'category' => 'pertanyaan',
            'subject' => 'Bisa dihapus',
            'message' => 'Salah kirim.',
        ])->assertSessionHasNoErrors();

        $deletable = UserFeedback::query()->where('subject', 'Bisa dihapus')->sole();
        $this->actingAs($alice)->delete(route('feedback.destroy', $deletable))->assertRedirect();
        $this->assertDatabaseMissing('user_feedbacks', ['id' => $deletable->id]);
    }

    public function test_super_admin_manages_feedback_status_replies_filters_badge_and_blocks_others(): void
    {
        $unitA = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $unitB = Unit::factory()->create(['name' => 'PLTD Wua-Wua']);
        $operator = $this->userWithRole(RoleName::Operator, $unitA);
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unitB);
        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($operator)->post(route('feedback.store'), [
            'category' => 'kendala',
            'subject' => 'Error logsheet',
            'message' => 'Gagal menyimpan jam 01:00.',
        ])->assertSessionHasNoErrors();

        $this->actingAs($koordinator)->post(route('feedback.store'), [
            'category' => 'saran',
            'subject' => 'Tambah filter PDF',
            'message' => 'Mohon tambah filter per minggu.',
        ])->assertSessionHasNoErrors();

        $fb1 = UserFeedback::query()->where('subject', 'Error logsheet')->sole();
        $fb2 = UserFeedback::query()->where('subject', 'Tambah filter PDF')->sole();

        // Non-super-admin cannot access any admin feedback endpoint.
        foreach ([$operator, $koordinator] as $user) {
            $this->actingAs($user)->get(route('admin.feedback.index'))->assertForbidden();
            $this->actingAs($user)->patch(route('admin.feedback.update', $fb1), [
                'status' => 'closed',
                'admin_reply' => 'Hack',
            ])->assertForbidden();
            $this->actingAs($user)->delete(route('admin.feedback.destroy', $fb1))->assertForbidden();
        }

        // Badge count shows 2 open feedbacks for Super Admin.
        $this->actingAs($admin)->get(route('admin.feedback.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/feedback/index')
                ->where('auth.openFeedbacks', 2)
                ->where('counts.all', 2)
                ->where('counts.open', 2)
                ->where('counts.closed', 0)
                ->has('items.data', 2));

        // Reply & close fb1 -> badge drops to 1, submitter gets notified.
        $this->actingAs($admin)->patch(route('admin.feedback.update', $fb1), [
            'status' => 'closed',
            'admin_reply' => 'Sudah diperbaiki, silakan muat ulang.',
        ])->assertSessionHasNoErrors();

        $fb1->refresh();
        $this->assertSame(UserFeedback::STATUS_CLOSED, $fb1->status);
        $this->assertSame($admin->id, $fb1->replied_by);
        $this->assertSame($admin->id, $fb1->closed_by);
        $this->assertNotNull($fb1->replied_at);
        $this->assertNotNull($fb1->closed_at);
        $this->assertSame(1, $operator->notifications()->count());

        // Filter closed + search works.
        $this->actingAs($admin)->get(route('admin.feedback.index', ['status' => 'closed', 'search' => 'logsheet']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.openFeedbacks', 1)
                ->has('items.data', 1)
                ->where('items.data.0.id', $fb1->id));

        // Reopen fb1 -> closed_by/closed_at cleared.
        $this->actingAs($admin)->patch(route('admin.feedback.update', $fb1), [
            'status' => 'open',
            'admin_reply' => 'Dicek ulang.',
        ])->assertSessionHasNoErrors();

        $fb1->refresh();
        $this->assertSame(UserFeedback::STATUS_OPEN, $fb1->status);
        $this->assertNull($fb1->closed_by);
        $this->assertNull($fb1->closed_at);

        // Super Admin can delete fb2.
        $this->actingAs($admin)->delete(route('admin.feedback.destroy', $fb2))->assertRedirect();
        $this->assertDatabaseMissing('user_feedbacks', ['id' => $fb2->id]);
    }
}
