<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Foto eviden Patroli Keamanan (K3 Akses 1) per unit dan bulan.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $year
 * @property int $month
 * @property string $path
 * @property int $sort_order
 * @property int|null $input_by
 */
#[Fillable(['unit_id', 'year', 'month', 'path', 'sort_order', 'input_by'])]
class K3PatrolEvidence extends Model
{
    use BelongsToUnit;

    protected $table = 'k3_patrol_evidences';
}
