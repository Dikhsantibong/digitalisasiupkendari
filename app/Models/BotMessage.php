<?php

namespace App\Models;

use App\Enums\BotMessageStatus;
use App\Services\Broadcast\Bot\BotRunner;
use Database\Factories\BotMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One command sent to the bot by WhatsApp ({@see BotRunner}). inbox_key keeps a
 * chat that Fonnte delivers again from being answered twice.
 *
 * @property int $id
 * @property string $inbox_key
 * @property int|null $user_id the account of the number; null = not registered
 * @property string $sender 628…
 * @property string $text
 * @property bool $read_by_ai a free sentence that the AI turned into a command
 * @property BotMessageStatus $status
 * @property string|null $document name of the PDF that was sent
 * @property string|null $error
 * @property Carbon|null $answered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 */
#[Fillable(['inbox_key', 'user_id', 'sender', 'text', 'read_by_ai', 'status', 'document', 'error', 'answered_at'])]
class BotMessage extends Model
{
    /** @use HasFactory<BotMessageFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'read_by_ai' => 'boolean',
            'status' => BotMessageStatus::class,
            'answered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
