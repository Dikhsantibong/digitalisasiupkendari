<?php

namespace App\Models;

use App\Enums\LogsheetStatus;
use App\Enums\MachineStatus;
use App\Models\Concerns\BelongsToUnit;
use Database\Factories\OperatorLogsheetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One operator logsheet: a single machine's hourly readings for one day. Locked
 * from operator edits once submitted.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $engine_id
 * @property Carbon $log_date
 * @property int|null $operator_employee_id
 * @property string|null $operator_name
 * @property string|null $shift
 * @property LogsheetStatus $status
 * @property Carbon|null $submitted_at
 * @property MachineStatus|null $machine_status null = belum ditandai (OPS)
 * @property string|null $machine_status_note
 * @property array<string, string>|null $slot_statuses status mesin per jam ("HH:MM" => OPS/FO/…)
 */
#[Fillable([
    'unit_id', 'engine_id', 'log_date', 'operator_employee_id', 'operator_name',
    'shift', 'status', 'submitted_at', 'input_by', 'machine_status', 'machine_status_note', 'slot_statuses',
])]
class OperatorLogsheet extends Model
{
    use BelongsToUnit;

    /** @use HasFactory<OperatorLogsheetFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'log_date' => 'date',
            'status' => LogsheetStatus::class,
            'machine_status' => MachineStatus::class,
            'slot_statuses' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    /** The machine's status on this day; a logsheet not marked yet is OPS. */
    public function currentMachineStatus(): MachineStatus
    {
        return $this->machine_status ?? MachineStatus::Ops;
    }

    /**
     * Record the status mesin at a time ("HH:MM") and make the day's status
     * the one of the latest time recorded — the status the machine is in now.
     */
    public function recordSlotStatus(string $time, MachineStatus $status): void
    {
        $statuses = $this->slot_statuses ?? [];
        $statuses[$time] = $status->value;
        uksort($statuses, fn (string $a, string $b): int => strcmp(str_pad($a, 5, '0', STR_PAD_LEFT), str_pad($b, 5, '0', STR_PAD_LEFT)));
        $this->slot_statuses = $statuses;
        $this->machine_status = MachineStatus::from((string) end($statuses));
    }

    /**
     * @return BelongsTo<Machine, $this>
     */
    public function engine(): BelongsTo
    {
        return $this->belongsTo(Machine::class, 'engine_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }

    /**
     * @return HasMany<OperatorLogsheetReading, $this>
     */
    public function readings(): HasMany
    {
        return $this->hasMany(OperatorLogsheetReading::class, 'logsheet_id');
    }
}
