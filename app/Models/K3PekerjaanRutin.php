<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jadwal Pekerjaan Rutin K3L & Lingkungan 11 KIT per unit, bulan, dan tahun.
 * Tiap pekerjaan punya dua baris timeline: rencana (RENC) dan realisasi (REAL).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $year
 * @property int $month
 * @property int|null $no_urut
 * @property string $uraian
 * @property array<int>|null $rencana
 * @property array<int>|null $realisasi
 * @property string|null $paraf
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
    'no_urut',
    'employee_id',
    'uraian',
    'rencana',
    'realisasi',
    'paraf',
    'sort_order',
    'input_by',
])]
class K3PekerjaanRutin extends Model
{
    use BelongsToUnit, HasFactory;

    protected $table = 'k3_pekerjaan_rutins';

    /**
     * Daftar pekerjaan default sesuai format Jadwal Pekerjaan Rutin K3L & Lingkungan 11 KIT
     * (dipakai Laporan K3 bila bulan itu belum punya data; menu jadwalnya dihapus 2026-12-05).
     *
     * @var list<string>
     */
    public const DEFAULT_URAIAN = [
        'CEK DAN BERSIHKAN OIL TRAP',
        'CEK DAN BERSIHKAN KANAL',
        'CEK TEMPAT PENIRISAN MAJUN',
        'CEK DAN BERSIHKAN SERTA PEMANASAN AKI DIRUMAH POMPA HIDRAN',
        'CEK DAN BERSIHKAN PILAR DAN PANEL PENYIMPANAN SELANG HIDRANT',
        'CEK DAN BERSIHKAN TPS LB3',
        'CEK DAN ISI ULANG KOTAK P3K',
        'PENGECEKKAN DAN PEMANTAUAN APAR',
    ];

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
            'employee_id' => 'integer',
            'rencana' => 'array',
            'realisasi' => 'array',
            'sort_order' => 'integer',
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
