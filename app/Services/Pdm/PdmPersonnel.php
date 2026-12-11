<?php

namespace App\Services\Pdm;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The PdM personnel of a unit (user, 2026-12-11) — the names offered in the
 * PdM jadwal (Piket Patrol Check, Program 5S5R): active employees of divisi
 * PdM (Koordinator PDM, PIC PDM, Office PDM, Officer CBM, PDM & MATLEV …)
 * and the employees whose account holds the Koordinator PdM role at the
 * unit. Never the Pemeliharaan (Harmes / Harlis) staff.
 */
class PdmPersonnel
{
    /**
     * @return Collection<int, Employee> Koordinator PDM, PIC PDM, Office PDM, then the others; by name within each
     */
    public static function forUnit(Unit $unit): Collection
    {
        $rank = [
            EmployeePosition::KoordinatorPdm->value => 0,
            EmployeePosition::PicPdm->value => 1,
            EmployeePosition::OfficePdm->value => 2,
        ];

        return Employee::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q
                ->where('division', 'pdm')
                ->orWhere('position', 'like', '%pdm%')
                ->orWhereHas('user.roleAssignments', fn (Builder $a) => $a
                    ->where('unit_id', $unit->id)
                    ->whereHas('role', fn (Builder $r) => $r->where('name', RoleName::KoordinatorPdm->value))))
            ->where('position', 'not like', '%team leader%')
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'position', 'division', 'user_id', 'signature_path'])
            ->sortBy(fn (Employee $e): int => $rank[(string) $e->position] ?? 3, SORT_REGULAR)
            ->values();
    }
}
