<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use App\Support\ProjectLeaderSheets;
use Database\Factories\ProjectLeaderSheetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One monthly input of the Project Leader for a unit ({@see ProjectLeaderSheets}).
 *
 * @property int $id
 * @property int $unit_id
 * @property string $sheet
 * @property int $month
 * @property int $year
 * @property list<array<string, mixed>> $rows
 * @property int|null $input_by
 */
#[Fillable(['unit_id', 'sheet', 'month', 'year', 'rows', 'input_by'])]
class ProjectLeaderSheet extends Model
{
    /** @use HasFactory<ProjectLeaderSheetFactory> */
    use BelongsToUnit, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'year' => 'integer',
            'rows' => 'array',
        ];
    }
}
