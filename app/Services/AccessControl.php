<?php

namespace App\Services;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\RoleScope;
use App\Enums\UnitTlStructure;
use App\Models\Permission;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The single place where "what may this user see and do" is resolved.
 *
 * Every module asks this service rather than re-deriving scope rules, so adding
 * a module never means re-implementing access logic. Results are memoised for
 * the lifetime of the request.
 *
 * A closed unit (units.is_active = false, user 2026-12-28: "hanya unit aktif
 * saja yang tampil") is left out here for everyone, global accounts included.
 * The Super Admin opens it in the menu Unit Pembangkit ({@see Unit::scopeManageableBy()}).
 */
class AccessControl
{
    /** @var array<int, Collection<int, string>> */
    private array $roleNames = [];

    /** @var array<int, Collection<int, string>> */
    private array $permissionNames = [];

    /** @var array<int, list<int>> */
    private array $unitIds = [];

    /** @var array<int, list<int>> */
    private array $assignedUnitIds = [];

    /** @var array<int, list<int>> */
    private array $serviceUnitIds = [];

    /**
     * Team Leaders who, in the UL's own unit (TL structure Terpisah), also are
     * the TL of the UL's containerized units, which have none — e.g. TL Operasi
     * PLTD Poasia for PLTD Poasia Containerized. A unit with its own TL Ophar
     * (e.g. PLTD Langara under UL Wua-Wua) is never theirs (user, 2026-12-20).
     *
     * @var list<RoleName>
     */
    public const CONTAINERIZED_TEAM_LEADERS = [RoleName::TeamLeaderOperasi, RoleName::TeamLeaderPemeliharaan];

    /** @var array<int, bool> */
    private array $globalAccess = [];

    /** @var list<int>|null */
    private ?array $closedUnitIds = null;

    /** @var list<int>|null */
    private ?array $closedServiceUnitIds = null;

    /**
     * The units whose access the Super Admin has not opened.
     *
     * @return list<int>
     */
    public function closedUnitIds(): array
    {
        return $this->closedUnitIds ??= $this->ids(Unit::query()->where('is_active', false)->pluck('id'));
    }

    /**
     * The ULs without a single open unit (a UL that has no units yet stays open).
     *
     * @return list<int>
     */
    public function closedServiceUnitIds(): array
    {
        return $this->closedServiceUnitIds ??= $this->closedUnitIds() === [] ? [] : $this->ids(ServiceUnit::query()
            ->whereHas('units')
            ->whereDoesntHave('units', fn (Builder $units) => $units->where('is_active', true))
            ->pluck('id'));
    }

    /**
     * Leave the rows of closed units (or closed ULs) out of a query; rows
     * without a unit (UL) stay.
     *
     * @param  Builder<*>  $query
     */
    public function withoutClosedUnits(Builder $query, string $column = 'unit_id'): void
    {
        $this->exclude($query, $column, $this->closedUnitIds());
    }

    /**
     * @param  Builder<*>  $query
     */
    public function withoutClosedServiceUnits(Builder $query, string $column = 'service_unit_id'): void
    {
        $this->exclude($query, $column, $this->closedServiceUnitIds());
    }

    /**
     * An account that works only in closed units: it may not sign in until one
     * of them is opened. Accounts of UP Kendari's management (global) and
     * accounts without an assignment are never locked out by this.
     */
    public function isLockedOut(User $user): bool
    {
        if ($this->closedUnitIds() === [] || $this->hasGlobalAccess($user)) {
            return false;
        }

        return $this->accessibleUnitIds($user) === []
            && $this->accessibleServiceUnitIds($user) === []
            && $user->roleAssignments()->where(fn (Builder $query) => $query->whereNotNull('unit_id')->orWhereNotNull('service_unit_id'))->exists();
    }

    /**
     * The distinct role names held by the user across all assignments.
     *
     * @return Collection<int, string>
     */
    public function roleNames(User $user): Collection
    {
        return $this->roleNames[$user->getKey()] ??= $user->roles()
            ->pluck('roles.name')
            ->unique()
            ->values();
    }

    /**
     * The distinct permission names granted by all of the user's roles.
     *
     * Super Admin receives the full catalogue so that permissions added later
     * need no re-seeding of the role.
     *
     * @return Collection<int, string>
     */
    public function permissionNames(User $user): Collection
    {
        return $this->permissionNames[$user->getKey()] ??= $this->resolvePermissionNames($user);
    }

    public function isSuperAdmin(User $user): bool
    {
        return $this->roleNames($user)->contains(RoleName::SuperAdmin->value);
    }

    /**
     * Whether any of the user's roles grants organisation-wide visibility.
     */
    public function hasGlobalAccess(User $user): bool
    {
        return $this->globalAccess[$user->getKey()] ??= $user->roles()
            ->where('roles.scope', RoleScope::Global->value)
            ->exists();
    }

    /**
     * Every generating unit the user may reach, directly or through a UL.
     *
     * @return list<int>
     */
    public function accessibleUnitIds(User $user): array
    {
        return $this->unitIds[$user->getKey()] ??= $this->resolveUnitIds($user);
    }

    /**
     * Every service unit the user may reach, including the parents of the units
     * they are assigned to.
     *
     * @return list<int>
     */
    public function accessibleServiceUnitIds(User $user): array
    {
        return $this->serviceUnitIds[$user->getKey()] ??= $this->resolveServiceUnitIds($user);
    }

    /**
     * The units the user is responsible for: assigned directly, through a UL
     * role, or as the TL of the UL's containerized units. Use this for decisions
     * of a unit's own leaders (pengajuan absensi, serah terima mutasi).
     *
     * @return list<int>
     */
    public function assignedUnitIds(User $user): array
    {
        return $this->assignedUnitIds[$user->getKey()] ??= $this->hasGlobalAccess($user)
            ? $this->accessibleUnitIds($user)
            : $this->resolveAssignedUnitIds($user);
    }

    public function isAssignedToUnit(User $user, Unit|int|null $unit): bool
    {
        if ($unit === null) {
            return $this->hasGlobalAccess($user);
        }

        $unitId = (int) ($unit instanceof Unit ? $unit->getKey() : $unit);

        if ($this->hasGlobalAccess($user)) {
            return ! in_array($unitId, $this->closedUnitIds(), strict: true);
        }

        return in_array($unitId, $this->assignedUnitIds($user), strict: true);
    }

    public function canAccessUnit(User $user, Unit|int|null $unit): bool
    {
        if ($unit === null) {
            return $this->hasGlobalAccess($user);
        }

        $unitId = $unit instanceof Unit ? $unit->getKey() : $unit;

        if ($this->hasGlobalAccess($user)) {
            return ! in_array($unitId, $this->closedUnitIds(), strict: true);
        }

        return in_array($unitId, $this->accessibleUnitIds($user), strict: true);
    }

    public function canAccessServiceUnit(User $user, ServiceUnit|int|null $serviceUnit): bool
    {
        if ($serviceUnit === null) {
            return $this->hasGlobalAccess($user);
        }

        $serviceUnitId = $serviceUnit instanceof ServiceUnit ? $serviceUnit->getKey() : $serviceUnit;

        if ($this->hasGlobalAccess($user)) {
            return ! in_array($serviceUnitId, $this->closedServiceUnitIds(), strict: true);
        }

        return in_array($serviceUnitId, $this->accessibleServiceUnitIds($user), strict: true);
    }

    /**
     * Forget everything memoised for a user, after their access has changed.
     */
    public function forget(User $user): void
    {
        $key = $user->getKey();

        unset(
            $this->roleNames[$key],
            $this->permissionNames[$key],
            $this->unitIds[$key],
            $this->assignedUnitIds[$key],
            $this->serviceUnitIds[$key],
            $this->globalAccess[$key],
        );
    }

    public function flush(): void
    {
        $this->roleNames = [];
        $this->permissionNames = [];
        $this->unitIds = [];
        $this->assignedUnitIds = [];
        $this->serviceUnitIds = [];
        $this->globalAccess = [];
        $this->closedUnitIds = null;
        $this->closedServiceUnitIds = null;
    }

    /**
     * @param  Builder<*>  $query
     * @param  list<int>  $ids
     */
    private function exclude(Builder $query, string $column, array $ids): void
    {
        if ($ids !== []) {
            $column = $query->qualifyColumn($column);
            $query->where(fn (Builder $query) => $query->whereNull($column)->orWhereNotIn($column, $ids));
        }
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return list<int>
     */
    private function ids(Collection $ids): array
    {
        return $ids->unique()->values()->map(fn (int|string $id): int => (int) $id)->all();
    }

    /**
     * @return Collection<int, string>
     */
    private function resolvePermissionNames(User $user): Collection
    {
        if ($this->isSuperAdmin($user)) {
            return collect(PermissionName::cases())
                ->map(fn (PermissionName $permission): string => $permission->value)
                ->merge(Permission::query()->pluck('name'))
                ->unique()
                ->values();
        }

        $roleIds = $user->roles()->pluck('roles.id')->unique();

        if ($roleIds->isEmpty()) {
            return collect();
        }

        $names = Permission::query()
            ->whereHas('roles', fn ($query) => $query->whereIn('roles.id', $roleIds))
            ->pluck('name')
            ->unique()
            ->values();

        // The operators' Operasi inputs need a unit where Master Unit
        // allows them (units.operator_pengusahaan — off for the containerized units).
        $input = PermissionName::OperasiPengusahaanInput->value;
        if ($names->contains($input) && ! Unit::query()->whereIn('id', $this->accessibleUnitIds($user))->where('operator_pengusahaan', true)->exists()) {
            $names = $names->reject(fn (string $name): bool => $name === $input)->values();
        }

        return $names;
    }

    /**
     * @return list<int>
     */
    private function resolveUnitIds(User $user): array
    {
        if ($this->hasGlobalAccess($user)) {
            return Unit::query()->whereNotIn('id', $this->closedUnitIds())->pluck('id')->all();
        }

        return $this->assignedUnitIds[$user->getKey()] ??= $this->resolveAssignedUnitIds($user);
    }

    /**
     * Containerized units led by the user as TL Operasi / TL Pemeliharaan of
     * the same UL's own unit (structure Terpisah).
     *
     * @return Collection<int, int>
     */
    private function containerizedUnitIds(User $user): Collection
    {
        $leads = array_map(fn (RoleName $role): string => $role->value, self::CONTAINERIZED_TEAM_LEADERS);

        $serviceUnitIds = Unit::query()
            ->whereIn('id', $user->roleAssignments()
                ->whereNotNull('unit_id')
                ->whereHas('role', fn ($query) => $query->whereIn('name', $leads))
                ->pluck('unit_id'))
            ->where('tl_structure', UnitTlStructure::Terpisah->value)
            ->whereNotNull('service_unit_id')
            ->pluck('service_unit_id');

        return $serviceUnitIds->isEmpty()
            ? collect()
            : Unit::query()
                ->whereIn('service_unit_id', $serviceUnitIds)
                ->where('tl_structure', UnitTlStructure::Containerized->value)
                ->pluck('id');
    }

    /**
     * Units of the user's assignments: unit roles, every unit of a UL role,
     * and the containerized units the user leads.
     *
     * @return list<int>
     */
    private function resolveAssignedUnitIds(User $user): array
    {
        $assignments = $user->roleAssignments()->get(['unit_id', 'service_unit_id']);

        $directUnitIds = $assignments->pluck('unit_id')->filter()->unique();
        $serviceUnitIds = $assignments->pluck('service_unit_id')->filter()->unique();

        $inheritedUnitIds = $serviceUnitIds->isEmpty()
            ? collect()
            : Unit::query()->whereIn('service_unit_id', $serviceUnitIds)->pluck('id');

        return $this->ids($directUnitIds->merge($inheritedUnitIds)->merge($this->containerizedUnitIds($user))->diff($this->closedUnitIds()));
    }

    /**
     * @return list<int>
     */
    private function resolveServiceUnitIds(User $user): array
    {
        if ($this->hasGlobalAccess($user)) {
            return ServiceUnit::query()->whereNotIn('id', $this->closedServiceUnitIds())->pluck('id')->all();
        }

        $assignments = $user->roleAssignments()->get(['unit_id', 'service_unit_id']);

        $directIds = $assignments->pluck('service_unit_id')->filter()->unique();

        $unitIds = $assignments->pluck('unit_id')->filter()->unique()->diff($this->closedUnitIds());

        $parentIds = $unitIds->isEmpty()
            ? collect()
            : Unit::query()->whereIn('id', $unitIds)->pluck('service_unit_id')->filter();

        return $this->ids($directIds->merge($parentIds)->diff($this->closedServiceUnitIds()));
    }
}
