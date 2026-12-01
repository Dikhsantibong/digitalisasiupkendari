<?php

namespace App\Models;

use App\Enums\EmployeePosition;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * An employee (pegawai) attached to a generating unit.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int|null $service_unit_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $nip
 * @property string|null $position
 * @property string|null $division
 * @property string|null $singleton_key
 * @property string|null $signature_path
 * @property string|null $regu
 * @property bool $is_shift_leader
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit|null $unit
 * @property-read ServiceUnit|null $serviceUnit
 * @property-read User|null $user
 */
#[Fillable([
    'unit_id',
    'service_unit_id',
    'user_id',
    'name',
    'nip',
    'position',
    'division',
    'signature_path',
    'regu',
    'is_shift_leader',
    'is_active',
])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    /** Jabatan of the field maintenance staff under the Koordinator Pemeliharaan. */
    public const POSITION_HARMES = 'Harmes';

    public const POSITION_HARLIST = 'Harlist';

    /** Asisten mekanik & elektrik under the Harmes and Harlist. */
    public const POSITION_ASME = 'ASME & Elec';

    /**
     * Whether a free-text jabatan belongs to the HAR field maintenance staff
     * (Harmes, Harlist, ASME & Elec / Asmec / Aslist).
     */
    public static function isHarFieldPosition(?string $position): bool
    {
        return in_array(strtolower(trim((string) $position)), [
            'harmes',
            'harlist',
            'harlis',
            'asme & elec',
            'asme',
            'asmec',
            'aslist',
        ], true);
    }

    /**
     * Whether a canonical or free-text jabatan belongs to a Team Leader, who
     * must stay off the absensi / Jadwal Shift roster.
     */
    public static function isTeamLeaderPosition(?string $position): bool
    {
        $trimmed = trim((string) $position);
        if ($trimmed === '') {
            return false;
        }

        if (EmployeePosition::tryFrom($trimmed)?->isTeamLeader() === true) {
            return true;
        }

        return preg_match('/^(?:team\s+leader|tl)\b/i', $trimmed) === 1;
    }

    /**
     * Whether this employee represents a Team Leader (either by jabatan or linked TL role).
     */
    public function isTeamLeader(): bool
    {
        if (self::isTeamLeaderPosition($this->position)) {
            return true;
        }

        return $this->user !== null && $this->user->isTeamLeaderAccount();
    }

    protected static function booted(): void
    {
        static::saving(function (Employee $employee): void {
            $employee->forceFill(self::signerAttributes(
                $employee->position,
                $employee->unit_id,
                $employee->service_unit_id,
                (bool) ($employee->is_active ?? true),
                $employee->division,
            ));

            if ($employee->canonicalPosition() === null) {
                $employee->division = self::fieldDivision($employee->position, $employee->regu) ?? $employee->division;
            }
        });
    }

    /**
     * The divisi of field staff outside the report-signer jabatan: shift
     * operators (any regu, Leader Shift included) belong to Operasi under the
     * Koordinator Operasi; Harmes, Harlist and ASME & Elec to Pemeliharaan under the
     * Koordinator Pemeliharaan. Null for anyone else.
     */
    public static function fieldDivision(?string $position, ?string $regu): ?string
    {
        if ($regu !== null && $regu !== '') {
            return 'operasi';
        }

        return self::isHarFieldPosition($position) ? 'pemeliharaan' : null;
    }

    /**
     * The divisi and the one-active-holder-per-unit key derived from a
     * canonical report-signer jabatan ({@see EmployeePosition}); a free-text
     * jabatan keeps its divisi and has no key.
     *
     * @return array{division: string|null, singleton_key: string|null}
     */
    public static function signerAttributes(?string $position, ?int $unitId, ?int $serviceUnitId, bool $isActive, ?string $division = null): array
    {
        $canonical = EmployeePosition::tryFrom((string) $position);

        return [
            'division' => $canonical?->division() ?? $division,
            'singleton_key' => $isActive ? $canonical?->singletonKey($unitId, $serviceUnitId) : null,
        ];
    }

    public function canonicalPosition(): ?EmployeePosition
    {
        return EmployeePosition::tryFrom((string) $this->position);
    }

    public function signatureUrl(): ?string
    {
        return $this->signature_path ? Storage::disk('public')->url($this->signature_path) : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_shift_leader' => 'boolean',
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
     * @return BelongsTo<ServiceUnit, $this>
     */
    public function serviceUnit(): BelongsTo
    {
        return $this->belongsTo(ServiceUnit::class);
    }

    /**
     * The login account of this employee — the only account allowed to sign
     * a report step assigned to this employee.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Limit the query to the employees whose unit or service unit the given user may see.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasGlobalAccess()) {
            return;
        }

        $query->where(function (Builder $q) use ($user): void {
            $q->whereIn('unit_id', $user->accessibleUnitIds())
                ->orWhereIn('service_unit_id', $user->accessibleServiceUnitIds());
        });
    }
}
