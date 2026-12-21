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
 * @property int $id
 * @property string $name
 * @property int $broadcast_template_id
 * @property string $send_time
 * @property list<int>|null $days
 * @property string $data_day
 * @property bool $is_active
 * @property Carbon|null $last_run_on
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BroadcastTemplate $template
 */
#[Fillable(['name', 'broadcast_template_id', 'send_time', 'days', 'data_day', 'is_active', 'last_run_on'])]
class BroadcastSchedule extends Model
{
    /** @use HasFactory<BroadcastScheduleFactory> */
    use HasFactory;

    public const DATA_DAYS = ['kemarin' => 'Data kemarin', 'hari_ini' => 'Data hari ini'];

    public const DAY_LABELS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'broadcast_template_id' => 'integer',
            'days' => 'array',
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

    /** Whether it should run at this moment (WITA) and has not run today. */
    public function isDue(Carbon $now): bool
    {
        if (! $this->is_active || $this->last_run_on?->isSameDay($now)) {
            return false;
        }

        if (! empty($this->days) && ! in_array($now->dayOfWeekIso, array_map('intval', $this->days), true)) {
            return false;
        }

        return $now->format('H:i') >= $this->send_time;
    }

    /** The date whose data the message carries when run on $now. */
    public function dataDate(Carbon $now): Carbon
    {
        return $this->data_day === 'hari_ini' ? $now->copy()->startOfDay() : $now->copy()->subDay()->startOfDay();
    }
}
