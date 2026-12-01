<?php

namespace App\Models;

use App\Services\AccessControl;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Post-login announcement banner managed by Super Admin and targeted to specific roles.
 *
 * @property int $id
 * @property string $title
 * @property string $content_type
 * @property string|null $message
 * @property string|null $image_path
 * @property string $tone
 * @property list<string>|null $target_roles
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property bool $is_active
 * @property int $sort_order
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'title',
    'content_type',
    'message',
    'image_path',
    'tone',
    'target_roles',
    'starts_at',
    'ends_at',
    'is_active',
    'sort_order',
    'created_by',
])]
class AnnouncementBanner extends Model
{
    public const CONTENT_TYPES = ['text', 'image', 'both'];

    public const TONES = ['info', 'warning', 'danger', 'success'];

    public const SESSION_DISMISSED_KEY = 'dismissed_announcement_banners';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_roles' => 'array',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Session token encoding banner id + last update timestamp so edited banners re-display cleanly.
     */
    public function dismissToken(): string
    {
        return $this->id.':'.($this->updated_at?->timestamp ?? 0);
    }

    public function isCurrentlyScheduled(?CarbonInterface $now = null): bool
    {
        $at = $now ?? now();

        if ($this->starts_at !== null && $at->lt($this->starts_at)) {
            return false;
        }

        if ($this->ends_at !== null && $at->gt($this->ends_at)) {
            return false;
        }

        return true;
    }

    public function matchesUser(User $user, ?AccessControl $accessControl = null): bool
    {
        $targets = array_values(array_filter(
            (array) ($this->target_roles ?? []),
            static fn (mixed $role): bool => is_string($role) && $role !== '',
        ));

        if ($targets === []) {
            return true;
        }

        $control = $accessControl ?? app(AccessControl::class);

        return count(array_intersect($targets, $control->roleNames($user)->all())) > 0;
    }

    public function imageUrl(): ?string
    {
        if ($this->image_path === null || $this->image_path === '') {
            return null;
        }

        return route('announcements.image', [
            'banner' => $this->id,
            'v' => $this->updated_at?->timestamp ?? 0,
        ]);
    }

    /**
     * @return array{
     *     id: int,
     *     token: string,
     *     title: string,
     *     content_type: string,
     *     message: string|null,
     *     image_url: string|null,
     *     tone: string,
     *     starts_at: string|null,
     *     ends_at: string|null,
     * }
     */
    public function toDisplayArray(): array
    {
        return [
            'id' => $this->id,
            'token' => $this->dismissToken(),
            'title' => $this->title,
            'content_type' => $this->content_type,
            'message' => $this->message,
            'image_url' => $this->imageUrl(),
            'tone' => $this->tone,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
        ];
    }

    /**
     * Active, scheduled, undismissed banners targeted at the given user.
     *
     * @return list<array<string, mixed>>
     */
    public static function activeFor(User $user, Request $request): array
    {
        if (! Schema::hasTable('announcement_banners')) {
            return [];
        }

        $dismissed = $request->hasSession()
            ? array_values(array_filter((array) $request->session()->get(self::SESSION_DISMISSED_KEY, []), 'is_string'))
            : [];

        $now = now();
        $accessControl = app(AccessControl::class);

        return self::query()
            ->where('is_active', true)
            ->where(function ($query) use ($now): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get()
            ->reject(fn (self $banner): bool => in_array($banner->dismissToken(), $dismissed, true))
            ->filter(fn (self $banner): bool => $banner->matchesUser($user, $accessControl))
            ->map(fn (self $banner): array => $banner->toDisplayArray())
            ->values()
            ->all();
    }
}
