<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Laporan Pemeriksaan P0 - P5 (user 2026-12-02): the N / T results of one
 * machine on a date planned in the Jadwal P0 - P5 ({@see HarJadwalP0P5}).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $machine_id
 * @property Carbon $inspection_date
 * @property string $code
 * @property array<string, string>|null $results
 * @property string|null $mulai
 * @property string|null $selesai
 * @property string|null $catatan
 * @property int|null $inspected_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Machine $machine
 */
#[Fillable(['unit_id', 'machine_id', 'inspection_date', 'code', 'results', 'mulai', 'selesai', 'catatan', 'inspected_by'])]
class HarInspeksiP0P5 extends Model
{
    use BelongsToUnit;

    protected $table = 'har_inspeksi_p0p5s';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inspection_date' => 'date',
            'results' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Machine, $this>
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }
}
