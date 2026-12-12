<?php

namespace App\Models;

use App\Casts\DayList;
use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Jadwal Pelaksanaan 5S5R PdM Pembangkit per unit, bulan, dan tahun.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $year
 * @property int $month
 * @property int|null $no_urut
 * @property string $uraian
 * @property array<int>|null $rencana
 * @property array<int>|null $realisasi
 * @property int $target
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
    'no_urut',
    'employee_id',
    'uraian',
    'rencana',
    'realisasi',
    'target',
    'keterangan',
    'sort_order',
    'input_by',
])]
class PdmJadwal5s5r extends Model
{
    use BelongsToUnit, HasFactory;

    protected $table = 'pdm_jadwal_5s5rs';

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
            'rencana' => DayList::class,
            'realisasi' => DayList::class,
            'target' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Folds the old per-S rows (Ringkas/Rapi/Resik/Rawat/Rajin) of a saved month
     * into one pelaksana row (user, 2026-12-11: the 5S5R schedule is one row with
     * its RENCANA/REALISASI). Rencana/realisasi are unioned, the first PIC kept and
     * target = the largest saved target. Other rows are left as they are; nothing
     * is written until the month is saved again.
     *
     * @param  Collection<int, PdmJadwal5s5r>  $rows
     * @return Collection<int, PdmJadwal5s5r>
     */
    public static function collapseLegacyRows(Collection $rows): Collection
    {
        $isLegacy = fn (self $row): bool => preg_match('/seiri|seiton|seiso|seiketsu|shitsuke/i', (string) $row->uraian) === 1;
        $legacy = $rows->filter($isLegacy)->values();

        if ($legacy->isEmpty()) {
            return $rows->values();
        }

        $union = fn (string $field): array => $legacy
            ->flatMap(fn (self $row): array => array_map('intval', (array) ($row->{$field} ?? [])))
            ->unique()->sort()->values()->all();

        /** @var self $first */
        $first = $legacy->first();
        $merged = new self([
            'unit_id' => $first->unit_id,
            'year' => $first->year,
            'month' => $first->month,
            'no_urut' => 1,
            'employee_id' => $legacy->first(fn (self $row): bool => $row->employee_id !== null)?->employee_id,
            'uraian' => 'OFFICER PdM & Matlev',
            'rencana' => $union('rencana'),
            'realisasi' => $union('realisasi'),
            'target' => (int) $legacy->max('target'),
            'keterangan' => $legacy->pluck('keterangan')->filter()->first(),
            'sort_order' => (int) $first->sort_order,
        ]);

        $position = $rows->search(fn (self $row): bool => $row === $first);

        return $rows->take($position)->reject($isLegacy)
            ->push($merged)
            ->concat($rows->slice($position)->reject($isLegacy))
            ->values();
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
