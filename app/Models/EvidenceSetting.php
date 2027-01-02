<?php

namespace App\Models;

use App\Enums\EvidenceInput;
use App\Services\EvidenceSettings;
use Database\Factories\EvidenceSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Whether one foto eviden is wajib, once the Super Admin changed it; read it
 * through {@see EvidenceSettings}, which knows the built-in value.
 *
 * @property int $id
 * @property string $input a value of {@see EvidenceInput}
 * @property bool $is_required
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['input', 'is_required', 'updated_by'])]
class EvidenceSetting extends Model
{
    /** @use HasFactory<EvidenceSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_required' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
