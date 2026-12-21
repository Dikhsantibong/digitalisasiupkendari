<?php

namespace App\Models;

use Database\Factories\BroadcastTargetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Where a broadcast goes: a WhatsApp group (Fonnte id "…@g.us") or a number,
 * with the unit whose data its message carries (null = every unit).
 *
 * @property int $id
 * @property string $name
 * @property string $type group | number
 * @property string $destination
 * @property int|null $unit_id
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit|null $unit
 */
#[Fillable(['name', 'type', 'destination', 'unit_id', 'is_active'])]
class BroadcastTarget extends Model
{
    /** @use HasFactory<BroadcastTargetFactory> */
    use HasFactory;

    public const TYPES = ['group' => 'Grup WhatsApp', 'number' => 'Nomor WhatsApp'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['unit_id' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsToMany<BroadcastSchedule, $this>
     */
    public function schedules(): BelongsToMany
    {
        return $this->belongsToMany(BroadcastSchedule::class, 'broadcast_schedule_target');
    }
}
