<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use App\Models\Concerns\HasMonthlyLoadPlan;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jadwal Pelaksanaan Performance Test Mesin Pembangkit.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $year
 * @property int|null $no_urut
 * @property string $nama_mesin
 * @property string $section
 * @property array<string>|null $beban_50
 * @property array<string>|null $beban_75
 * @property array<string>|null $beban_100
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
    'no_urut',
    'nama_mesin',
    'section',
    'beban_50',
    'beban_75',
    'beban_100',
    'realisasi',
    'keterangan',
    'sort_order',
    'input_by',
])]
class OperasiPerformanceTestMesin extends Model
{
    use BelongsToUnit, HasFactory, HasMonthlyLoadPlan;

    protected $table = 'operasi_performance_test_mesins';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'year' => 'integer',
            'no_urut' => 'integer',
            'sort_order' => 'integer',
            'input_by' => 'integer',
        ];
    }

    /**
     * A performance test runs 50%, 75% and 100% one after another, so a month
     * may hold all three loads (user, 2026-12-28).
     */
    protected function oneLoadPerMonth(): bool
    {
        return false;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inputUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }
}
