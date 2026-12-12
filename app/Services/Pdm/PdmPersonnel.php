<?php

namespace App\Services\Pdm;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Unit;
use App\Models\User;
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

    /**
     * Combined unit PdM personnel pulled from both active PdM employees and active
     * unit-scoped PdM user accounts (including user-only accounts without an Employee row).
     *
     * @return Collection<int, array{id: int|null, employee_id: int|null, user_id: int|null, name: string, position: string|null, phone: string}>
     */
    public static function unitMembers(Unit $unit): Collection
    {
        $rank = [
            EmployeePosition::KoordinatorPdm->value => 0,
            EmployeePosition::PicPdm->value => 1,
            EmployeePosition::OfficePdm->value => 2,
        ];

        $employees = self::forUnit($unit);
        $employees->load('user:id,name,phone,position,is_active');

        $members = [];
        $seenUserIds = [];
        $seenNames = [];

        foreach ($employees as $emp) {
            $members[] = [
                'id' => $emp->id,
                'employee_id' => $emp->id,
                'user_id' => $emp->user_id,
                'name' => $emp->name,
                'position' => $emp->position,
                'phone' => (string) ($emp->user?->phone ?? ''),
            ];

            if ($emp->user_id !== null) {
                $seenUserIds[$emp->user_id] = true;
            }
            $seenNames[mb_strtolower(trim($emp->name))] = true;
        }

        $users = User::query()
            ->where('is_active', true)
            ->whereHas('roleAssignments', fn (Builder $a) => $a
                ->where('unit_id', $unit->id)
                ->whereHas('role', fn (Builder $r) => $r->where('name', RoleName::KoordinatorPdm->value)))
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'position']);

        foreach ($users as $user) {
            $nameKey = mb_strtolower(trim($user->name));
            if (isset($seenUserIds[$user->id]) || isset($seenNames[$nameKey])) {
                continue;
            }

            $members[] = [
                'id' => null,
                'employee_id' => null,
                'user_id' => $user->id,
                'name' => $user->name,
                'position' => $user->position ?: 'PdM',
                'phone' => (string) ($user->phone ?? ''),
            ];

            $seenUserIds[$user->id] = true;
            $seenNames[$nameKey] = true;
        }

        usort($members, function (array $a, array $b) use ($rank): int {
            $rankDiff = ($rank[(string) ($a['position'] ?? '')] ?? 3) <=> ($rank[(string) ($b['position'] ?? '')] ?? 3);

            return $rankDiff !== 0 ? $rankDiff : strcasecmp($a['name'], $b['name']);
        });

        return collect($members)->values();
    }
}
