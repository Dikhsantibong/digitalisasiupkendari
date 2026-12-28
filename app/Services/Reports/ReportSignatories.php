<?php

namespace App\Services\Reports;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Enums\UnitTlStructure;
use App\Models\Employee;
use App\Models\ReportSignerDelegation;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * Resolves who signs a Laporan Pembangkit: the one active employee holding a
 * jabatan in the report's unit (the Manager UL in the unit's service unit),
 * looked up by its exact one-per-unit key — never by name or fuzzy match.
 * A divisi without a Koordinator is signed for by its Office ({@see standIn()}).
 *
 * Penanda tangan lintas unit: when the Super Admin delegated a jabatan of a
 * unit to another unit ({@see ReportSignerDelegation}, e.g. PLTD Poasia
 * Containerized → TL Pemeliharaan of PLTD Poasia), that unit's holder signs
 * instead. One level only: the source unit's own holder, never a chain.
 */
class ReportSignatories
{
    /** @var array<string, Employee|null> */
    private array $holders = [];

    /** @var array<string, ReportSignerDelegation>|null unit_id|position => delegation */
    private ?array $delegations = null;

    /** @var array<int, UnitTlStructure> */
    private array $structures = [];

    /** @var array<int, Unit|null> containerized unit id => the UL's unit with its own TL */
    private array $leadUnits = [];

    public function holder(Unit $unit, EmployeePosition $position): ?Employee
    {
        $position = $this->effectivePosition($unit, $position);
        $delegation = $this->delegation($unit, $position);

        return $delegation !== null
            ? $this->ownHolder($delegation->sourceUnit, $position)
            : $this->ownHolder($unit, $position);
    }

    /**
     * The jabatan that holds a TL jabatan in the unit, by its TL structure
     * ({@see UnitTlStructure}): TL Operasi/Pemeliharaan → TL Ophar in an Ophar
     * unit, every TL → Project Leader in a containerized unit. Every other
     * jabatan (and every jabatan of a Terpisah unit) is unchanged.
     */
    public function effectivePosition(Unit $unit, EmployeePosition $position): EmployeePosition
    {
        return $this->structureOf($unit)->holderPosition($position);
    }

    /**
     * Who takes an approval step in the unit. A containerized unit has no TL:
     * its TL step belongs to a TL of its UL's own unit (e.g. PLTD Poasia for
     * PLTD Poasia Containerized), not to its Project Leader, who already
     * approves the step before: the TL K3 for the K3 reports (user,
     * 2026-12-25), the TL Operasi for every other divisi (user, 2026-12-23).
     * A UL without such a unit keeps the Project Leader. Only for approvals:
     * the names on other forms stay with {@see holder()}.
     *
     * @return array{position: EmployeePosition, employee: Employee|null}
     */
    public function approver(Unit $unit, EmployeePosition $position): array
    {
        $leadUnit = $position->isTeamLeader() && $this->structureOf($unit) === UnitTlStructure::Containerized
            ? $this->leadUnit($unit)
            : null;

        if ($leadUnit === null) {
            return ['position' => $this->effectivePosition($unit, $position), 'employee' => $this->holder($unit, $position)];
        }

        $lead = $position === EmployeePosition::TeamLeaderK3 ? $position : EmployeePosition::TeamLeaderOperasi;

        return ['position' => $lead, 'employee' => $this->holder($leadUnit, $lead)];
    }

    /** The active unit of the same UL that has its own TL (structure Terpisah). */
    private function leadUnit(Unit $unit): ?Unit
    {
        return $this->leadUnits[$unit->id] ??= Unit::query()
            ->where('service_unit_id', Unit::query()->whereKey($unit->id)->value('service_unit_id') ?? 0)
            ->where('tl_structure', UnitTlStructure::Terpisah->value)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
    }

    /**
     * The unit's TL structure — read from the database when the unit was
     * loaded without that column (e.g. a select of id & name only).
     */
    public function structureOf(Unit $unit): UnitTlStructure
    {
        if (array_key_exists('tl_structure', $unit->getAttributes()) || ! $unit->exists) {
            return $unit->tlStructure();
        }

        return $this->structures[$unit->id] ??= Unit::query()->whereKey($unit->id)->first(['id', 'tl_structure'])?->tlStructure()
            ?? UnitTlStructure::Terpisah;
    }

    /**
     * The jabatan text printed on reports for a signer of the unit (e.g. "TL
     * Operasi B" where the TL Pemeliharaan is asked in an Ophar unit). Text
     * only — compare and look up with {@see effectivePosition()}.
     */
    public function positionLabel(Unit $unit, EmployeePosition $position): string
    {
        return $this->effectivePosition($unit, $position)->reportLabel();
    }

    /**
     * The delegation of a unit's jabatan to another unit, if any.
     */
    public function delegation(Unit $unit, EmployeePosition $position): ?ReportSignerDelegation
    {
        $this->delegations ??= ReportSignerDelegation::query()->with('sourceUnit')->get()
            ->keyBy(fn (ReportSignerDelegation $d): string => $d->unit_id.'|'.$d->position->value)
            ->all();

        return $this->delegations[$unit->id.'|'.$position->value] ?? null;
    }

    /**
     * The jabatan's holder registered in the unit itself (no delegation); for
     * the Koordinator of a divisi nobody holds, who stands in for them.
     */
    public function ownHolder(Unit $unit, EmployeePosition $position): ?Employee
    {
        $position = $this->effectivePosition($unit, $position);
        $key = $position->singletonKey($unit->id, $unit->service_unit_id);
        if ($key === null) {
            return null;
        }

        return $this->holders[$key] ??= $this->keyHolder($key) ?? $this->standIn($unit, $position);
    }

    private function keyHolder(string $key): ?Employee
    {
        return Employee::query()
            ->where('singleton_key', $key)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Who signs as the Koordinator of a divisi in a unit where nobody holds
     * that jabatan: its Office ({@see EmployeePosition::standIns()}), else the
     * one employee with a free-text jabatan whose account has the divisi's
     * Koordinator role in the unit. Several of them = nobody, never a guess.
     */
    private function standIn(Unit $unit, EmployeePosition $position): ?Employee
    {
        $standIns = $position->standIns();
        if ($standIns === []) {
            return null;
        }

        foreach ($standIns as $standIn) {
            $holder = $this->keyHolder((string) $standIn->singletonKey($unit->id, $unit->service_unit_id));
            if ($holder !== null) {
                return $holder;
            }
        }

        $role = RoleName::from("koordinator_{$position->division()}");
        $employees = Employee::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->whereNull('singleton_key')
            ->whereHas('user.roleAssignments', fn (Builder $assignment) => $assignment
                ->where('unit_id', $unit->id)
                ->whereHas('role', fn (Builder $query) => $query->where('name', $role->value)))
            ->limit(2)
            ->get();

        return $employees->count() === 1 ? $employees->first() : null;
    }

    /**
     * The name printed for a signer of a saved form: the employee's current
     * name when the form stores the employee id (so a renamed employee shows
     * up everywhere), else the name typed on the form, else the current holder
     * of the jabatan — never the jabatan itself or someone else's name.
     *
     * @param  array<string, mixed>  $input  the saved form (e.g. manager_ul_id, manager_ul_name)
     * @param  string  $prefix  e.g. manager_ul, tl_har, staff_har
     */
    public function nameFor(array $input, string $prefix, ?Employee $employee): string
    {
        if (! empty($input["{$prefix}_id"])) {
            return (string) ($employee?->name ?? '');
        }

        $typed = trim((string) ($input["{$prefix}_name"] ?? ''));

        return $typed !== '' && ! self::isJabatanText($typed) ? $typed : (string) ($employee?->name ?? '');
    }

    /**
     * Whether a "name" is in fact a jabatan text (e.g. "Manager UL", "Staff
     * Pemeliharaan") that earlier versions printed in place of a name.
     */
    public static function isJabatanText(string $name): bool
    {
        $jabatan = [
            ...array_map(fn (EmployeePosition $position): string => strtolower($position->value), EmployeePosition::cases()),
            strtolower(EmployeePosition::REPORT_TL_OPHAR), 'staf pemeliharaan', 'staff pemeliharaan', 'staf operasi', 'staf k3',
        ];

        return in_array(strtolower(trim($name)), $jabatan, true);
    }

    /**
     * Forget what was looked up (after the delegations or employees changed).
     */
    public function flush(): void
    {
        $this->holders = [];
        $this->delegations = null;
        $this->structures = [];
        $this->leadUnits = [];
    }

    /**
     * The employee's signature image as a data URI (dompdf cannot fetch
     * storage URLs), or null when none is uploaded.
     */
    public function signatureImage(?Employee $employee): ?string
    {
        $path = $employee?->signature_path;
        if (! $path) {
            return null;
        }
        if (str_starts_with($path, 'data:image/')) {
            return $path;
        }

        $disk = Storage::disk('public');

        return $disk->exists($path)
            ? 'data:'.($disk->mimeType($path) ?: 'image/png').';base64,'.base64_encode((string) $disk->get($path))
            : null;
    }
}
