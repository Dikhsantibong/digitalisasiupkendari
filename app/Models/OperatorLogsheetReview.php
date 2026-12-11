<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Daily review of a unit's Logsheet Operator (user, 2026-12-11): the
 * Koordinator Operasi reviews the day first, then the TL Operasi. It only marks
 * the sheets as reviewed — corrections still go through the logsheet itself.
 *
 * @property int $id
 * @property int $unit_id
 * @property Carbon $log_date
 * @property int|null $koordinator_user_id
 * @property string|null $koordinator_name
 * @property Carbon|null $koordinator_reviewed_at
 * @property int|null $tl_user_id
 * @property string|null $tl_name
 * @property Carbon|null $tl_reviewed_at
 */
#[Fillable([
    'unit_id', 'log_date',
    'koordinator_user_id', 'koordinator_name', 'koordinator_reviewed_at',
    'tl_user_id', 'tl_name', 'tl_reviewed_at',
])]
class OperatorLogsheetReview extends Model
{
    use BelongsToUnit;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'log_date' => 'date',
            'koordinator_reviewed_at' => 'datetime',
            'tl_reviewed_at' => 'datetime',
        ];
    }
}
