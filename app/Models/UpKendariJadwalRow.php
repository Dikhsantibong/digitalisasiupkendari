<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Database\Factories\UpKendariJadwalRowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The rencana & realisasi weeks of one pembangkit in a yearly jadwal of UP
 * Kendari. `unit_id` is UP Kendari itself (who owns and is reminded of the
 * plan); `site_unit_id` is the pembangkit that is visited.
 *
 * @property int $id
 * @property string $jadwal
 * @property int $year
 * @property int $unit_id
 * @property int $site_unit_id
 * @property string|null $lama_perjalanan hours from Kendari as written on the sheet ("1/4")
 * @property list<string>|null $rencana "{month}-{week}" keys
 * @property list<string>|null $realisasi "{month}-{week}" keys
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit $unit
 * @property-read Unit $site
 */
#[Fillable(['jadwal', 'year', 'unit_id', 'site_unit_id', 'lama_perjalanan', 'rencana', 'realisasi'])]
class UpKendariJadwalRow extends Model
{
    /** @use HasFactory<UpKendariJadwalRowFactory> */
    use BelongsToUnit, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'unit_id' => 'integer',
            'site_unit_id' => 'integer',
            'rencana' => 'array',
            'realisasi' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'site_unit_id');
    }
}
