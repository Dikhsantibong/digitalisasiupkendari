<?php

namespace App\Http\Middleware;

use App\Enums\PermissionName;
use App\Models\AnnouncementBanner;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserFeedback;
use App\Services\AccessControl;
use App\Services\EvidenceSettings;
use App\Services\Impersonation;
use App\Services\MaintenanceMode;
use App\Services\Notifications\AttendanceReminders;
use App\Services\Notifications\CoordinatorScheduleReminders;
use App\Services\Notifications\CustomNotifications;
use App\Services\Notifications\LogsheetReminders;
use App\Services\Notifications\MutasiHandoverReminders;
use App\Services\Notifications\ProfileReminders;
use App\Services\Notifications\ReminderSettings;
use App\Services\Notifications\ReportSubmissionReminders;
use App\Services\Notifications\ScheduleReminders;
use App\Services\Notifications\ScheduleTaskTracker;
use App\Services\Reports\ApprovalInbox;
use App\Services\Reports\SuperAdminApprovals;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        // Whether the Super Admin lets this account see the panel of a reminder (Pengaturan Notifikasi).
        $panel = fn (string $reminder): bool => $user !== null && app(ReminderSettings::class)->shows($reminder, $user);
        $tasks = null;
        $scheduleTasks = function () use ($user, &$tasks): array {
            return $tasks ??= $user === null ? [] : app(ScheduleTaskTracker::class)->forUser($user, now());
        };

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'permissions' => $user === null ? [] : $this->permissions($user),
                'roles' => $user === null ? [] : $this->roles($user),
                'isSuperAdmin' => $user?->isSuperAdmin() ?? false,
                'hasGlobalAccess' => $user?->hasGlobalAccess() ?? false,
                // Portal Pemantauan layout & view-only mode (kantor induk UP Kendari, Manager UL).
                'usesPortal' => $user?->usesPortal() ?? false,
                'readOnly' => $user?->isReadOnly() ?? false,
                // Manager UL: a portal account that mengesahkan reports — gets the simple review & approve home.
                'reviewer' => $user !== null && $user->usesPortal() && ! $user->isReadOnly() && $user->hasPermissionTo(PermissionName::ReportUnitApprove),
                // Persetujuan menu: what waits for the user's decision (null = the account approves nothing).
                // Super Admin: everything waiting in its units (read-only monitor, user 2026-12-11).
                'approvals' => fn (): ?int => $user === null ? null : ($user->isSuperAdmin() ? app(SuperAdminApprovals::class)->pendingCount($user) : ApprovalInbox::pendingCount($user)),
                // Open user feedbacks count for Super Admin badge.
                'openFeedbacks' => fn (): ?int => $user?->isSuperAdmin() ? UserFeedback::query()->visibleTo($user)->where('status', UserFeedback::STATUS_OPEN)->count() : null,
                // Pindah Akun: the Super Admin behind a "masuk sebagai" session, and whether one may start.
                'impersonator' => $this->impersonator($request),
                'canImpersonate' => ($user?->isSuperAdmin() ?? false) && ! app(Impersonation::class)->isActive($request),
            ],
            // Super Admin phone shell (user, 2026-12-11): the units its review bar switches between (null for everyone else).
            'reviewUnits' => fn (): ?array => $user?->isSuperAdmin()
                ? Unit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Unit $unit): array => ['id' => $unit->id, 'name' => $unit->name])->all()
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // The absen the user still owes by their Jadwal Shift (banner on every page; null when none).
            'attendanceAlert' => fn (): ?array => $user === null ? null : app(AttendanceReminders::class)->pendingFor($user, now()),
            // The logsheet hours the on-duty operator still has to fill (panel on every page; null when none) — user, 2026-12-11.
            'logsheetAlert' => fn (): ?array => ! $panel(ReminderSettings::LOGSHEET) ? null : app(LogsheetReminders::class)->pendingFor($user, now()),
            // Operator on shift (all operators since 2026-12-21): the Lembar Mutasi to hand over, from 1 hour before the shift ends (null when none).
            'mutasiAlert' => fn (): ?array => ! $panel(ReminderSettings::MUTASI) ? null : app(MutasiHandoverReminders::class)->pendingFor($user, now()),
            // The data of the own Master Pegawai still to fill in, until complete (not the TL and Manager UL) — user, 2026-12-28.
            'profileAlert' => fn (): ?array => $user === null ? null : app(ProfileReminders::class)->pendingFor($user),
            // Koordinator & Staf: the reports to submit, from the last date of the month (null when none) — user, 2026-12-29.
            'reportSubmissionAlert' => fn (): ?array => ! $panel(ReminderSettings::REPORT) ? null : app(ReportSubmissionReminders::class)->pendingFor($user, now()),
            // Today's personal / regu schedule duties for the logged-in user (real-time, independent of cron).
            'scheduleTasks' => $scheduleTasks,
            // Whether those duties are also reminded of on every other page, and in which words (Pengaturan Notifikasi).
            'scheduleTaskReminder' => fn (): bool => $panel(ReminderSettings::DUTY),
            // The panels the Super Admin wrote himself, as long as they are up.
            'customNotifications' => fn (): array => $user === null ? [] : app(CustomNotifications::class)->panelsFor($user, now()),
            'scheduleTaskPanel' => fn (): ?array => $user === null ? null : app(ScheduleReminders::class)->panelFor($user, $scheduleTasks()),
            // Koordinator: reminder banner whenever their monthly schedules still have empty sheets.
            'coordinatorScheduleAlert' => fn (): ?array => ! $panel(ReminderSettings::COORDINATOR) ? null : app(CoordinatorScheduleReminders::class)->pendingFor($user, now()),
            // The bell's first count; it then refreshes itself from notifications.feed.
            'notifications' => function () use ($user): array {
                $publicKey = trim((string) config('webpush.vapid.public_key', ''));
                $privateKey = trim((string) config('webpush.vapid.private_key', ''));

                return [
                    'unread' => $user?->unreadNotifications()->count() ?? 0,
                    'push_public_key' => $publicKey !== '' ? $publicKey : null,
                    'push_configured' => $publicKey !== '' && $privateKey !== '',
                ];
            },
            // The foto eviden that are not wajib (Pengaturan Eviden); use-evidence-required.ts reads it for the red marks.
            'optionalEvidence' => fn (): array => $user === null ? [] : app(EvidenceSettings::class)->optional(),
            'maintenance' => fn (): array => app(MaintenanceMode::class)->publicState(),
            'announcements' => fn (): array => $user === null ? [] : AnnouncementBanner::activeFor($user, $request),
        ];
    }

    /**
     * @return array{id: int, name: string, minutes_left: int}|null
     */
    private function impersonator(Request $request): ?array
    {
        $impersonation = app(Impersonation::class);
        $admin = $impersonation->impersonator($request);

        return $admin === null ? null : ['id' => $admin->id, 'name' => $admin->name, 'minutes_left' => $impersonation->minutesLeft($request)];
    }

    /**
     * The permission names the interface may use to show or hide navigation and
     * actions. Server-side policies remain the authority.
     *
     * @return list<string>
     */
    private function permissions(User $user): array
    {
        return app(AccessControl::class)
            ->permissionNames($user)
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, string>>
     */
    private function roles(User $user): array
    {
        return $user->roles()
            ->get(['roles.id', 'roles.name', 'roles.display_name', 'roles.scope'])
            ->unique('id')
            ->map(fn (Role $role): array => [
                'name' => $role->name,
                'display_name' => $role->display_name,
                'scope' => $role->scope->value,
            ])
            ->values()
            ->all();
    }
}
