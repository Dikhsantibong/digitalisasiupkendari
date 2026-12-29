<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Models\WorkScheduleEntry;
use App\Services\AccessControl;
use App\Services\Operator\PresenceRecorder;
use Carbon\CarbonInterface;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Who a notification goes to when the Super Admin chose the recipients himself:
 * the notifications of {@see CustomNotifications} and the copies (tembusan) of
 * a built-in one. Accounts that cannot sign in are never among them.
 *
 * @phpstan-type Audience array{all?: bool, roles?: list<string>, unit_ids?: list<int>, user_ids?: list<int>, except_ids?: list<int>, on_duty?: bool}
 */
#[Scoped]
class NotificationRecipients
{
    /** @var array<string, Collection<int, User>> */
    private array $copies = [];

    public function __construct(private readonly AccessControl $access) {}

    /**
     * The accounts of an audience at a moment (its date decides who works that day).
     *
     * @param  Audience  $audience
     * @return Collection<int, User>
     */
    public function matching(array $audience, CarbonInterface $at): Collection
    {
        $userIds = $audience['user_ids'] ?? [];
        $roles = $audience['roles'] ?? [];

        return User::query()->where('is_active', true)->withOpenAccess()
            // Only the obvious ones are left out here; includes() has the last word.
            ->when(! ($audience['all'] ?? false) && ($audience['unit_ids'] ?? []) === [], fn (Builder $query) => $query
                ->where(fn (Builder $chosen) => $chosen->whereKey($userIds)
                    ->orWhereHas('roles', fn (Builder $role) => $role->whereIn('roles.name', $roles))))
            ->with('employee.unit:id,name')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user): bool => $this->includes($audience, $user, $at))
            ->values();
    }

    /**
     * An account chosen by name always gets it. The others by role and unit
     * (both, when both are chosen), and only on a working day when asked so.
     *
     * @param  Audience  $audience
     */
    public function includes(array $audience, User $user, CarbonInterface $at): bool
    {
        if (in_array($user->id, $audience['except_ids'] ?? [], true)) {
            return false;
        }

        if (in_array($user->id, $audience['user_ids'] ?? [], true)) {
            return true;
        }

        $roles = $audience['roles'] ?? [];
        $unitIds = $audience['unit_ids'] ?? [];
        $chosen = ($audience['all'] ?? false)
            || (($roles !== [] || $unitIds !== [])
                && ($roles === [] || $this->holdsRole($user, $roles))
                && ($unitIds === [] || $this->worksAt($user, $unitIds, byRole: $roles !== [])));

        return $chosen && (! ($audience['on_duty'] ?? false) || $this->worksOn($user, $at));
    }

    /**
     * Who also receives a built-in notification about a unit: the accounts of
     * the chosen roles that reach that unit, and the accounts chosen by name.
     *
     * @param  list<string>  $roles
     * @param  list<int>  $userIds
     * @param  list<int>  $exceptIds
     * @return Collection<int, User>
     */
    public function copies(array $roles, array $userIds, array $exceptIds, ?int $unitId): Collection
    {
        if ($roles === [] && $userIds === []) {
            return collect();
        }

        return $this->copies[json_encode([$roles, $userIds, $exceptIds, $unitId])] ??= User::query()
            ->where('is_active', true)->withOpenAccess()->whereKeyNot($exceptIds)
            ->where(fn (Builder $chosen) => $chosen->whereKey($userIds)
                ->orWhereHas('roles', fn (Builder $role) => $role->whereIn('roles.name', $roles)))
            ->get()
            ->filter(fn (User $user): bool => in_array($user->id, $userIds, true) || $unitId === null || $user->canAccessUnit($unitId))
            ->values();
    }

    /**
     * @param  list<string>  $roles
     */
    public function holdsRole(User $user, array $roles): bool
    {
        return $this->access->roleNames($user)->intersect($roles)->isNotEmpty();
    }

    /**
     * Whether the account belongs to one of the units. An account that sees
     * every unit (UP Kendari) belongs to none, unless its role was chosen.
     *
     * @param  list<int>  $unitIds
     */
    public function worksAt(User $user, array $unitIds, bool $byRole = false): bool
    {
        return ($byRole || ! $this->access->hasGlobalAccess($user))
            && array_intersect($unitIds, $this->access->assignedUnitIds($user)) !== [];
    }

    /** Whether the Jadwal Shift of the account has a working shift that day (WITA). */
    private function worksOn(User $user, CarbonInterface $at): bool
    {
        return WorkScheduleEntry::query()
            ->whereDate('work_date', Carbon::instance($at)->timezone(PresenceRecorder::TIMEZONE)->toDateString())
            ->whereHas('attendanceCode', fn (Builder $code) => $code->where('hitung_hadir', true)->whereNotNull('jam_mulai'))
            ->whereHas('employee', fn (Builder $employee) => $employee->where('user_id', $user->id)->where('is_active', true))
            ->exists();
    }
}
