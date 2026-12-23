<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jadwal Kegiatan Pemeliharaan per unit, bulan, dan tahun — grup harian,
 * mingguan, bulanan atau non_rutin (2026-11-25).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $year
 * @property int $month
 * @property string $grup
 * @property int|null $no_urut
 * @property string $kegiatan
 * @property int $target
 * @property int $rencana_count
 * @property int $realisasi_count
 * @property array<int>|null $jadwal
 * @property array<int>|null $jadwal_off input days taken off by hand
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
    'grup',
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
class HarJadwalHarian extends Model
{
    use BelongsToUnit, HasFactory;

    protected $table = 'har_jadwal_harians';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'year' => 'integer',
            'month' => 'integer',
            'no_urut' => 'integer',
            'target' => 'integer',
            'rencana_count' => 'integer',
            'realisasi_count' => 'integer',
            'jadwal' => 'array',
            'jadwal_off' => 'array',
            'sort_order' => 'integer',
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
