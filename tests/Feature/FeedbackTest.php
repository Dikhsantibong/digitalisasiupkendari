<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\RoleScope;
use App\Models\ActivityLog;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\UserFeedback;
use App\Models\UserFeedbackMessage;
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

    public function test_two_way_chat_replies_with_attachments_and_notifications(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($operator)->post(route('feedback.store'), [
            'category' => 'kendala',
            'subject' => 'Tombol simpan macet',
            'message' => 'Saat klik simpan di logsheet tidak merespons.',
        ])->assertSessionHasNoErrors();

        $feedback = UserFeedback::query()->sole();

        // Admin replies with a photo attachment.
        $this->actingAs($admin)->post(route('admin.feedback.reply', $feedback), [
            'message' => 'Bisa kirim screenshot konsol atau bagian jam berapa?',
            'attachment' => UploadedFile::fake()->image('admin-guide.png', 150, 150),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $adminReply = UserFeedbackMessage::query()->where('feedback_id', $feedback->id)->sole();
        $this->assertTrue($adminReply->is_admin);
        $this->assertSame($admin->id, $adminReply->user_id);
        $this->assertNotNull($adminReply->attachment_path);
        Storage::disk('local')->assertExists($adminReply->attachment_path);

        $feedback->refresh();
        $this->assertSame('Bisa kirim screenshot konsol atau bagian jam berapa?', $feedback->admin_reply);
        $this->assertSame($admin->id, $feedback->replied_by);
        $this->assertNotNull($feedback->replied_at);
        $this->assertSame(1, $operator->notifications()->count());

        // Operator replies back with a screenshot.
        $this->actingAs($operator)->post(route('feedback.reply', $feedback), [
            'message' => 'Ini screenshot jam 02:00 Pak.',
            'attachment' => UploadedFile::fake()->image('operator-shot.png', 150, 150),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $userReply = UserFeedbackMessage::query()
            ->where('feedback_id', $feedback->id)
            ->where('is_admin', false)
            ->sole();
        $this->assertSame($operator->id, $userReply->user_id);
        $this->assertNotNull($userReply->attachment_path);
        Storage::disk('local')->assertExists($userReply->attachment_path);
        // Admin received 1 notification for the new feedback + 1 for the chat reply.
        $this->assertSame(2, $admin->notifications()->count());

        // Both parties can download reply attachments.
        $this->actingAs($operator)->get(route('feedback.reply.attachment', [$feedback, $adminReply]))->assertOk();
        $this->actingAs($admin)->get(route('feedback.reply.attachment', [$feedback, $userReply]))->assertOk();

        // Inertia payload carries ordered messages to both submitter and admin pages.
        $this->actingAs($operator)->get(route('feedback.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.0.reply_count', 2)
                ->where('items.0.last_reply_is_admin', false)
                ->where('items.0.can_delete', false)
                ->has('items.0.messages', 2)
                ->where('items.0.messages.0.is_admin', true)
                ->where('items.0.messages.1.is_admin', false));

        $this->actingAs($admin)->get(route('admin.feedback.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('items.data.0.reply_count', 2)
                ->where('items.data.0.last_reply_is_admin', false)
                ->has('items.data.0.messages', 2));

        // Admin sends final reply with close=true.
        $this->actingAs($admin)->post(route('admin.feedback.reply', $feedback), [
            'message' => 'Sudah diperbaiki, silakan coba kembali.',
            'close' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $feedback->refresh();
        $this->assertSame(UserFeedback::STATUS_CLOSED, $feedback->status);
        $this->assertSame($admin->id, $feedback->closed_by);
        $this->assertNotNull($feedback->closed_at);
        $this->assertSame(3, $feedback->messages()->count());
        $this->assertSame(2, $operator->notifications()->count());
    }

    public function test_chat_reply_guards_authorization_closed_threads_and_cleans_up_attachments(): void
    {
        $unit = Unit::factory()->create();
        $alice = $this->userWithRole(RoleName::Operator, $unit);
        $bob = $this->userWithRole(RoleName::Harmes, $unit);
        $admin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($alice)->post(route('feedback.store'), [
            'category' => 'pertanyaan',
            'subject' => 'Thread Alice',
            'message' => 'Pertanyaan awal.',
            'attachment' => UploadedFile::fake()->image('open.png', 100, 100),
        ])->assertSessionHasNoErrors();

        $this->actingAs($bob)->post(route('feedback.store'), [
            'category' => 'pertanyaan',
            'subject' => 'Thread Bob',
            'message' => 'Pertanyaan Bob.',
        ])->assertSessionHasNoErrors();

        $aliceFeedback = UserFeedback::query()->where('subject', 'Thread Alice')->sole();
        $bobFeedback = UserFeedback::query()->where('subject', 'Thread Bob')->sole();

        // Bob cannot reply to Alice's thread or use admin reply route.
        $this->actingAs($bob)->post(route('feedback.reply', $aliceFeedback), [
            'message' => 'Nyusup',
        ])->assertForbidden();
        $this->actingAs($alice)->post(route('admin.feedback.reply', $aliceFeedback), [
            'message' => 'Hack admin',
        ])->assertForbidden();

        // Alice replies with an attachment; Bob cannot download it; mismatched feedback/reply returns 404.
        $this->actingAs($alice)->post(route('feedback.reply', $aliceFeedback), [
            'message' => 'Lampiran tambahan.',
            'attachment' => UploadedFile::fake()->image('reply.png', 100, 100),
        ])->assertSessionHasNoErrors();

        $reply = UserFeedbackMessage::query()->where('feedback_id', $aliceFeedback->id)->sole();
        $this->actingAs($bob)->get(route('feedback.reply.attachment', [$aliceFeedback, $reply]))->assertForbidden();
        $this->actingAs($admin)->get(route('feedback.reply.attachment', [$bobFeedback, $reply]))->assertNotFound();

        // Alice cannot delete her feedback once a reply exists.
        $this->actingAs($alice)->delete(route('feedback.destroy', $aliceFeedback))->assertForbidden();

        // Close Alice's thread -> Alice cannot reply while closed.
        $this->actingAs($admin)->patch(route('admin.feedback.update', $aliceFeedback), [
            'status' => 'closed',
            'admin_reply' => 'Selesai dulu.',
        ])->assertSessionHasNoErrors();

        $this->actingAs($alice)->post(route('feedback.reply', $aliceFeedback), [
            'message' => 'Masih ada pertanyaan.',
        ])->assertForbidden();

        // Reopen -> Alice can reply again.
        $this->actingAs($admin)->patch(route('admin.feedback.update', $aliceFeedback), [
            'status' => 'open',
            'admin_reply' => 'Selesai dulu.',
        ])->assertSessionHasNoErrors();

        $this->actingAs($alice)->post(route('feedback.reply', $aliceFeedback), [
            'message' => 'Terima kasih sudah dibuka kembali.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        // Deleting feedback removes both opening and reply attachments from disk.
        $openingPath = $aliceFeedback->attachment_path;
        $replyPath = $reply->attachment_path;
        $this->actingAs($admin)->delete(route('admin.feedback.destroy', $aliceFeedback))->assertRedirect();

        $this->assertDatabaseMissing('user_feedbacks', ['id' => $aliceFeedback->id]);
        $this->assertDatabaseMissing('user_feedback_messages', ['id' => $reply->id]);
        Storage::disk('local')->assertMissing((string) $openingPath);
        Storage::disk('local')->assertMissing((string) $replyPath);
    }
}
