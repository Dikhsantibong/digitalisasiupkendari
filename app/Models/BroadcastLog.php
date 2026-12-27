<?php

namespace App\Models;

use App\Enums\BroadcastStatus;
use App\Services\Broadcast\EngineCard;
use App\Services\Broadcast\EngineCardImage;
use Database\Factories\BroadcastLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message to one destination: its text as composed (kept, so the admin can
 * paste exactly the same text when the gateway fails), status, tries and what
 * the gateway answered. dedupe_key keeps a schedule from sending twice. A
 * message with a card is sent as a picture drawn from it ({@see EngineCardImage}),
 * with its text underneath.
 *
 * @phpstan-import-type Card from EngineCard
 *
 * @property int $id
 * @property string $dedupe_key
 * @property int|null $broadcast_schedule_id
 * @property int|null $broadcast_template_id
 * @property int|null $broadcast_target_id
 * @property string $target_name
 * @property string|null $unit_name the unit of a per-unit message
 * @property string $destination
 * @property Carbon $data_date
 * @property string|null $data_slot the hour of the data of a per_jam message, "14:00"
 * @property string $message
 * @property Card|null $card
 * @property BroadcastStatus $status
 * @property int $attempts
 * @property Carbon|null $next_attempt_at
 * @property string|null $driver
 * @property string|null $sent_via
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property Carbon|null $sent_at
 * @property int|null $triggered_by
 * @property int|null $handled_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BroadcastSchedule|null $schedule
 */
#[Fillable([
    'dedupe_key', 'broadcast_schedule_id', 'broadcast_template_id', 'broadcast_target_id', 'target_name', 'unit_name', 'destination',
    'data_date', 'data_slot', 'message', 'card', 'status', 'attempts', 'next_attempt_at', 'driver', 'sent_via', 'provider_message_id', 'error',
    'sent_at', 'triggered_by', 'handled_by',
])]
class BroadcastLog extends Model
{
    /** @use HasFactory<BroadcastLogFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data_date' => 'date:Y-m-d',
            'card' => 'array',
            'status' => BroadcastStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<BroadcastSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(BroadcastSchedule::class, 'broadcast_schedule_id');
    }
}
