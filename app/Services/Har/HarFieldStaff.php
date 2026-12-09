<?php

namespace App\Services\Har;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The Pemeliharaan field staff of a unit — Harmes & Harlist (user,
 * 2026-12-10): the petugas of the Jadwal Piket Patrol Check and the Jadwal
 * Inventarisasi Tools & Material, never the shift operators. An employee
 * counts when the account holds the harmes / harlist role or the jabatan is
 * a HAR field one ({@see Employee::isHarFieldPosition()}).
 */
class HarFieldStaff
{
    /** Jabatan (lower case) of the HAR field staff. */
    public const POSITIONS = ['harmes', 'harlist', 'harlis', 'asme & elec', 'asme', 'asmec', 'aslist'];

    /**
     * Narrows an employee query to the HAR field staff.
     *
     * @param  Builder<Employee>  $query
     */
    public static function constrain(Builder $query): void
    {
        $query->where(function (Builder $q): void {
            $q->whereRaw('LOWER(TRIM(position)) IN ('.implode(',', array_fill(0, count(self::POSITIONS), '?')).')', self::POSITIONS)
                ->orWhereHas('user.roles', fn (Builder $roles) => $roles->whereIn('name', [RoleName::Harmes->value, RoleName::Harlist->value]));
        });
    }

    /**
     * The unit's active Harmes / Harlist, Harmes first then by name.
     *
     * @return Collection<int, Employee>
     */
    public function forUnit(Unit $unit): Collection
    {
        return Employee::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->tap(fn (Builder $q) => self::constrain($q))
            ->orderByRaw("CASE WHEN LOWER(position) LIKE '%list%' OR LOWER(position) LIKE '%lis' THEN 1 ELSE 0 END")
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'position', 'regu', 'user_id']);
    }
}
