<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Single reply bubble inside a UserFeedback chat thread (sent either by the
 * original submitter or by a Super Admin).
 *
 * @property int $id
 * @property int $feedback_id
 * @property int|null $user_id
 * @property bool $is_admin
 * @property string $message
 * @property string|null $attachment_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read UserFeedback $feedback
 * @property-read User|null $user
 */
#[Fillable([
    'feedback_id',
    'user_id',
    'is_admin',
    'message',
    'attachment_path',
])]
class UserFeedbackMessage extends Model
{
    protected $table = 'user_feedback_messages';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
        ];
    }

    public function attachmentUrl(): ?string
    {
        if ($this->attachment_path === null || $this->attachment_path === '') {
            return null;
        }

        return route('feedback.reply.attachment', [
            'feedback' => $this->feedback_id,
            'reply' => $this->id,
        ], absolute: false);
    }

    /**
     * @return BelongsTo<UserFeedback, $this>
     */
    public function feedback(): BelongsTo
    {
        return $this->belongsTo(UserFeedback::class, 'feedback_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
