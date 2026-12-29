<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Models\CustomNotification;
use App\Models\ReminderLog;
use App\Models\User;
use App\Notifications\ReminderNotification;
use App\Services\Operator\PresenceRecorder;
use App\Support\DetachedArtisan;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * The notifications the Super Admin writes himself ({@see CustomNotification}):
 * the bell and the phones at their time ({@see self::run()}, every five
 * minutes) or at once ({@see self::sendNow()}), and their panel, which counts
 * its hours by itself and needs no scheduler.
 */
class CustomNotifications
{
    /** What may stand between braces in the text: code => [meaning, example]. */
    public const CODES = [
        'nama' => ['Nama penerima', 'Budi Santoso'],
        'unit' => ['Unit penerima', 'PLTD Poasia'],
        'jabatan' => ['Jabatan penerima', 'Operator Lokal'],
        'hari' => ['Nama hari', 'Selasa'],
        'tanggal' => ['Tanggal', '29 Desember 2026'],
        'bulan' => ['Bulan dan tahun', 'Desember 2026'],
        'jam' => ['Jam', '08:00'],
    ];

    /** A slot older than this is not sent any more, e.g. after the server was down. */
    private const SEND_WITHIN_HOURS = 6;

    public function __construct(
        private readonly ReminderSender $sender,
        private readonly NotificationRecipients $recipients,
    ) {}

    /**
     * Sends what is due, and what "Kirim sekarang" left waiting. Returns how
     * many notifications went out.
     */
    public function run(CarbonInterface $now): int
    {
        $sent = 0;

        foreach ($this->stored(fn (Builder $query) => $query->where('is_active', true)) as $notification) {
            $slot = $notification->latestSlot($now, self::SEND_WITHIN_HOURS);

            if ($slot === null || $slot->format('Y-m-d H:i') === $notification->last_slot) {
                continue;
            }

            $sent += $this->sendAt($notification, $slot, "pesan:{$notification->id}:{$slot->format('Y-m-d H:i')}");
            // Written after the sending: what stopped halfway goes on next time, and nobody gets it twice (ReminderLog).
            $notification->forceFill(['last_slot' => $slot->format('Y-m-d H:i')])->save();
        }

        foreach ($this->stored(fn (Builder $query) => $query->whereNotNull('queued_at')) as $notification) {
            $sent += $this->sendQueued($notification->id);
        }

        return $sent;
    }

    /**
     * "Kirim sekarang": its panel is there at once, the bell and the phones
     * follow in a process of their own (or with the scheduler, if that fails).
     */
    public function sendNow(CustomNotification $notification): void
    {
        $now = Carbon::now()->startOfSecond();
        $notification->forceFill(['manual_at' => $now, 'queued_at' => $now])->save();

        if (config('webpush.detached')) {
            try {
                DetachedArtisan::start('notifications:send-custom', (string) $notification->id);

                return;
            } catch (Throwable $exception) {
                Log::warning('Notification process could not start; sending in the web process.', ['error' => $exception->getMessage()]);
            }
        }

        defer(fn (): int => $this->sendQueued($notification->id));
    }

    public function sendQueued(int $id): int
    {
        $notification = CustomNotification::query()->whereKey($id)->whereNotNull('queued_at')->first();

        if ($notification === null) {
            return 0;
        }

        $pressed = $notification->queued_at;
        $sent = $this->sendAt($notification, $pressed, "pesan:{$id}:manual:{$pressed->getTimestamp()}");
        // Pressed once more meanwhile: that one still waits.
        CustomNotification::query()->whereKey($id)->where('queued_at', $pressed)->update(['queued_at' => null]);

        return $sent;
    }

    /**
     * The panels an account sees now, the newest first.
     *
     * @return list<array{id: int, key: string, title: string, message: string, url: string|null, tone: string, closable: bool}>
     */
    public function panelsFor(User $user, CarbonInterface $now): array
    {
        return $this->stored(fn (Builder $query) => $query->where('is_active', true)->where('show_panel', true))
            ->toBase()
            ->map(fn (CustomNotification $notification): array => [$notification, $this->panelSince($notification, $now)])
            ->filter(fn (array $pair): bool => $pair[1] !== null && $this->recipients->includes($pair[0]->audience, $user, $pair[1]))
            ->sortByDesc(fn (array $pair): int => $pair[1]->getTimestamp())
            ->map(function (array $pair) use ($user): array {
                [$notification, $since] = $pair;
                $text = $this->textFor($notification->title, $notification->body, $user, $since);

                return [
                    'id' => $notification->id,
                    // Closed until the next time it goes out, and only for this account: a control room shares one PC.
                    'key' => "{$notification->id}:{$since->getTimestamp()}:{$user->id}",
                    'title' => $text['title'],
                    'message' => $text['body'],
                    'url' => $notification->url,
                    'tone' => $notification->tone,
                    'closable' => $notification->panel_closable,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The text as one account reads it.
     *
     * @return array{title: string, body: string}
     */
    public function textFor(string $title, string $body, User $user, CarbonInterface $at): array
    {
        $local = Carbon::instance($at)->timezone(PresenceRecorder::TIMEZONE)->locale('id');
        $values = [
            'nama' => $user->name,
            'unit' => $user->employee?->unit?->name,
            'jabatan' => $user->employee?->position,
            'hari' => $local->isoFormat('dddd'),
            'tanggal' => $local->isoFormat('D MMMM YYYY'),
            'bulan' => $local->isoFormat('MMMM YYYY'),
            'jam' => $local->format('H:i'),
        ];

        return ['title' => NotificationText::render($title, $values), 'body' => NotificationText::render($body, $values)];
    }

    /**
     * @return array<string, mixed> one notification as the page shows it
     */
    public function present(CustomNotification $notification, CarbonInterface $now): array
    {
        $moment = fn (?CarbonInterface $at): ?string => $at?->copy()->timezone(PresenceRecorder::TIMEZONE)->locale('id')->isoFormat('ddd, D MMM YYYY HH.mm');

        return [
            ...$notification->only([
                'id', 'title', 'body', 'url', 'tone', 'send_bell', 'send_push', 'show_panel', 'panel_closable', 'panel_hours',
                'frequency', 'is_active', 'last_sent_count',
            ]),
            'audience' => [
                'all' => false, 'roles' => [], 'unit_ids' => [], 'user_ids' => [], 'except_ids' => [], 'on_duty' => false,
                ...$notification->audience,
            ],
            'times' => $notification->times ?? [],
            'days' => $notification->days ?? [],
            'dates' => $notification->dates ?? [],
            'starts_on' => $notification->starts_on?->toDateString(),
            'ends_on' => $notification->ends_on?->toDateString(),
            'next_at' => $moment($notification->nextSlot($now)),
            'last_sent_at' => $moment($notification->last_sent_at),
            'sending' => $notification->queued_at !== null,
            'created_by' => $notification->creator?->name,
        ];
    }

    /**
     * The stored ones, none while the migration has not run: every page asks
     * for the panels.
     *
     * @param  (Closure(Builder<CustomNotification>): mixed)|null  $which
     * @return Collection<int, CustomNotification>
     */
    public function stored(?Closure $which = null): Collection
    {
        try {
            return CustomNotification::query()->when($which !== null, $which)->orderBy('id')->get();
        } catch (QueryException) {
            return new Collection;
        }
    }

    /** The bell and the phones of everybody it is for; also tells the list how many got this one. */
    private function sendAt(CustomNotification $notification, CarbonInterface $at, string $key): int
    {
        $sent = 0;

        if ($notification->send_bell) {
            foreach ($this->recipients->matching($notification->audience, $at) as $user) {
                $text = $this->textFor($notification->title, $notification->body, $user, $at);
                $sent += $this->sender->deliver($user, new ReminderNotification(
                    NotificationCategory::Pengumuman, 'umum', $text['title'], $text['body'], $notification->url, $key,
                    push: $notification->send_push,
                )) ? 1 : 0;
            }
        }

        $notification->forceFill([
            'last_sent_at' => $at,
            'last_sent_count' => $notification->send_bell ? ReminderLog::query()->where('key', $key)->count() : $this->recipients->matching($notification->audience, $at)->count(),
        ])->save();

        return $sent;
    }

    /** Since when its panel is up now; null when it is not. */
    private function panelSince(CustomNotification $notification, CarbonInterface $now): ?CarbonInterface
    {
        $pressed = $notification->manual_at;
        $slot = $notification->latestSlot($now, $notification->panel_hours);

        if ($pressed === null || $pressed->greaterThan($now) || $pressed->copy()->addHours($notification->panel_hours)->lessThanOrEqualTo($now)) {
            return $slot;
        }

        return $slot !== null && $slot->greaterThan($pressed) ? $slot : $pressed;
    }
}
