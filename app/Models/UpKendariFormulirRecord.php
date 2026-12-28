<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUnit;
use App\Services\AccessControl;
use App\Support\UpKendariFormulir;
use Database\Factories\UpKendariFormulirRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One filled CBM/PDM measurement formulir of UP Kendari
 * ({@see UpKendariFormulir}). `unit_id` is UP Kendari itself;
 * `site_unit_id` is the pembangkit that was measured.
 *
 * @property int $id
 * @property string $formulir
 * @property int $unit_id
 * @property int $site_unit_id
 * @property Carbon $measured_at
 * @property string|null $engine
 * @property string|null $nomor_seri
 * @property string|null $titik_ambil_data
 * @property string|null $merk_tipe_oli
 * @property array<string, array<string, string>> $values row => column => value
 * @property string|null $analisa
 * @property string|null $rekomendasi
 * @property string|null $keterangan
 * @property list<string>|null $photos paths on the public disk
 * @property int|null $input_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit $unit
 * @property-read Unit $site
 * @property-read User|null $inputBy
 */
#[Fillable(['formulir', 'unit_id', 'site_unit_id', 'measured_at', 'engine', 'nomor_seri', 'titik_ambil_data', 'merk_tipe_oli', 'values', 'analisa', 'rekomendasi', 'keterangan', 'photos', 'input_by'])]
class UpKendariFormulirRecord extends Model
{
    /** @use HasFactory<UpKendariFormulirRecordFactory> */
    use BelongsToUnit, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'site_unit_id' => 'integer',
            'measured_at' => 'date',
            'values' => 'array',
            'photos' => 'array',
        ];
    }

    /**
     * Only the measurements of pembangkit whose access is open.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeOfOpenSites(Builder $query): void
    {
        app(AccessControl::class)->withoutClosedUnits($query, 'site_unit_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'site_unit_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }
}
