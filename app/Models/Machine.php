<?php

namespace App\Models;

use App\Enums\FuelType;
use App\Services\AccessControl;
use Database\Factories\MachineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A physical generating machine that belongs to a generating unit.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $name
 * @property string|null $merk
 * @property string|null $type
 * @property FuelType|null $fuel_type
 * @property string|null $serial_number
 * @property string|null $engine_hp
 * @property int|null $engine_rpm
 * @property int|null $tahun_pembuatan
 * @property string|null $generator_merk
 * @property string|null $generator_type
 * @property string|null $generator_serial_number
 * @property int|null $generator_volt
 * @property string|null $generator_kva
 * @property string|null $generator_cos_phi
 * @property string|null $capacity_kw Daya terpasang (kW)
 * @property int|null $tahun_operasi Tahun awal operasi (Data Pembangkit)
 * @property string|null $trafo_merk Trafo step up
 * @property string|null $trafo_tegangan Trafo step up HV/LV (kV), e.g. "20/6,3"
 * @property string|null $trafo_kapasitas_kva
 * @property string|null $sistem e.g. "SUB SISTEM KENDARI"
 * @property string|null $tegangan_jaringan TM / TR / TT
 * @property string|null $daya_mampu_gross_kw
 * @property string|null $daya_mampu_netto_kw Daya mampu netto (DMN)
 * @property string|null $daya_mampu_slo_kw Daya mampu netto in the Sertifikat Laik Operasi (DMN/SLO)
 * @property string|null $daya_mampu_pasok_kw Daya mampu pasok (DMP); null = same as DMN
 * @property string|null $status_pembangkit e.g. NO, MOH, PO, MB
 * @property Carbon|null $slo_expired_at
 * @property string $kwh_faktor_kali_produksi
 * @property string $kwh_faktor_kali_ps
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $logsheet_template_id
 * @property int|null $patrol_check_template_id
 * @property int|null $har_patrol_check_template_id Template Patrol Check Pemeliharaan (null = bawaan)
 * @property-read Unit $unit
 * @property-read LogsheetTemplate|null $logsheetTemplate
 * @property-read OperasiPatrolCheckTemplate|null $patrolCheckTemplate
 * @property-read Collection<int, LubricantType> $lubricantTypes
 */
#[Fillable([
    'unit_id',
    'logsheet_template_id',
    'patrol_check_template_id',
    'har_patrol_check_template_id',
    'name',
    'merk',
    'type',
    'fuel_type',
    'serial_number',
    'engine_hp',
    'engine_rpm',
    'tahun_pembuatan',
    'tahun_operasi',
    'generator_merk',
    'generator_type',
    'generator_serial_number',
    'generator_volt',
    'generator_kva',
    'generator_cos_phi',
    'trafo_merk',
    'trafo_tegangan',
    'trafo_kapasitas_kva',
    'sistem',
    'tegangan_jaringan',
    'capacity_kw',
    'daya_mampu_gross_kw',
    'daya_mampu_netto_kw',
    'daya_mampu_slo_kw',
    'daya_mampu_pasok_kw',
    'status_pembangkit',
    'slo_expired_at',
    'kwh_faktor_kali_produksi',
    'kwh_faktor_kali_ps',
    'is_active',
])]
class Machine extends Model
{
    /** @use HasFactory<MachineFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fuel_type' => FuelType::class,
            'kwh_faktor_kali_produksi' => 'decimal:4',
            'kwh_faktor_kali_ps' => 'decimal:4',
            'engine_rpm' => 'integer',
            'tahun_pembuatan' => 'integer',
            'tahun_operasi' => 'integer',
            'trafo_kapasitas_kva' => 'decimal:2',
            'daya_mampu_gross_kw' => 'decimal:2',
            'daya_mampu_netto_kw' => 'decimal:2',
            'daya_mampu_slo_kw' => 'decimal:3',
            'daya_mampu_pasok_kw' => 'decimal:3',
            'slo_expired_at' => 'date',
            'generator_volt' => 'integer',
            'generator_kva' => 'decimal:2',
            'generator_cos_phi' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * The logsheet form of this machine's jenis mesin (null = the default template).
     *
     * @return BelongsTo<LogsheetTemplate, $this>
     */
    public function logsheetTemplate(): BelongsTo
    {
        return $this->belongsTo(LogsheetTemplate::class);
    }

    /**
     * The Patrol Check template of this machine (null = default Cummins format).
     *
     * @return BelongsTo<OperasiPatrolCheckTemplate, $this>
     */
    public function patrolCheckTemplate(): BelongsTo
    {
        return $this->belongsTo(OperasiPatrolCheckTemplate::class, 'patrol_check_template_id');
    }

    /**
     * The lubricant types this machine uses. The operator completes this per
     * machine — the source Excel never modelled it.
     *
     * @return BelongsToMany<LubricantType, $this>
     */
    public function lubricantTypes(): BelongsToMany
    {
        return $this->belongsToMany(LubricantType::class, 'machine_lubricant_type');
    }

    /**
     * Resolve the clean brand/merk label of a machine without trailing unit
     * numbering (e.g. "MIRRLEES #1" -> "MIRRLEES", falling back to the machine
     * name when `merk` is blank).
     */
    public static function resolveMerk(?string $merk, string $name): string
    {
        $raw = trim((string) $merk);
        if ($raw !== '') {
            $cleaned = trim((string) preg_replace('/\s*#\S+.*$/', '', $raw));

            return $cleaned !== '' ? $cleaned : $raw;
        }

        $fallback = trim($name);
        $cleaned = trim((string) preg_replace('/(?:\s*#\S+.*|\s+no\.?\s*\d+.*|\s+\d+)$/i', '', $fallback));

        return $cleaned !== '' ? $cleaned : $fallback;
    }

    /**
     * Limit the query to the machines whose unit the given user may see.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasGlobalAccess()) {
            app(AccessControl::class)->withoutClosedUnits($query);

            return;
        }

        $query->whereIn('unit_id', $user->accessibleUnitIds());
    }
}
