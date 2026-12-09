<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Database\Factories\FuelFacilityCoolingWaterAnalysisFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Fuel Facility — Form Analisa Air Pendingin (Make Up / Raw Water) of one unit
 * for one month (user, 2026-12-09). `readings` is day => field => value, the
 * fields being {@see self::FIELDS} (numbers) and `keterangan` (text).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $year
 * @property int $month
 * @property array<int|string, array<string, float|string|null>>|null $readings
 * @property string|null $catatan
 * @property int|null $input_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit $unit
 * @property-read User|null $inputBy
 */
#[Fillable(['unit_id', 'year', 'month', 'readings', 'catatan', 'input_by'])]
class FuelFacilityCoolingWaterAnalysis extends Model
{
    /** @use HasFactory<FuelFacilityCoolingWaterAnalysisFactory> */
    use BelongsToUnit, HasFactory;

    /**
     * The measured fields of a day: Raw Water then Makeup, each pH, TDS (ppm),
     * Conductivity (µS/cm) and CaCO₃ (mg/l), with the highest value accepted.
     *
     * @var array<string, float>
     */
    public const FIELDS = [
        'raw_ph' => 14,
        'raw_tds' => 100000,
        'raw_conductivity' => 200000,
        'raw_caco3' => 100000,
        'makeup_ph' => 14,
        'makeup_tds' => 100000,
        'makeup_conductivity' => 200000,
        'makeup_caco3' => 100000,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'readings' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }
}
