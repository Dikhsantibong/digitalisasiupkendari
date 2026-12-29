<?php

namespace App\Services\Notifications;

use App\Models\ReminderLog;
use App\Models\User;
use App\Notifications\ReminderNotification;
use Closure;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The one door every reminder goes through: it honours what the Super Admin set
 * on the notification ({@see ReminderSettings}: switch, channels, recipients and
 * tembusan), the role permission and the user's own settings, and sends each
 * reminder key at most once per user.
 */
class ReminderSender
{
    public function __construct(private readonly ReminderSettings $settings) {}

    /**
     * Send the reminder unless it is switched off for this user or they already
     * received it. Returns whether it was sent.
     */
    public function send(User $user, ReminderNotification $reminder): bool
    {
        return $this->sendToAll([$user], $reminder) > 0;
    }

    /**
     * The same notification to several people, and to whoever gets a copy of it.
     *
     * @param  iterable<User>  $users
     * @param  (Closure(User): bool)|null  $mayOpen  who gets the link; without it everybody here does, and no copy
     * @return int how many of the users received it now, without the copies
     */
    public function sendToAll(iterable $users, ReminderNotification $reminder, ?Closure $mayOpen = null): int
    {
        $setting = $reminder->setting;

        if ($setting !== null && ! $this->settings->through($setting, 'bell')) {
            return 0;
        }

        $reminder = clone $reminder;
        $reminder->push = $reminder->push && ($setting === null || $this->settings->through($setting, 'push'));
        $copies = $setting === null ? collect() : $this->settings->copies($setting, $reminder->unitId)
            ->reject(fn (User $copy): bool => $copy->hasSilenced($reminder->category));
        $sent = 0;

        foreach ($users as $user) {
            if ($setting !== null && ! $this->settings->reaches($setting, $user, $reminder->unitId)) {
                continue;
            }

            $wants = $user->wantsNotification($reminder->category);

            if ($wants && ! $this->deliver($user, $reminder->for($user, $mayOpen === null || $mayOpen($user)))) {
                continue;
            }

            $sent += $wants ? 1 : 0;

            // Who switched the kind off for themselves is still what the tembusan is about.
            foreach ($reminder->personal ? $copies->reject(fn (User $copy): bool => $copy->is($user)) : [] as $copy) {
                $this->deliver($copy, $reminder->asCopyAbout($user));
            }
        }

        foreach ($reminder->personal ? [] : $copies as $copy) {
            $this->deliver($copy, $reminder->for($copy, $mayOpen !== null && $mayOpen($copy)));
        }

        return $sent;
    }

    /** Stores and pushes it, once per user and key. Returns false when it was sent before. */
    public function deliver(User $user, ReminderNotification $reminder): bool
    {
        $claimed = ReminderLog::query()->insertOrIgnore([
            'user_id' => $user->id,
            'key' => $reminder->key,
            'created_at' => Carbon::now(),
        ]);

        if ($claimed === 0) {
            return false;
        }

        try {
            $user->notify($reminder);
        } catch (Throwable $e) {
            // The bell copy is stored first; a failing push service must not stop the other reminders.
            report($e);
        }

        return true;
    }
}
