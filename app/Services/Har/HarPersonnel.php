<?php

namespace App\Services\Har;

use App\Enums\EmployeePosition;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The Pemeliharaan personnel of a unit, the only people of the Jadwal Piket
 * Pemeliharaan (On Call) (user, 2027-01-02: "harusnya usernya hanya user bagian
 * pemeliharaan saja, tidak boleh ada user bagian lain"): Koordinator, Staf,
 * Office, Harmes and Harlist. {@see HarFieldStaff} is the narrower list of
 * Harmes / Harlist only.
 */
class HarPersonnel
{
    private const ROLES = [RoleName::KoordinatorPemeliharaan, RoleName::StafPemeliharaan, RoleName::Harmes, RoleName::Harlist];

    /**
     * Narrows an employee query to divisi Pemeliharaan. The jabatan text and the
     * role only decide for a pegawai without a divisi: a PIC PDM who also helps
     * as Harmes stays PdM.
     *
     * @param  Builder<Employee>  $query
     */
    public static function constrain(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('division', 'pemeliharaan')
            ->orWhereRaw('LOWER(TRIM(position)) IN ('.implode(',', array_fill(0, count(HarFieldStaff::POSITIONS), '?')).')', HarFieldStaff::POSITIONS)
            ->orWhere(fn (Builder $open) => $open
                ->whereNull('division')
                ->where(fn (Builder $o) => $o
                    ->where('position', 'like', '%pemeliharaan%')
                    ->orWhereHas('user.roles', fn (Builder $r) => $r->whereIn('name', array_column(self::ROLES, 'value'))))));
    }

    /**
     * The people a new month starts with: everyone of {@see staff()} but the
     * Staf (PLN), HARMES first, then HARLIS; by name within each.
     *
     * @return Collection<int, Employee>
     */
    public static function forUnit(Unit $unit): Collection
    {
        return self::staff($unit)
            ->reject(fn (Employee $e): bool => str_contains(mb_strtolower((string) $e->position), 'staf'))
            ->sortBy([fn (Employee $a, Employee $b): int => strcmp(self::kategori($b->position), self::kategori($a->position)) ?: strcasecmp($a->name, $b->name)])
            ->values();
    }

    /**
     * Who may be added: {@see staff()}, then the active Pemeliharaan accounts of
     * the unit without a Data Pegawai row.
     *
     * @return Collection<int, array{employee_id: int|null, user_id: int|null, name: string, position: string|null, phone: string}>
     */
    public static function picMembers(Unit $unit): Collection
    {
        $accounts = self::accountsWithoutEmployee($unit)
            ->whereHas('roleAssignments', fn (Builder $a) => $a
                ->where('unit_id', $unit->id)
                ->whereHas('role', fn (Builder $r) => $r->whereIn('name', array_column(self::ROLES, 'value'))))
            ->with('roles:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'position'])
            ->map(fn (User $u): array => [
                'employee_id' => null,
                'user_id' => $u->id,
                'name' => $u->name,
                'position' => $u->position ?: RoleName::tryFrom((string) $u->roles->first()?->name)?->label(),
                'phone' => (string) ($u->phone ?? ''),
            ]);

        return self::staff($unit)->load('user:id,phone')
            ->map(fn (Employee $e): array => [
                'employee_id' => $e->id,
                'user_id' => $e->user_id,
                'name' => $e->name,
                'position' => $e->position,
                'phone' => (string) ($e->user?->phone ?? ''),
            ])
            ->concat($accounts)
            ->values();
    }

    /** The group of the sheet a jabatan belongs to. */
    public static function kategori(?string $position): string
    {
        $jabatan = mb_strtolower(trim((string) $position));

        return str_contains($jabatan, 'list') || str_ends_with($jabatan, 'lis') ? 'HARLIS' : 'HARMES';
    }

    /**
     * The rows that hold somebody of another bagian, by row key. A linked
     * pegawai is judged by the divisi, also after leaving the unit; a typed name
     * only when it is the name of a pegawai or account of the unit. A name that
     * nobody of the unit has is kept: the person has no Data Pegawai yet.
     *
     * @param  array<int, array<string, mixed>>  $rows  with `employee_id` and `nama`
     * @return array<int, string> the nama of each of them
     */
    public static function outsiders(Unit $unit, array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = collect($rows)->pluck('employee_id')->filter()->unique();
        $linked = Employee::query()->whereIn('id', $ids)->pluck('name', 'id');
        $own = Employee::query()->whereIn('id', $ids)->tap(self::constrain(...))->pluck('id')->flip();

        $ownNames = Employee::query()->where('unit_id', $unit->id)->tap(self::constrain(...))->pluck('name')
            ->concat(self::picMembers($unit)->pluck('name'))
            ->map(self::nameKey(...))->flip();
        $otherNames = Employee::query()->where('unit_id', $unit->id)->pluck('name')
            ->concat(self::accountsWithoutEmployee($unit)->pluck('name'))
            ->map(self::nameKey(...))->flip()
            ->diffKeys($ownNames);

        return collect($rows)->filter(function (array $row) use ($linked, $own, $otherNames): bool {
            $id = $row['employee_id'] ?? null;
            $name = self::nameKey($row['nama'] ?? '');

            if ($id !== null && $linked->has($id)) {
                // The linked pegawai, unless the cell was typed over with the name of somebody else.
                return ! $own->has($id) || ($otherNames->has($name) && ! str_contains(self::nameKey($linked[$id]), $name));
            }

            return $otherNames->has($name);
        })->map(fn (array $row): string => (string) ($row['nama'] ?? ''))->all();
    }

    /**
     * Active Pemeliharaan pegawai of the unit, never a Team Leader: Koordinator,
     * Staf, Office, then the field staff; by name within each.
     *
     * @return Collection<int, Employee>
     */
    private static function staff(Unit $unit): Collection
    {
        $rank = [
            EmployeePosition::KoordinatorPemeliharaan->value => 0,
            'Staf Pemeliharaan' => 1,
            EmployeePosition::OfficePemeliharaan->value => 2,
        ];

        return Employee::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->tap(self::constrain(...))
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'position', 'division', 'user_id'])
            ->reject(fn (Employee $e): bool => Employee::isTeamLeaderPosition($e->position))
            ->sortBy(fn (Employee $e): int => $rank[(string) $e->position] ?? 3, SORT_REGULAR)
            ->values();
    }

    /**
     * @return Builder<User>
     */
    private static function accountsWithoutEmployee(Unit $unit): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereDoesntHave('employee')
            ->whereHas('roleAssignments', fn (Builder $a) => $a->where('unit_id', $unit->id));
    }

    private static function nameKey(mixed $name): string
    {
        return mb_strtolower(Str::squish((string) $name));
    }
}
