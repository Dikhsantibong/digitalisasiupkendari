<?php

namespace App\Models;

use App\Services\Broadcast\MessageComposer;
use Database\Factories\BroadcastTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The chat format of a broadcast: text with {placeholder} values and
 * [[blok:key]] data blocks ({@see MessageComposer}).
 *
 * @property int $id
 * @property string $name
 * @property string $body
 * @property string|null $description
 * @property bool $is_active
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'body', 'description', 'is_active', 'created_by'])]
class BroadcastTemplate extends Model
{
    /** @use HasFactory<BroadcastTemplateFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * @return HasMany<BroadcastSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(BroadcastSchedule::class);
    }

    /** Whether the body carries the data block [[blok:$key]]. */
    public function hasBlock(string $key): bool
    {
        return preg_match('/\[\[\s*blok\s*:\s*'.preg_quote($key, '/').'\s*\]\]/i', $this->body) === 1;
    }
}
