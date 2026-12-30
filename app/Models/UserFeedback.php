<?php

namespace App\Models;

use App\Enums\RoleName;
use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Feedback, pertanyaan, saran, or kendala submitted by Operator, Harmes,
 * Harlist, or Koordinator roles for Super Admin follow-up (Open / Closed).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $unit_id
 * @property string|null $role_label
 * @property string $category
 * @property string $subject
 * @property string $message
 * @property string|null $attachment_path
 * @property string $status
 * @property string|null $admin_reply
 * @property int|null $replied_by
 * @property Carbon|null $replied_at
 * @property int|null $closed_by
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'unit_id',
    'role_label',
    'category',
    'subject',
    'message',
    'attachment_path',
    'status',
    'admin_reply',
    'replied_by',
    'replied_at',
    'closed_by',
    'closed_at',
])]
class UserFeedback extends Model
{
    use BelongsToUnit;

    protected $table = 'user_feedbacks';

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    /** @var array<string, string> */
    public const CATEGORIES = [
        'pertanyaan' => 'Pertanyaan',
        'saran' => 'Saran / Fitur',
        'kendala' => 'Kendala / Error',
        'lainnya' => 'Lainnya',
    ];

    /** @var list<RoleName> */
    public const ALLOWED_SUBMITTER_ROLES = [
        RoleName::Operator,
        RoleName::Harmes,
        RoleName::Harlist,
        RoleName::KoordinatorOperasi,
        RoleName::KoordinatorPemeliharaan,
        RoleName::KoordinatorK3,
        RoleName::KoordinatorLogistik,
        RoleName::KoordinatorPdm,
        RoleName::KoordinatorFuelFacility,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'replied_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public static function allowedSubmitterRoleValues(): array
    {
        return array_map(
            fn (RoleName $role): string => $role->value,
            self::ALLOWED_SUBMITTER_ROLES,
        );
    }

    public static function canSubmit(?User $user): bool
    {
        if ($user === null || $user->isReadOnly()) {
            return false;
        }

        foreach (self::ALLOWED_SUBMITTER_ROLES as $role) {
            if ($user->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function categoryOptions(): array
    {
        $options = [];
        foreach (self::CATEGORIES as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }

    public function attachmentUrl(): ?string
    {
        if ($this->attachment_path === null || $this->attachment_path === '') {
            return null;
        }

        return route('feedback.attachment', $this, absolute: false);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function replier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<UserFeedbackMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(UserFeedbackMessage::class, 'feedback_id')->orderBy('id');
    }
}
