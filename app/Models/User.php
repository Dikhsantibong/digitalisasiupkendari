<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\NotificationCategory;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\RoleScope;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Middleware\EnsureReadOnlyAccess;
use App\Services\AccessControl;
use App\Services\Notifications\ReminderSettings;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * @property int $id
 * @property string $name
 * @property string|null $employee_id
 * @property string $email
 * @property string|null $position
 * @property string|null $phone
 * @property bool $is_active
 * @property Carbon|null $last_login_at
 * @property string|null $last_login_ip
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property array{disabled?: list<string>, digest_time?: string}|null $notification_settings
 * @property-read Employee|null $employee
 */
#[Fillable(['name', 'employee_id', 'email', 'position', 'phone', 'password', 'is_active'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'notification_settings'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** Default time (WITA) of the morning schedule digest. */
    public const DEFAULT_DIGEST_TIME = '06:30';

    /**
     * A new password ends "Ingat saya" on every device: logout only signs the
     * current device out ({@see AuthenticatedSessionController}),
     * so the password is how a user (or an admin) revokes the other devices.
     */
    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty('password')) {
                $user->setRememberToken(Str::random(60));
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'notification_settings' => 'array',
        ];
    }

    /**
     * Whether the user receives a kind of reminder: their role holds its
     * permission and they have not switched it off themselves.
     */
    public function wantsNotification(NotificationCategory $category): bool
    {
        return $this->is_active
            && ($category->permission() === null || $this->hasPermissionTo($category->permission()))
            && ! $this->hasSilenced($category);
    }

    /** Whether the account itself switched this kind of notification off. */
    public function hasSilenced(NotificationCategory $category): bool
    {
        return in_array($category->value, $this->notification_settings['disabled'] ?? [], true);
    }

    /**
     * A view-only account (kantor induk UP Kendari): it may read and download,
     * never save, change or delete anything — enforced for every write
     * request by {@see EnsureReadOnlyAccess}.
     */
    public function isReadOnly(): bool
    {
        return ! $this->isSuperAdmin() && $this->hasPermissionTo(PermissionName::PortalReadOnly);
    }

    /**
     * Whether the account uses the Portal Pemantauan layout instead of the sidebar app.
     */
    public function usesPortal(): bool
    {
        return ! $this->isSuperAdmin() && $this->hasPermissionTo(PermissionName::PortalView);
    }

    /**
     * The time (HH:MM, WITA) the user's daily reminders are sent: their own
     * choice, otherwise the one of Pengaturan Notifikasi.
     */
    public function digestTime(): string
    {
        return $this->notification_settings['digest_time']
            ?? app(ReminderSettings::class)->time(ReminderSettings::GENERAL, 'digest_time');
    }

    /**
     * @return HasMany<RoleAssignment, $this>
     */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_assignments')
            ->withPivot(['service_unit_id', 'unit_id'])
            ->withTimestamps();
    }

    /**
     * Without the accounts that work only in closed units: they cannot sign in,
     * are not listed and get no message. The same rule as {@see isLockedOut()}.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithOpenAccess(Builder $query): void
    {
        $closedUnits = $this->accessControl()->closedUnitIds();
        $closedServiceUnits = $this->accessControl()->closedServiceUnitIds();

        if ($closedUnits === []) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->whereDoesntHave('roleAssignments', fn (Builder $assignments) => $assignments
                ->where(fn (Builder $placed) => $placed->whereNotNull('unit_id')->orWhereNotNull('service_unit_id')))
            ->orWhereHas('roles', fn (Builder $roles) => $roles->where('roles.scope', RoleScope::Global->value))
            ->orWhereHas('roleAssignments', fn (Builder $assignments) => $assignments
                ->where(fn (Builder $open) => $open
                    ->where(fn (Builder $unit) => $unit->whereNotNull('unit_id')->whereNotIn('unit_id', $closedUnits))
                    ->orWhere(fn (Builder $ul) => $ul->whereNotNull('service_unit_id')->whereNotIn('service_unit_id', $closedServiceUnits)))));
    }

    /** Whether the account works only in units whose access is closed ({@see AccessControl::isLockedOut()}). */
    public function isLockedOut(): bool
    {
        return $this->accessControl()->isLockedOut($this);
    }

    /**
     * The accounts `$editor` may link to a pegawai: those of the own units / UL,
     * as in the list of Pengguna, and none that sees the whole organisation. The
     * link decides who signs the reports of a jabatan.
     *
     * @param  Builder<User>  $query
     */
    public function scopeLinkableBy(Builder $query, User $editor): void
    {
        if ($editor->hasGlobalAccess()) {
            $this->scopeWithOpenAccess($query);

            return;
        }

        $query
            ->whereHas('roleAssignments', function (Builder $query) use ($editor): void {
                $query->where(fn (Builder $query) => $query
                    ->whereIn('unit_id', $editor->accessibleUnitIds())
                    ->orWhereIn('service_unit_id', $editor->accessibleServiceUnitIds()));
            })
            ->whereDoesntHave('roles', fn (Builder $query) => $query->where('roles.scope', RoleScope::Global->value));
    }

    /**
     * The employee record (jabatan, unit, divisi) this account belongs to,
     * linked through employees.user_id. (users.employee_id is only the staff
     * number shown on the profile, not a relation.)
     *
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(RoleName::SuperAdmin);
    }

    /**
     * Whether this account holds any Team Leader system role (unit-level or UP-level).
     * Team Leaders never take attendance (`operator.presensi`) and never sit on Jadwal Shift.
     */
    public function isTeamLeaderAccount(): bool
    {
        $names = $this->accessControl()->roleNames($this);

        return collect(RoleName::teamLeaders())
            ->contains(fn (RoleName $role): bool => $names->contains($role->value));
    }

    /**
     * Whether this account belongs to HAR field maintenance staff (Harmes,
     * Harlist, or a custom HAR field role such as asmec / aslist holding
     * `har.*` permissions without operator schedule/logsheet management).
     */
    public function isHarFieldAccount(): bool
    {
        if ($this->hasRole(RoleName::Harmes) || $this->hasRole(RoleName::Harlist)) {
            return true;
        }

        if (
            $this->isSuperAdmin()
            || $this->isTeamLeaderAccount()
            || $this->hasPermissionTo(PermissionName::OperatorLogsheetWrite)
            || $this->hasPermissionTo(PermissionName::OperatorAbsensiWrite)
            || $this->hasPermissionTo(PermissionName::OperatorPengajuanApproveOperasi)
            || $this->hasPermissionTo(PermissionName::OperatorPengajuanApproveHar)
            || $this->hasPermissionTo(PermissionName::PortalView)
        ) {
            return false;
        }

        return $this->accessControl()->permissionNames($this)
            ->contains(fn (string $permission): bool => str_starts_with($permission, 'har.'));
    }

    /**
     * Whether the user holds the given role anywhere in the organisation.
     *
     * Prefer permission checks over this method; it exists for presentation and
     * for the Super Admin gate bypass, not for authorising business actions.
     */
    public function hasRole(RoleName|string $role): bool
    {
        $name = $role instanceof RoleName ? $role->value : $role;

        return $this->accessControl()->roleNames($this)->contains($name);
    }

    /**
     * Whether the user's data visibility spans the whole of UP Kendari.
     */
    public function hasGlobalAccess(): bool
    {
        return $this->accessControl()->hasGlobalAccess($this);
    }

    public function hasPermissionTo(PermissionName|string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $name = $permission instanceof PermissionName ? $permission->value : $permission;

        return $this->accessControl()->permissionNames($this)->contains($name);
    }

    /**
     * @return list<int>
     */
    public function accessibleUnitIds(): array
    {
        return $this->accessControl()->accessibleUnitIds($this);
    }

    /**
     * @return list<int>
     */
    public function accessibleServiceUnitIds(): array
    {
        return $this->accessControl()->accessibleServiceUnitIds($this);
    }

    public function canAccessUnit(Unit|int|null $unit): bool
    {
        return $this->accessControl()->canAccessUnit($this, $unit);
    }

    /**
     * Units the user is responsible for, including the containerized units a TL
     * Operasi / TL Pemeliharaan also leads ({@see AccessControl::assignedUnitIds()}).
     *
     * @return list<int>
     */
    public function assignedUnitIds(): array
    {
        return $this->accessControl()->assignedUnitIds($this);
    }

    /** Whether the user is responsible for the unit ({@see self::assignedUnitIds()}). */
    public function isAssignedToUnit(Unit|int|null $unit): bool
    {
        return $this->accessControl()->isAssignedToUnit($this, $unit);
    }

    public function canAccessServiceUnit(ServiceUnit|int|null $serviceUnit): bool
    {
        return $this->accessControl()->canAccessServiceUnit($this, $serviceUnit);
    }

    /**
     * Give the user a role at a place in the organisation.
     *
     * The scope carried by the assignment is derived from the role itself, so a
     * unit-scoped role can never be stored against a service unit and vice versa.
     *
     * @throws \InvalidArgumentException when the scope does not match the role
     */
    public function assignRole(
        Role|RoleName|string $role,
        ServiceUnit|Unit|null $scope = null,
        ?self $assignedBy = null,
    ): RoleAssignment {
        $role = $this->resolveRole($role);

        $unitId = null;
        $serviceUnitId = null;

        if ($role->scope->requiresUnit()) {
            if (! $scope instanceof Unit) {
                throw new \InvalidArgumentException("Role [{$role->name}] harus ditugaskan pada satu unit pembangkit.");
            }

            $unitId = $scope->getKey();
        } elseif ($role->scope->requiresServiceUnit()) {
            if (! $scope instanceof ServiceUnit) {
                throw new \InvalidArgumentException("Role [{$role->name}] harus ditugaskan pada satu unit layanan.");
            }

            $serviceUnitId = $scope->getKey();
        }

        $assignment = $this->roleAssignments()->firstOrCreate([
            'role_id' => $role->getKey(),
            'service_unit_id' => $serviceUnitId,
            'unit_id' => $unitId,
        ], [
            'assigned_by' => $assignedBy?->getKey(),
        ]);

        $this->forgetAccessCache();

        return $assignment;
    }

    /**
     * Remove a role from the user, optionally only at one place.
     */
    public function revokeRole(Role|RoleName|string $role, ServiceUnit|Unit|null $scope = null): int
    {
        $role = $this->resolveRole($role);

        $query = $this->roleAssignments()->where('role_id', $role->getKey());

        if ($scope instanceof Unit) {
            $query->where('unit_id', $scope->getKey());
        } elseif ($scope instanceof ServiceUnit) {
            $query->where('service_unit_id', $scope->getKey());
        }

        $deleted = $query->delete();

        $this->forgetAccessCache();

        return $deleted;
    }

    /**
     * Drop memoised access data after roles or assignments change.
     */
    public function forgetAccessCache(): void
    {
        $this->accessControl()->forget($this);
    }

    protected function accessControl(): AccessControl
    {
        return app(AccessControl::class);
    }

    private function resolveRole(Role|RoleName|string $role): Role
    {
        if ($role instanceof Role) {
            return $role;
        }

        $name = $role instanceof RoleName ? $role->value : $role;

        return Role::query()->where('name', $name)->firstOrFail();
    }
}
