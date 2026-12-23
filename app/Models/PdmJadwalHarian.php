<?php

namespace App\Models;

use App\Casts\DayList;
use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jadwal Kegiatan Harian PdM & Matlev per unit, bulan, dan tahun.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $year
 * @property int $month
 * @property string $kategori
 * @property bool $is_category_header
 * @property string|null $no_urut
 * @property string $kegiatan
 * @property int $target
 * @property int $rencana_count
 * @property int $realisasi_count
 * @property array<int>|null $jadwal
 * @property list<int> $jadwal_off input days taken off by hand
 * @property string|null $keterangan
 * @property int $sort_order
 * @property int|null $input_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit $unit
 * @property-read User|null $inputUser
 */
#[Fillable([
    'unit_id',
    'year',
    'month',
    'kategori',
    'is_category_header',
    'no_urut',
    'kegiatan',
    'target',
    'rencana_count',
    'realisasi_count',
    'jadwal',
    'jadwal_off',
    'keterangan',
    'sort_order',
    'input_by',
])]
class PdmJadwalHarian extends Model
{
    use BelongsToUnit, HasFactory;

    protected $table = 'pdm_jadwal_harians';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'year' => 'integer',
            'month' => 'integer',
            'is_category_header' => 'boolean',
            'target' => 'integer',
            'rencana_count' => 'integer',
            'realisasi_count' => 'integer',
            'jadwal' => DayList::class,
            'jadwal_off' => DayList::class,
            'sort_order' => 'integer',
            'input_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inputUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }
}
