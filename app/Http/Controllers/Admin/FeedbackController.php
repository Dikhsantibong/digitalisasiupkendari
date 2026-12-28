<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityEvent;
use App\Enums\NotificationCategory;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\UserFeedback;
use App\Notifications\ReminderNotification;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Super Admin inbox for reviewing, replying to, closing, reopening, and
 * deleting user feedback (pertanyaan, saran, kendala).
 */
class FeedbackController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): Response
    {
        $this->authorizeSuperAdmin($request);

        $status = (string) $request->string('status', 'all');
        if (! in_array($status, ['all', UserFeedback::STATUS_OPEN, UserFeedback::STATUS_CLOSED], true)) {
            $status = 'all';
        }

        $category = trim((string) $request->string('category', ''));
        if ($category !== '' && ! array_key_exists($category, UserFeedback::CATEGORIES)) {
            $category = '';
        }

        $unitId = $request->integer('unit_id') ?: null;
        $search = trim((string) $request->string('search', ''));

        $query = UserFeedback::query()
            ->visibleTo($request->user())
            ->with(['user:id,name,email', 'unit:id,name', 'replier:id,name', 'closer:id,name'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->when($search !== '', function ($q) use ($search): void {
                $like = "%{$search}%";
                $q->where(function ($inner) use ($like): void {
                    $inner->where('subject', 'like', $like)
                        ->orWhere('message', 'like', $like)
                        ->orWhere('admin_reply', 'like', $like)
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', $like));
                });
            })
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [UserFeedback::STATUS_OPEN])
            ->orderByDesc('id');

        $items = $query
            ->paginate(25)
            ->withQueryString()
            ->through(fn (UserFeedback $feedback): array => [
                'id' => $feedback->id,
                'category' => $feedback->category,
                'category_label' => $feedback->categoryLabel(),
                'subject' => $feedback->subject,
                'message' => $feedback->message,
                'attachment_url' => $feedback->attachmentUrl(),
                'status' => $feedback->status,
                'admin_reply' => $feedback->admin_reply,
                'replied_by_name' => $feedback->replier?->name,
                'replied_at' => $feedback->replied_at?->toIso8601String(),
                'closed_by_name' => $feedback->closer?->name,
                'closed_at' => $feedback->closed_at?->toIso8601String(),
                'role_label' => $feedback->role_label,
                'unit_id' => $feedback->unit_id,
                'unit_name' => $feedback->unit?->name,
                'user' => $feedback->user === null ? null : [
                    'id' => $feedback->user->id,
                    'name' => $feedback->user->name,
                    'email' => $feedback->user->email,
                ],
                'created_at' => $feedback->created_at?->toIso8601String(),
                'updated_at' => $feedback->updated_at?->toIso8601String(),
            ]);

        $counts = [
            'all' => UserFeedback::query()->visibleTo($request->user())->count(),
            'open' => UserFeedback::query()->visibleTo($request->user())->where('status', UserFeedback::STATUS_OPEN)->count(),
            'closed' => UserFeedback::query()->visibleTo($request->user())->where('status', UserFeedback::STATUS_CLOSED)->count(),
        ];

        $units = Unit::query()
            ->visibleTo($request->user())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Unit $unit): array => [
                'id' => $unit->id,
                'name' => $unit->name,
            ])
            ->values()
            ->all();

        return Inertia::render('admin/feedback/index', [
            'items' => $items,
            'counts' => $counts,
            'filters' => [
                'status' => $status,
                'category' => $category,
                'unit_id' => $unitId,
                'search' => $search,
            ],
            'units' => $units,
            'categories' => UserFeedback::categoryOptions(),
        ]);
    }

    public function update(Request $request, UserFeedback $feedback): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in([UserFeedback::STATUS_OPEN, UserFeedback::STATUS_CLOSED])],
            'admin_reply' => ['nullable', 'string', 'max:3000'],
        ], [
            'status.required' => 'Status wajib dipilih.',
            'admin_reply.max' => 'Tanggapan maksimal 3000 karakter.',
        ]);

        $admin = $request->user();
        $newStatus = (string) $validated['status'];
        $rawReply = $validated['admin_reply'] ?? null;
        $newReply = $rawReply === null ? null : trim((string) $rawReply);
        if ($newReply === '') {
            $newReply = null;
        }

        $oldStatus = $feedback->status;
        $oldReply = $feedback->admin_reply;
        $replyChanged = $newReply !== null && $newReply !== $oldReply;
        $statusChanged = $newStatus !== $oldStatus;

        $updates = [
            'status' => $newStatus,
            'admin_reply' => $newReply,
        ];

        if ($replyChanged) {
            $updates['replied_by'] = $admin->id;
            $updates['replied_at'] = now();
        }

        if ($newStatus === UserFeedback::STATUS_CLOSED && $oldStatus !== UserFeedback::STATUS_CLOSED) {
            $updates['closed_by'] = $admin->id;
            $updates['closed_at'] = now();
        } elseif ($newStatus === UserFeedback::STATUS_OPEN && $oldStatus === UserFeedback::STATUS_CLOSED) {
            $updates['closed_by'] = null;
            $updates['closed_at'] = null;
        }

        $feedback->update($updates);

        $this->logger->log(
            ActivityEvent::Updated,
            "Memperbarui feedback \"{$feedback->subject}\" (status: ".strtoupper($newStatus).')',
            $feedback,
            [
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'reply_updated' => $replyChanged,
            ],
            unit: $feedback->unit_id,
        );

        if ($replyChanged || $statusChanged) {
            $this->notifySubmitter($feedback, $newStatus, $replyChanged);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Tanggapan & status feedback berhasil diperbarui.',
        ]);

        return back();
    }

    public function destroy(Request $request, UserFeedback $feedback): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $subject = $feedback->subject;
        $unitId = $feedback->unit_id;
        $path = $feedback->attachment_path;
        $id = $feedback->id;

        $feedback->delete();

        if ($path !== null && $path !== '' && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }

        $this->logger->log(
            ActivityEvent::Deleted,
            "Menghapus feedback: {$subject}",
            null,
            ['feedback_id' => $id],
            unit: $unitId,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Feedback berhasil dihapus.',
        ]);

        return back();
    }

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
    }

    private function notifySubmitter(UserFeedback $feedback, string $newStatus, bool $replyChanged): void
    {
        try {
            $submitter = $feedback->user;
            if ($submitter === null || ! $submitter->is_active) {
                return;
            }

            $title = $newStatus === UserFeedback::STATUS_CLOSED
                ? 'Feedback Ditutup (Selesai)'
                : ($replyChanged ? 'Tanggapan Baru atas Feedback Anda' : 'Status Feedback Dibuka Kembali');

            $body = $newStatus === UserFeedback::STATUS_CLOSED
                ? "Feedback \"{$feedback->subject}\" telah ditandai selesai (Closed)."
                : ($replyChanged
                    ? "Admin telah menanggapi feedback \"{$feedback->subject}\"."
                    : "Feedback \"{$feedback->subject}\" dibuka kembali (Open).");

            $submitter->notify(new ReminderNotification(
                NotificationCategory::Kejadian,
                'umum',
                $title,
                $body,
                route('feedback.index', absolute: false),
                "feedback-update-{$feedback->id}",
            ));
        } catch (Throwable) {
            // Do not fail admin updates if notification/push delivery fails.
        }
    }
}
