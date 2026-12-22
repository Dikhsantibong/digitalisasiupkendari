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
 * unit. Default rows never hold the Pemeliharaan (Harmes / Harlis) staff;
 * since 2026-12-22 they can be picked as PIC ({@see picCandidates()}).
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

    /**
     * Active Pemeliharaan staff of the unit (user, 2026-12-22): Koordinator
     * Pemeliharaan, Staf / asisten, Office, Harmes, Harlist … — never a Team
     * Leader. Only offered as a PIC choice next to the PdM personnel.
     *
     * @return Collection<int, Employee>
     */
    public static function maintenanceForUnit(Unit $unit): Collection
    {
        $rank = [
            EmployeePosition::KoordinatorPemeliharaan->value => 0,
            'Staf Pemeliharaan' => 1,
            EmployeePosition::OfficePemeliharaan->value => 2,
            'Harmes' => 4,
            'Harlist' => 5,
        ];

        return Employee::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q
                ->where('division', 'pemeliharaan')
                ->orWhereIn('position', ['Harmes', 'Harlist', 'Harlis'])
                ->orWhere('position', 'like', '%pemeliharaan%'))
            ->where('position', 'not like', '%team leader%')
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'position', 'division', 'user_id', 'signature_path'])
            ->sortBy(fn (Employee $e): int => $rank[(string) $e->position] ?? 3, SORT_REGULAR)
            ->values();
    }

    /**
     * Who may be chosen as PIC in the PdM jadwal (user, 2026-12-22): the PdM
     * personnel first, then the Pemeliharaan staff (Harlis, Harmes,
     * Koordinator, asisten). Default rows keep using {@see forUnit()}.
     *
     * @return Collection<int, Employee>
     */
    public static function picCandidates(Unit $unit): Collection
    {
        return self::forUnit($unit)
            ->concat(self::maintenanceForUnit($unit))
            ->unique('id')
            ->values();
    }

    /**
     * {@see unitMembers()} plus the Pemeliharaan staff, in the same shape —
     * the PIC choices of the Piket On Call PdM.
     *
     * @return Collection<int, array{id: int|null, employee_id: int|null, user_id: int|null, name: string, position: string|null, phone: string}>
     */
    public static function picMembers(Unit $unit): Collection
    {
        $members = self::unitMembers($unit);
        $seenEmployeeIds = $members->pluck('employee_id')->filter()->flip();
        $seenUserIds = $members->pluck('user_id')->filter()->flip();

        $maintenance = self::maintenanceForUnit($unit)->load('user:id,phone')
            ->reject(fn (Employee $e): bool => $seenEmployeeIds->has($e->id) || ($e->user_id !== null && $seenUserIds->has($e->user_id)))
            ->map(fn (Employee $e): array => [
                'id' => $e->id,
                'employee_id' => $e->id,
                'user_id' => $e->user_id,
                'name' => $e->name,
                'position' => $e->position,
                'phone' => (string) ($e->user?->phone ?? ''),
            ]);

        return $members->concat($maintenance)->values();
    }
}
