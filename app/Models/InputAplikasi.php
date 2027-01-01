<?php

namespace App\Models;

use App\Casts\DayList;
use App\Http\Controllers\BaseInputAplikasiController;
use App\Models\Concerns\BelongsToUnit;
use Carbon\CarbonImmutable;
use Database\Factories\InputAplikasiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One aplikasi of the Laporan Input Data Aplikasi of a module, unit & month
 * ({@see BaseInputAplikasiController}): the days its data was input.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $module operasi | har | pdm (Logistik keeps its own sheet, LogistikJadwalRow)
 * @property int $year
 * @property int $month
 * @property string $nama
 * @property list<int> $days
 * @property int|null $target null = every day of the month
 * @property int $sort_order
 * @property int|null $input_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['unit_id', 'module', 'year', 'month', 'nama', 'days', 'target', 'sort_order', 'input_by'])]
class InputAplikasi extends Model
{
    /** @use HasFactory<InputAplikasiFactory> */
    use BelongsToUnit, HasFactory;

    /**
     * @return Builder<InputAplikasi>
     */
    public static function period(string $module, int $unitId, int $year, int $month): Builder
    {
        return static::query()->where(['module' => $module, 'unit_id' => $unitId, 'year' => $year, 'month' => $month]);
    }

    /**
     * Target & realisasi of the whole sheet for the Resume Statistik; null when
     * nothing was saved that month.
     *
     * @return array{target: int, realisasi: int, aplikasi: int}|null
     */
    public static function totals(string $module, int $unitId, int $year, int $month): ?array
    {
        $rows = static::period($module, $unitId, $year, $month)->get(['id', 'days', 'target']);
        if ($rows->isEmpty()) {
            return null;
        }

        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        return [
            'target' => (int) $rows->sum(fn (InputAplikasi $row): int => $row->target ?? $daysInMonth),
            'realisasi' => (int) $rows->sum(fn (InputAplikasi $row): int => count($row->days)),
            'aplikasi' => $rows->count(),
        ];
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
            'days' => DayList::class,
            'target' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
