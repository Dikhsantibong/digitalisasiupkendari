<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Database\Factories\BbmTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Per-unit fuel (BBM) type master — HSD, B30, B40, MFO, etc.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $code
 * @property string $name
 * @property string|null $material_code
 * @property string|null $category
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit|null $unit
 */
#[Fillable(['unit_id', 'code', 'name', 'material_code', 'category', 'sort_order', 'is_active'])]
class BbmType extends Model
{
    /** @use HasFactory<BbmTypeFactory> */
    use BelongsToUnit, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
