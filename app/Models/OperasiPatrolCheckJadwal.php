<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use App\Services\Operasi\PatrolCheckJadwalSync;
use Database\Factories\OperasiPatrolCheckJadwalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Jadwal Patrol Check (OPERASI): satu baris per regu (A–D) per unit & bulan.
 * Satu shift melakukan satu kali patrol check: `rencana` = tanggal → kode
 * shift regu itu (P / S / M) dari Jadwal Shift, `realisasi` = tanggal yang
 * ditandai manual (input Patrol Check Mesin disinkronkan saat dibaca, lihat
 * {@see PatrolCheckJadwalSync}).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $year
 * @property int $month
 * @property string $regu
 * @property array<string, string>|null $rencana
 * @property list<int>|null $realisasi
 * @property int $sort_order
 * @property int|null $input_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['unit_id', 'year', 'month', 'regu', 'rencana', 'realisasi', 'sort_order', 'input_by'])]
class OperasiPatrolCheckJadwal extends Model
{
    /** @use HasFactory<OperasiPatrolCheckJadwalFactory> */
    use BelongsToUnit, HasFactory;

    /** Shift codes of the Jadwal Shift and their names. */
    public const SHIFT_LABELS = ['P' => 'Pagi', 'S' => 'Sore', 'M' => 'Malam'];

    /** Label used by notifications ("Patrol Check Regu A (P)"). */
    public function displayTitle(): string
    {
        return "Patrol Check Regu {$this->regu}";
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'year' => 'integer',
            'month' => 'integer',
            'rencana' => 'array',
            'realisasi' => 'array',
            'sort_order' => 'integer',
        ];
    }
}
