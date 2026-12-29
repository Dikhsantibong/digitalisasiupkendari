<?php

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Models\User;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationText;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * One reminder (schedule digest, personal duty, absen …) for one user: stored
 * for the bell / Notifikasi page and pushed to every device the user allowed
 * notifications on.
 *
 * Sent synchronously by the scheduler, so no queue worker is needed.
 */
class ReminderNotification extends Notification
{
    /**
     * @param  string  $module  operasi | har | k3 | pdm | logistik | operator
     * @param  string  $key  dedupe key, also the push `tag` so a newer copy replaces an older one on the phone
     * @param  string|null  $setting  its entry in {@see NotificationCatalog}: the switch, channels and recipients of the Super Admin apply
     * @param  int|null  $unitId  the unit it is about
     * @param  bool  $personal  written to one person: a copy (tembusan) says whom it is about
     * @param  bool  $push  also to the devices, not only the bell
     */
    public function __construct(
        public NotificationCategory $category,
        public string $module,
        public string $title,
        public string $body,
        public ?string $url,
        public string $key,
        public ?string $setting = null,
        public ?int $unitId = null,
        public bool $personal = false,
        public bool $push = true,
    ) {}

    /** The same notification with {nama} filled in, and only the link this account may open. */
    public function for(User $user, bool $mayOpen = true): self
    {
        $copy = clone $this;
        $copy->title = NotificationText::render($this->title, ['nama' => $user->name]);
        $copy->body = NotificationText::render($this->body, ['nama' => $user->name]);
        $copy->url = $mayOpen ? $this->url : null;

        return $copy;
    }

    /** What the others hear of a personal notification: whom it is about, without a link to that person's page. */
    public function asCopyAbout(User $about): self
    {
        $copy = $this->for($about, mayOpen: false);
        $copy->title = "Tembusan untuk {$about->name}: {$copy->title}";
        $copy->key = "{$this->key}:cc:{$about->id}";

        return $copy;
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return $this->push && $notifiable->pushSubscriptions()->exists()
            ? ['database', WebPushChannel::class]
            : ['database'];
    }

    public function databaseType(User $notifiable): string
    {
        return 'reminder';
    }

    /**
     * @return array{category: string, module: string, title: string, body: string, url: string|null, key: string}
     */
    public function toArray(User $notifiable): array
    {
        return [
            'category' => $this->category->value,
            'module' => $this->module,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'key' => $this->key,
        ];
    }

    public function toWebPush(User $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title)
            ->body($this->body)
            ->icon('/apple-touch-icon.png')
            ->badge('/apple-touch-icon.png')
            ->tag($this->key)
            ->lang('id')
            ->data(['url' => $this->url ?? route('notifications.index', absolute: false), 'id' => $notification->id]);
    }
}
