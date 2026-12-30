<?php

namespace App\Http\Controllers;

use App\Enums\ActivityEvent;
use App\Enums\NotificationCategory;
use App\Enums\RoleName;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserFeedback;
use App\Models\UserFeedbackMessage;
use App\Notifications\ReminderNotification;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Feedback & Tanggapan submission portal for Operator, Harmes, Harlist, and
 * Koordinator roles. Users see and manage only their own submissions.
 */
class FeedbackController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(UserFeedback::canSubmit($user), 403);

        $baseQuery = UserFeedback::query()->where('user_id', $user->id);

        $items = (clone $baseQuery)
            ->with(['unit:id,name', 'replier:id,name', 'closer:id,name', 'messages.user:id,name'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (UserFeedback $feedback) use ($user): array {
                $messages = $feedback->messages
                    ->map(fn (UserFeedbackMessage $msg): array => [
                        'id' => $msg->id,
                        'user_id' => $msg->user_id,
                        'sender_name' => $msg->user?->name ?? ($msg->is_admin ? 'Pengelola' : $user->name),
                        'is_admin' => $msg->is_admin,
                        'message' => $msg->message,
                        'attachment_url' => $msg->attachmentUrl(),
                        'created_at' => $msg->created_at?->toIso8601String(),
                    ])
                    ->values()
                    ->all();
                $lastMessage = $feedback->messages->last();

                return [
                    'id' => $feedback->id,
                    'category' => $feedback->category,
                    'category_label' => $feedback->categoryLabel(),
                    'subject' => $feedback->subject,
                    'message' => $feedback->message,
                    'sender_name' => $user->name,
                    'attachment_url' => $feedback->attachmentUrl(),
                    'status' => $feedback->status,
                    'admin_reply' => $feedback->admin_reply,
                    'replied_by_name' => $feedback->replier?->name,
                    'replied_at' => $feedback->replied_at?->toIso8601String(),
                    'closed_by_name' => $feedback->closer?->name,
                    'closed_at' => $feedback->closed_at?->toIso8601String(),
                    'role_label' => $feedback->role_label,
                    'unit_name' => $feedback->unit?->name,
                    'messages' => $messages,
                    'reply_count' => count($messages),
                    'last_reply_is_admin' => $lastMessage?->is_admin,
                    'last_message_at' => $lastMessage?->created_at?->toIso8601String() ?? $feedback->created_at?->toIso8601String(),
                    'created_at' => $feedback->created_at?->toIso8601String(),
                    'updated_at' => $feedback->updated_at?->toIso8601String(),
                    'can_delete' => $feedback->status === UserFeedback::STATUS_OPEN
                        && blank($feedback->admin_reply)
                        && $feedback->messages->isEmpty(),
                ];
            })
            ->values()
            ->all();

        $counts = [
            'all' => (clone $baseQuery)->count(),
            'open' => (clone $baseQuery)->where('status', UserFeedback::STATUS_OPEN)->count(),
            'closed' => (clone $baseQuery)->where('status', UserFeedback::STATUS_CLOSED)->count(),
        ];

        $unitId = $this->resolveUserUnitId($user);
        $unitName = $unitId !== null ? Unit::query()->whereKey($unitId)->value('name') : null;

        return Inertia::render('feedback/index', [
            'items' => $items,
            'counts' => $counts,
            'categories' => UserFeedback::categoryOptions(),
            'unit_name' => $unitName,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(UserFeedback::canSubmit($user), 403);

        $validated = $request->validate([
            'category' => ['required', 'string', Rule::in(array_keys(UserFeedback::CATEGORIES))],
            'subject' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:3000'],
            'attachment' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'category.required' => 'Kategori wajib dipilih.',
            'subject.required' => 'Judul tanggapan wajib diisi.',
            'message.required' => 'Isi pertanyaan, saran, atau kendala wajib diisi.',
            'attachment.image' => 'Lampiran harus berupa gambar (JPG, PNG, atau WEBP).',
            'attachment.max' => 'Ukuran foto lampiran maksimal 4 MB.',
        ]);

        $attachmentPath = $request->hasFile('attachment')
            ? $request->file('attachment')->store('user-feedbacks', 'local')
            : null;

        $unitId = $this->resolveUserUnitId($user);
        $roleLabel = $this->resolveSubmitterRoleLabel($user);

        $feedback = UserFeedback::query()->create([
            'user_id' => $user->id,
            'unit_id' => $unitId,
            'role_label' => $roleLabel,
            'category' => (string) $validated['category'],
            'subject' => trim((string) $validated['subject']),
            'message' => trim((string) $validated['message']),
            'attachment_path' => $attachmentPath,
            'status' => UserFeedback::STATUS_OPEN,
        ]);

        $this->logger->log(
            ActivityEvent::Created,
            "Mengirim feedback [{$feedback->categoryLabel()}]: {$feedback->subject}",
            $feedback,
            ['category' => $feedback->category],
            unit: $unitId,
        );

        $this->notifySuperAdmins($feedback, $user);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Feedback berhasil dikirim. Terima kasih atas masukan Anda.',
        ]);

        return back();
    }

    public function attachment(Request $request, UserFeedback $feedback): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user !== null && ($feedback->user_id === $user->id || $user->isSuperAdmin()), 403);
        abort_unless(
            $feedback->attachment_path !== null
                && $feedback->attachment_path !== ''
                && Storage::disk('local')->exists($feedback->attachment_path),
            404,
        );

        return Storage::disk('local')->response($feedback->attachment_path);
    }

    public function reply(Request $request, UserFeedback $feedback): RedirectResponse
    {
        $user = $request->user();
        abort_unless(UserFeedback::canSubmit($user) && $feedback->user_id === $user->id, 403);
        abort_unless(
            $feedback->status === UserFeedback::STATUS_OPEN,
            403,
            'Feedback yang sudah ditutup tidak dapat dibalas.',
        );

        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:3000', 'required_without:attachment'],
            'attachment' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'message.required_without' => 'Tuliskan pesan atau lampirkan foto untuk membalas.',
            'message.max' => 'Balasan maksimal 3000 karakter.',
            'attachment.image' => 'Lampiran harus berupa gambar (JPG, PNG, atau WEBP).',
            'attachment.max' => 'Ukuran foto lampiran maksimal 4 MB.',
        ]);

        $attachmentPath = $request->hasFile('attachment')
            ? $request->file('attachment')->store('user-feedbacks', 'local')
            : null;

        $reply = UserFeedbackMessage::query()->create([
            'feedback_id' => $feedback->id,
            'user_id' => $user->id,
            'is_admin' => false,
            'message' => trim((string) ($validated['message'] ?? '')),
            'attachment_path' => $attachmentPath,
        ]);

        $feedback->touch();

        $this->logger->log(
            ActivityEvent::Updated,
            "Membalas feedback \"{$feedback->subject}\"",
            $feedback,
            ['reply_id' => $reply->id],
            unit: $feedback->unit_id,
        );

        $this->notifySuperAdminsReply($feedback, $reply, $user);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Balasan berhasil dikirim.',
        ]);

        return back();
    }

    public function replyAttachment(Request $request, UserFeedback $feedback, UserFeedbackMessage $reply): StreamedResponse
    {
        abort_unless($reply->feedback_id === $feedback->id, 404);

        $user = $request->user();
        abort_unless($user !== null && ($feedback->user_id === $user->id || $user->isSuperAdmin()), 403);
        abort_unless(
            $reply->attachment_path !== null
                && $reply->attachment_path !== ''
                && Storage::disk('local')->exists($reply->attachment_path),
            404,
        );

        return Storage::disk('local')->response($reply->attachment_path);
    }

    public function destroy(Request $request, UserFeedback $feedback): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $feedback->user_id === $user->id, 403);
        abort_unless(
            $feedback->status === UserFeedback::STATUS_OPEN
                && blank($feedback->admin_reply)
                && $feedback->messages()->doesntExist(),
            403,
            'Feedback yang sudah ditanggapi atau ditutup tidak dapat dihapus.',
        );

        $subject = $feedback->subject;
        $unitId = $feedback->unit_id;
        $paths = array_filter([
            $feedback->attachment_path,
            ...$feedback->messages()->whereNotNull('attachment_path')->pluck('attachment_path')->all(),
        ]);

        $feedback->delete();

        foreach ($paths as $path) {
            if ($path !== '' && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }
        }

        $this->logger->log(
            ActivityEvent::Deleted,
            "Menghapus feedback miliknya: {$subject}",
            null,
            ['feedback_id' => $feedback->id],
            unit: $unitId,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Feedback berhasil dihapus.',
        ]);

        return back();
    }

    private function resolveUserUnitId(User $user): ?int
    {
        $employeeUnitId = $user->employee?->unit_id;
        if ($employeeUnitId !== null) {
            return (int) $employeeUnitId;
        }

        $unitIds = $user->accessibleUnitIds();

        return $unitIds[0] ?? null;
    }

    private function resolveSubmitterRoleLabel(User $user): ?string
    {
        $allowed = UserFeedback::allowedSubmitterRoleValues();
        $labels = $user->roles()
            ->whereIn('roles.name', $allowed)
            ->get(['roles.display_name'])
            ->pluck('display_name')
            ->unique()
            ->values()
            ->all();

        if ($labels === []) {
            $labels = $user->roles()
                ->get(['roles.display_name'])
                ->pluck('display_name')
                ->unique()
                ->values()
                ->all();
        }

        return $labels === [] ? null : Str::limit(implode(', ', $labels), 120, '');
    }

    private function notifySuperAdmins(UserFeedback $feedback, User $submitter): void
    {
        try {
            $admins = User::query()
                ->where('is_active', true)
                ->whereHas('roles', fn ($query) => $query->where('name', RoleName::SuperAdmin->value))
                ->get();

            if ($admins->isEmpty()) {
                return;
            }

            $body = "{$submitter->name} mengirim {$feedback->categoryLabel()}: \"{$feedback->subject}\".";
            $url = route('admin.feedback.index', absolute: false);
            $notification = new ReminderNotification(
                NotificationCategory::Kejadian,
                'umum',
                'Feedback Baru Masuk',
                $body,
                $url,
                "feedback-new-{$feedback->id}",
            );

            foreach ($admins as $admin) {
                $admin->notify($notification);
            }
        } catch (Throwable) {
            // Do not block feedback submission if notification/push delivery fails.
        }
    }

    private function notifySuperAdminsReply(UserFeedback $feedback, UserFeedbackMessage $reply, User $sender): void
    {
        try {
            $admins = User::query()
                ->where('is_active', true)
                ->whereHas('roles', fn ($query) => $query->where('name', RoleName::SuperAdmin->value))
                ->get();

            if ($admins->isEmpty()) {
                return;
            }

            $body = "{$sender->name} membalas feedback \"{$feedback->subject}\".";
            $url = route('admin.feedback.index', absolute: false);
            $notification = new ReminderNotification(
                NotificationCategory::Kejadian,
                'umum',
                'Balasan Feedback Masuk',
                $body,
                $url,
                "feedback-reply-{$reply->id}",
            );

            foreach ($admins as $admin) {
                $admin->notify($notification);
            }
        } catch (Throwable) {
            // Do not block feedback replies if notification/push delivery fails.
        }
    }
}
