<?php

namespace App\Models;

use App\Services\Notifications\ReminderSettings;
use Database\Factories\ReminderSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What the Super Admin changed on a built-in notification; read it through
 * {@see ReminderSettings}, which knows the built-in values.
 *
 * @property int $id
 * @property string $reminder
 * @property bool $is_active
 * @property array<string, int|string>|null $values only the ones that differ from the built-in value
 * @property array<string, array{title?: string, body?: string}>|null $texts the messages with another text
 * @property array<string, bool>|null $channels the channels that are switched off (panel, bell, push)
 * @property array<string, list<int|string>>|null $audience who is left out and who gets a copy
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['reminder', 'is_active', 'values', 'texts', 'channels', 'audience', 'updated_by'])]
class ReminderSetting extends Model
{
    /** @use HasFactory<ReminderSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'values' => 'array', 'texts' => 'array', 'channels' => 'array', 'audience' => 'array'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
