<?php

namespace App\Models;

use Database\Factories\BroadcastScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * When a template goes out: a time (WITA, "HH:MM"), the weekdays (ISO 1 = Senin
 * … 7 = Minggu; null = every day), the day its data is read from (kemarin |
 * hari_ini) and the destinations. last_run_on = the date it last ran, so a
 * run missed at its minute still goes out later the same day, once.
 *
 * frequency "per_jam" (user, 2026-12-25) goes out every hour at the minute of
 * send_time, from its hour until until_hour (past midnight when that is
 * earlier), with the data of the last whole hour; an hour missed entirely is
 * not sent afterwards. per_unit = one message per unit (unit_ids; null = the
 * unit of the destination, or every active unit when it has none) instead of
 * one message with all of them.
 *
 * image_hours (user, 2026-12-28) = the hours of the data (0 = 24.00) at which the
 * infografis of each unit follows the text of a Laporan Data Engine per unit.
 *
 * @property int $id
 * @property string $name
 * @property int $broadcast_template_id
 * @property string $frequency harian | per_jam
 * @property string $send_time
 * @property int|null $until_hour last hour of a per_jam schedule (0–23)
 * @property list<int>|null $days
 * @property string $data_day
 * @property bool $per_unit
 * @property list<int>|null $unit_ids
 * @property list<int>|null $image_hours 0–23; null = text only
 * @property bool $is_active
 * @property Carbon|null $last_run_on
 * @property string|null $last_run_hour "Y-m-d H" (WITA) of a per_jam schedule
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BroadcastTemplate $template
 */
#[Fillable([
    'name', 'broadcast_template_id', 'frequency', 'send_time', 'until_hour', 'days', 'data_day', 'per_unit', 'unit_ids',
    'image_hours', 'is_active', 'last_run_on', 'last_run_hour',
])]
class BroadcastSchedule extends Model
{
    /** @use HasFactory<BroadcastScheduleFactory> */
    use HasFactory;

    public const HOURLY = 'per_jam';

    public const FREQUENCIES = ['harian' => 'Sekali sehari', self::HOURLY => 'Setiap jam'];

    public const DATA_DAYS = ['kemarin' => 'Data kemarin', 'hari_ini' => 'Data hari ini'];

    /** The hours the user asked the infografis for. */
    public const IMAGE_HOURS = [6, 11, 14, 18, 19];

    public const DAY_LABELS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'broadcast_template_id' => 'integer',
            'days' => 'array',
            'until_hour' => 'integer',
            'per_unit' => 'boolean',
            'unit_ids' => 'array',
            'image_hours' => 'array',
            'is_active' => 'boolean',
            'last_run_on' => 'date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<BroadcastTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(BroadcastTemplate::class, 'broadcast_template_id');
    }

    /**
     * @return BelongsToMany<BroadcastTarget, $this>
     */
    public function targets(): BelongsToMany
    {
        return $this->belongsToMany(BroadcastTarget::class, 'broadcast_schedule_target');
    }

    public function isHourly(): bool
    {
        return $this->frequency === self::HOURLY;
    }

    /**
     * Whether the infografis goes out too with the data of $slot. Kirim sekarang
     * ($manual) always brings it, so it can be seen at any hour.
     */
    public function sendsImage(?string $slot, bool $manual = false): bool
    {
        if ($slot === null || empty($this->image_hours) || ! $this->per_unit || ! $this->template?->hasBlock('data_engine')) {
            return false;
        }

        return $manual || in_array((int) substr($slot, 0, 2) % 24, array_map('intval', $this->image_hours), true);
    }

    /** Whether it should run at this moment (WITA) and has not run today — or, per jam, this hour. */
    public function isDue(Carbon $now): bool
    {
        if (! $this->is_active || (! $this->isHourly() && $this->last_run_on?->isSameDay($now))) {
            return false;
        }

        if (! empty($this->days) && ! in_array($now->dayOfWeekIso, array_map('intval', $this->days), true)) {
            return false;
        }

        return $this->isHourly() ? $this->isHourDue($now) : $now->format('H:i') >= $this->send_time;
    }

    private function isHourDue(Carbon $now): bool
    {
        [$from, $minute] = array_map('intval', explode(':', $this->send_time));
        $until = $this->until_hour ?? 23;
        $inWindow = $from <= $until
            ? $now->hour >= $from && $now->hour <= $until
            : $now->hour >= $from || $now->hour <= $until;

        return $inWindow && $now->minute >= $minute && $this->last_run_hour !== $now->format('Y-m-d H');
    }

    /** The date whose data the message carries when run on $now. */
    public function dataDate(Carbon $now): Carbon
    {
        return $this->data_day === 'hari_ini' ? $now->copy()->startOfDay() : $now->copy()->subDay()->startOfDay();
    }
}
