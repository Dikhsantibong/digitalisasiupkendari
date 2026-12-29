<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityEvent;
use App\Enums\NotificationCategory;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CustomNotificationRequest;
use App\Models\CustomNotification;
use App\Models\User;
use App\Notifications\ReminderNotification;
use App\Services\ActivityLogger;
use App\Services\Notifications\CustomNotifications;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationRecipients;
use App\Services\Notifications\NotificationText;
use App\Services\Notifications\ReminderSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

/**
 * "Notifikasi buatan sendiri" of Pengaturan Notifikasi: what the Super Admin
 * writes, to whom, where and when (user, 2026-12-29). Guarded by setting.manage
 * like the page itself; the list is a prop of {@see ReminderSettingsController}.
 */
class CustomNotificationController extends Controller
{
    /** The names shown under "Lihat penerima". */
    private const NAMES_SHOWN = 300;

    public function __construct(
        private readonly CustomNotifications $notifications,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function store(CustomNotificationRequest $request): RedirectResponse
    {
        $this->authorizeSettings($request);

        $notification = new CustomNotification([...$request->attributesToSave(), 'created_by' => $request->user()->id]);
        $notification->forceFill(['runs_after' => Carbon::now()])->save();
        $this->log(ActivityEvent::Created, 'Membuat', $notification);

        return $this->done($request->boolean('send_now') && $notification->is_active ? $this->sendNow($notification) : 'Notifikasi disimpan.');
    }

    public function update(CustomNotificationRequest $request, CustomNotification $notification): RedirectResponse
    {
        $this->authorizeSettings($request);

        $notification->fill($request->attributesToSave());

        // Another time: what lies behind now does not go out any more.
        if ($notification->isDirty(CustomNotification::SCHEDULE_FIELDS)) {
            $notification->forceFill(['runs_after' => Carbon::now()]);
        }

        if ($notification->isDirty()) {
            $notification->save();
            $this->log(ActivityEvent::Updated, 'Mengubah', $notification);
        }

        return $this->done($request->boolean('send_now') && $notification->is_active ? $this->sendNow($notification) : 'Notifikasi disimpan.');
    }

    public function toggle(Request $request, CustomNotification $notification): RedirectResponse
    {
        $this->authorizeSettings($request);

        $active = ! $notification->is_active;
        $notification->forceFill(['is_active' => $active, ...($active ? ['runs_after' => Carbon::now()] : [])])->save();
        $this->log(ActivityEvent::Updated, $active ? 'Menyalakan' : 'Mematikan', $notification);

        return $this->done($active ? 'Notifikasi dinyalakan.' : 'Notifikasi dimatikan.');
    }

    public function destroy(Request $request, CustomNotification $notification): RedirectResponse
    {
        $this->authorizeSettings($request);

        $notification->delete();
        $this->log(ActivityEvent::Deleted, 'Menghapus', $notification);

        return $this->done('Notifikasi dihapus.');
    }

    public function send(Request $request, CustomNotification $notification): RedirectResponse
    {
        $this->authorizeSettings($request);

        return $this->done($this->sendNow($notification));
    }

    /** Who would get it now. */
    public function recipients(Request $request, NotificationRecipients $recipients): JsonResponse
    {
        $this->authorizeSettings($request);

        $audience = CustomNotificationRequest::cleanAudience($request->validate(CustomNotificationRequest::audienceRules())['audience']);
        $users = $recipients->matching($audience, Carbon::now());

        return response()->json([
            'count' => $users->count(),
            'people' => $users->take(self::NAMES_SHOWN)->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'unit' => $user->employee?->unit?->name,
            ])->all(),
        ]);
    }

    /**
     * "Kirim contoh ke saya": the text on the screen, saved or not, to the bell
     * and the phones of who is writing it. A built-in text gets its examples.
     */
    public function sample(Request $request): JsonResponse
    {
        $this->authorizeSettings($request);

        /** @var User $user */
        $user = $request->user();
        $key = $request->validate(['reminder' => ['nullable', 'string', Rule::in(array_keys(NotificationCatalog::all()))]])['reminder'] ?? null;

        if ($key === null) {
            $input = $request->validate(CustomNotificationRequest::textRules(), (new CustomNotificationRequest)->messages());
            $text = $this->notifications->textFor($input['title'], $input['body'], $user, Carbon::now());
            $url = CustomNotificationRequest::cleanUrl((string) ($input['url'] ?? '')) ?: null;
        } else {
            $known = ReminderSettings::knownCodes(array_keys(NotificationCatalog::codes($key)));
            $input = $request->validate([
                'title' => ['bail', 'required', 'string', 'max:'.ReminderSettings::TITLE_LIMIT, $known],
                'body' => ['bail', 'nullable', 'string', 'max:'.ReminderSettings::BODY_LIMIT, $known],
            ], (new CustomNotificationRequest)->messages());
            $values = [...array_map(fn (array $about): string => $about[1], NotificationCatalog::codes($key)), 'nama' => $user->name];
            $text = ['title' => NotificationText::render($input['title'], $values), 'body' => NotificationText::render($input['body'] ?? '', $values)];
            $url = null;
        }

        try {
            $user->notify(new ReminderNotification(NotificationCategory::Pengumuman, 'umum', $text['title'], $text['body'], $url, 'contoh:'.Str::uuid()));
        } catch (Throwable $exception) {
            // The bell copy is stored before the push.
            report($exception);
        }

        return response()->json(['phone' => $user->pushSubscriptions()->exists()]);
    }

    /** Returns what to tell the Super Admin. */
    private function sendNow(CustomNotification $notification): string
    {
        abort_unless($notification->is_active, 422, 'Nyalakan notifikasi ini dulu.');

        $this->notifications->sendNow($notification);
        $this->activityLogger->log(ActivityEvent::Updated, Str::limit("Mengirim notifikasi: {$notification->title}", 240), $notification);

        return 'Notifikasi sedang dikirim.';
    }

    private function authorizeSettings(Request $request): void
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::SettingManage), 403);
    }

    private function log(ActivityEvent $event, string $did, CustomNotification $notification): void
    {
        $this->activityLogger->log($event, Str::limit("{$did} notifikasi buatan sendiri: {$notification->title}", 240), $notification,
            Arr::only($notification->toArray(), ['title', 'body', 'url', 'audience', ...CustomNotification::SCHEDULE_FIELDS]));
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
