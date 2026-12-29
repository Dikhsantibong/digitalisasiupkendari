<?php

namespace App\Models;

use App\Services\Notifications\CustomNotifications;
use App\Services\Notifications\NotificationRecipients;
use App\Services\Operator\PresenceRecorder;
use Carbon\CarbonInterface;
use Database\Factories\CustomNotificationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A notification the Super Admin wrote himself (user, 2026-12-29): its text,
 * who gets it, where it appears and when. Sent and shown by
 * {@see CustomNotifications}; the days and hours are WITA.
 *
 * @property int $id
 * @property string $title
 * @property string $body
 * @property string|null $url a path of this application, or another site over https
 * @property string $tone info | penting | darurat, the colour of the panel
 * @property array{all?: bool, roles?: list<string>, unit_ids?: list<int>, user_ids?: list<int>, except_ids?: list<int>, on_duty?: bool} $audience read by {@see NotificationRecipients}
 * @property bool $send_bell
 * @property bool $send_push
 * @property bool $show_panel
 * @property bool $panel_closable
 * @property int $panel_hours
 * @property string $frequency
 * @property list<string>|null $times HH:MM
 * @property list<int>|null $days 1 (Senin) – 7 (Minggu)
 * @property list<int>|null $dates 1 – 31, {@see self::LAST_DATE} = the last date of the month
 * @property CarbonInterface|null $starts_on the date of a single one, else the first date
 * @property CarbonInterface|null $ends_on
 * @property bool $is_active
 * @property CarbonInterface|null $runs_after
 * @property string|null $last_slot
 * @property CarbonInterface|null $manual_at
 * @property CarbonInterface|null $queued_at
 * @property CarbonInterface|null $last_sent_at
 * @property int $last_sent_count
 * @property int|null $created_by
 */
#[Fillable([
    'title', 'body', 'url', 'tone', 'audience', 'send_bell', 'send_push', 'show_panel', 'panel_closable', 'panel_hours',
    'frequency', 'times', 'days', 'dates', 'starts_on', 'ends_on', 'is_active', 'created_by',
])]
class CustomNotification extends Model
{
    /** @use HasFactory<CustomNotificationFactory> */
    use HasFactory;

    /** Only sent by hand ("Kirim sekarang"). */
    public const MANUAL = 'manual';

    public const ONCE = 'sekali';

    public const DAILY = 'harian';

    public const WEEKLY = 'mingguan';

    public const MONTHLY = 'bulanan';

    public const FREQUENCIES = [self::MANUAL, self::ONCE, self::DAILY, self::WEEKLY, self::MONTHLY];

    public const TONES = ['info', 'penting', 'darurat'];

    /** In `dates`: the 28th, 29th, 30th or 31st, whichever the month ends on. */
    public const LAST_DATE = 0;

    /** How long a panel may stay, in hours. */
    public const PANEL_HOURS = [1, 2, 4, 8, 12, 24, 48, 72, 168];

    /** The fields that decide when it goes out. */
    public const SCHEDULE_FIELDS = ['frequency', 'times', 'days', 'dates', 'starts_on', 'ends_on', 'is_active'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience' => 'array',
            'send_bell' => 'boolean',
            'send_push' => 'boolean',
            'show_panel' => 'boolean',
            'panel_closable' => 'boolean',
            'panel_hours' => 'integer',
            'times' => 'array',
            'days' => 'array',
            'dates' => 'array',
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'is_active' => 'boolean',
            'runs_after' => 'datetime',
            'manual_at' => 'datetime',
            'queued_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'last_sent_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The newest planned moment up to now, within the hours given; null when there is none. */
    public function latestSlot(CarbonInterface $now, int $withinHours): ?Carbon
    {
        $local = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE);
        $oldest = $local->copy()->subHours($withinHours);

        for ($day = $local->copy()->startOfDay(); $day->copy()->endOfDay()->greaterThan($oldest); $day = $day->copy()->subDay()) {
            foreach (array_reverse($this->slotsOn($day)) as $slot) {
                if ($slot->lessThanOrEqualTo($local) && $slot->greaterThan($oldest) && ! $this->isPast($slot)) {
                    return $slot;
                }
            }
        }

        return null;
    }

    /** The next planned moment after now; null when it is switched off or over. */
    public function nextSlot(CarbonInterface $now): ?Carbon
    {
        if (! $this->is_active || $this->frequency === self::MANUAL) {
            return null;
        }

        $local = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE);
        $day = $local->copy()->startOfDay()->max($this->localDate($this->starts_on) ?? $local->copy()->startOfDay());

        // The same date is at most two months away: 31 January, then 31 March.
        for ($i = 0; $i <= 62; $i++, $day = $day->copy()->addDay()) {
            foreach ($this->slotsOn($day) as $slot) {
                if ($slot->greaterThan($local) && ! $this->isPast($slot)) {
                    return $slot;
                }
            }
        }

        return null;
    }

    /**
     * The planned moments of one day (WITA), earliest first.
     *
     * @return list<Carbon>
     */
    private function slotsOn(Carbon $day): array
    {
        $date = $day->toDateString();
        $planned = match ($this->frequency) {
            self::ONCE => $this->starts_on?->toDateString() === $date,
            self::DAILY => true,
            self::WEEKLY => in_array($day->dayOfWeekIso, $this->days ?? [], true),
            self::MONTHLY => in_array($day->day, $this->dates ?? [], true)
                || ($day->isLastOfMonth() && in_array(self::LAST_DATE, $this->dates ?? [], true)),
            default => false,
        };

        if (! $planned || ($this->starts_on !== null && $date < $this->starts_on->toDateString()) || ($this->ends_on !== null && $date > $this->ends_on->toDateString())) {
            return [];
        }

        $times = $this->times ?? [];
        sort($times);

        return array_map(fn (string $time): Carbon => Carbon::parse("{$date} {$time}", PresenceRecorder::TIMEZONE), $times);
    }

    /** Before the schedule was made, changed or switched on: it never went out and never will. */
    private function isPast(Carbon $slot): bool
    {
        return $this->runs_after !== null && $slot->lessThanOrEqualTo($this->runs_after);
    }

    private function localDate(?CarbonInterface $date): ?Carbon
    {
        return $date === null ? null : Carbon::parse($date->toDateString(), PresenceRecorder::TIMEZONE);
    }
}
