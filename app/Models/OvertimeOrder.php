<?php

namespace App\Models;

use App\Enums\OvertimeDayType;
use App\Enums\OvertimeOrderStatus;
use App\Models\Concerns\BelongsToUnit;
use Database\Factories\OvertimeOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A Surat Perintah Kerja Lembur (SPKL), the form lembur of the Pengajuan
 * Absensi: who works overtime on what, and the three signers
 * ({@see OvertimeOrderStep}).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $year
 * @property int $month
 * @property int $sequence
 * @property string $number e.g. 07/XI/UWW/2026
 * @property string $division
 * @property int|null $requested_by
 * @property int|null $employee_id the pegawai who made the form
 * @property OvertimeDayType $day_type
 * @property string $description
 * @property string $target
 * @property string $reason
 * @property Carbon $starts_at local (WITA) date and hour, as written on the form
 * @property Carbon $ends_at local (WITA) date and hour, as written on the form
 * @property string|null $result
 * @property OvertimeOrderStatus $status
 * @property int|null $rejected_by
 * @property Carbon|null $rejected_at
 * @property string|null $rejection_reason
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit $unit
 * @property-read Employee|null $employee
 * @property-read User|null $requester
 * @property-read User|null $rejecter
 * @property-read Collection<int, OvertimeOrderEmployee> $employees
 * @property-read Collection<int, OvertimeOrderStep> $steps
 */
#[Fillable([
    'unit_id', 'year', 'month', 'sequence', 'number', 'division', 'requested_by', 'employee_id', 'day_type', 'description',
    'target', 'reason', 'starts_at', 'ends_at', 'result', 'status', 'rejected_by', 'rejected_at', 'rejection_reason', 'completed_at',
])]
class OvertimeOrder extends Model
{
    /** @use HasFactory<OvertimeOrderFactory> */
    use BelongsToUnit, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'sequence' => 'integer',
            'day_type' => OvertimeDayType::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => OvertimeOrderStatus::class,
            'rejected_at' => 'datetime',
            'completed_at' => 'datetime',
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
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /**
     * Nama Karyawan Yang Ditugaskan, in the order of the form.
     *
     * @return HasMany<OvertimeOrderEmployee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(OvertimeOrderEmployee::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<OvertimeOrderStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(OvertimeOrderStep::class)->orderBy('sequence');
    }

    /** The first signer who has not signed yet. */
    public function currentStep(): ?OvertimeOrderStep
    {
        return $this->steps->first(fn (OvertimeOrderStep $step): bool => $step->signed_at === null);
    }

    /** Hours of overtime, with one decimal at most. */
    public function hours(): float
    {
        return round(abs($this->starts_at->diffInMinutes($this->ends_at)) / 60, 1);
    }

    /** The status with the jabatan it waits for, e.g. "Menunggu TL Operasi". */
    public function statusLabel(): string
    {
        $step = in_array($this->status, [OvertimeOrderStatus::MenungguPenugasan, OvertimeOrderStatus::MenungguPemeriksaan], true) ? $this->currentStep() : null;

        return $step === null ? $this->status->label() : 'Menunggu '.$step->position;
    }
}
