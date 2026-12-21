<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use App\Services\Jadwal\JadwalRealisasiSync;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jadwal Pelaksanaan 5S 5R Pemeliharaan per unit, bulan, dan tahun. Rencana and
 * realisasi are day maps ({day: 1}); the realisasi shown on the jadwal also takes
 * the days of Input Program 5S 5R Pemeliharaan ({@see JadwalRealisasiSync::har5s5rDays()}).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $year
 * @property int $month
 * @property int|null $employee_id
 * @property string $uraian
 * @property int $target
 * @property array<string, string|int|null>|null $rencana
 * @property array<string, string|int|null>|null $realisasi
 * @property string|null $keterangan
 * @property int $sort_order
 * @property int|null $input_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit $unit
 * @property-read Employee|null $employee
 * @property-read User|null $inputUser
 */
#[Fillable([
    'unit_id',
    'year',
    'month',
    'employee_id',
    'uraian',
    'target',
    'rencana',
    'realisasi',
    'keterangan',
    'sort_order',
    'input_by',
])]
class HarJadwal5s5r extends Model
{
    use BelongsToUnit;

    protected $table = 'har_jadwal_5s5rs';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'employee_id' => 'integer',
            'target' => 'integer',
            'sort_order' => 'integer',
            'rencana' => 'array',
            'realisasi' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inputUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }
}
