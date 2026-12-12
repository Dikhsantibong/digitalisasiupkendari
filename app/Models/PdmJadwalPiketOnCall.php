<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jadwal Piket On Call PdM & Matlev per personil, unit, bulan, dan tahun.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $year
 * @property int $month
 * @property int|null $employee_id
 * @property string $nama
 * @property string|null $no_hp
 * @property string $kategori
 * @property int $target
 * @property array<string|int, string|int|null>|null $piket
 * @property list<int>|null $realisasi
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
    'nama',
    'no_hp',
    'kategori',
    'target',
    'piket',
    'realisasi',
    'sort_order',
    'input_by',
])]
class PdmJadwalPiketOnCall extends Model
{
    use BelongsToUnit, HasFactory;

    protected $table = 'pdm_jadwal_piket_on_calls';

    /**
     * Normalize stored day entries (either `[1, 5, 10]` or legacy `['5' => 'P']`)
     * into a sorted list of unique day numbers (1–31).
     *
     * @return list<int>
     */
    public static function normalizeDays(mixed $raw): array
    {
        if (! is_array($raw) || $raw === []) {
            return [];
        }

        $days = [];

        if (array_is_list($raw)) {
            foreach ($raw as $value) {
                $day = (int) $value;
                if ($day >= 1 && $day <= 31) {
                    $days[] = $day;
                }
            }
        } else {
            foreach ($raw as $key => $value) {
                if ($value === null || trim((string) $value) === '' || (string) $value === '0') {
                    continue;
                }

                $day = is_numeric($key) ? (int) $key : (int) $value;
                if ($day >= 1 && $day <= 31) {
                    $days[] = $day;
                }
            }
        }

        $days = array_values(array_unique($days));
        sort($days);

        return $days;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'target' => 'integer',
            'sort_order' => 'integer',
            'piket' => 'array',
            'realisasi' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inputUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }
}
