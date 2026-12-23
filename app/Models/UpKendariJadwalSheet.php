<?php

namespace App\Models;

use App\Support\UpKendariJadwal;
use Database\Factories\UpKendariJadwalSheetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The settings of one yearly jadwal of UP Kendari: weeks per month, red weeks,
 * full-height kegiatan, document numbers and the item list
 * ({@see UpKendariJadwal::defaultSettings()}).
 *
 * @property int $id
 * @property string $jadwal
 * @property int $year
 * @property array<string, mixed> $settings
 * @property int|null $input_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['jadwal', 'year', 'settings', 'input_by'])]
class UpKendariJadwalSheet extends Model
{
    /** @use HasFactory<UpKendariJadwalSheetFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'settings' => 'array',
        ];
    }
}
