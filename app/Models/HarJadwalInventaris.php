<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jadwal Inventarisasi Tools & Material Pemeliharaan per petugas (Harmes /
 * Harlist), unit, bulan, dan tahun.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $employee_id
 * @property int $year
 * @property int $month
 * @property array<string, string|int|null>|null $rencana
 * @property array<string, string|int|null>|null $realisasi
 * @property array<string, string|int|null>|null $realisasi_cek Days the petugas checked Material & Peralatan
 * @property int|null $input_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit $unit
 * @property-read Employee $employee
 */
#[Fillable([
    'unit_id',
    'employee_id',
    'year',
    'month',
    'rencana',
    'realisasi',
    'realisasi_cek',
    'input_by',
])]
class HarJadwalInventaris extends Model
{
    use BelongsToUnit;

    protected $table = 'har_jadwal_inventaris';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'rencana' => 'array',
            'realisasi' => 'array',
            'realisasi_cek' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
