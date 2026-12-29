<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CustomNotificationRequest;
use App\Http\Requests\Admin\ReminderSettingsRequest;
use App\Models\CustomNotification;
use App\Models\ReminderSetting;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Broadcast\BroadcastRunner;
use App\Services\Notifications\CustomNotifications;
use App\Services\Notifications\ReminderSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu "Pengaturan Notifikasi": the switch, times, channels, texts and
 * recipients of every built-in notification, and the list of the own ones
 * ({@see CustomNotificationController}). Guarded by setting.manage, which only Super Admin holds by default.
 */
class ReminderSettingsController extends Controller
{
    public function __construct(
        private readonly ReminderSettings $settings,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request, BroadcastRunner $scheduler, CustomNotifications $own): Response
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::SettingManage), 403);

        $last = ReminderSetting::query()->with('updatedBy:id,name')->latest('updated_at')->first();

        return Inertia::render('admin/reminder-settings/index', [
            'groups' => $this->settings->groups(),
            'event_groups' => $this->settings->eventGroups(),
            'own' => $own->stored()->load('creator:id,name')->sortByDesc('id')->values()
                ->map(fn (CustomNotification $notification): array => $own->present($notification, Carbon::now())),
            'own_codes' => array_map(
                fn (string $code, array $about): array => ['code' => $code, 'label' => $about[0], 'example' => $about[1]],
                array_keys(CustomNotifications::CODES), CustomNotifications::CODES,
            ),
            'options' => $this->recipientOptions($request->user()),
            'limits' => [
                'title' => ReminderSettings::TITLE_LIMIT,
                'body' => ReminderSettings::BODY_LIMIT,
                'own_body' => CustomNotificationRequest::BODY_LIMIT,
            ],
            // The bell and the phone notifications go out with the cron of the server; the panels do not need it.
            'scheduler' => Arr::only($scheduler->schedulerStatus(), ['running', 'last_run_at']),
            'last_change' => $last === null ? null : [
                'at' => $last->updated_at?->timezone('Asia/Makassar')->format('d/m/Y H:i'),
                'by' => $last->updatedBy?->name,
            ],
        ]);
    }

    public function update(ReminderSettingsRequest $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::SettingManage), 403);

        $changes = $this->settings->save($request->validated('reminders'), $request->user());

        if ($changes !== []) {
            $this->activityLogger->log(
                ActivityEvent::Updated,
                Str::limit('Mengubah pengaturan notifikasi — '.implode('; ', $changes), 240),
                properties: ['perubahan' => $changes],
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $changes === []
            ? 'Tidak ada pengaturan yang berubah.'
            : 'Pengaturan notifikasi disimpan dan langsung berlaku.']);

        return back();
    }

    /**
     * Everybody and everything a notification can be sent to.
     *
     * @return array{roles: list<array{value: string, label: string, detail: null}>, units: list<array{value: int, label: string, detail: null}>, users: list<array{value: int, label: string, detail: string|null}>}
     */
    private function recipientOptions(User $viewer): array
    {
        return [
            'roles' => Role::query()->orderBy('display_name')->get(['name', 'display_name'])
                ->map(fn (Role $role): array => ['value' => $role->name, 'label' => $role->display_name, 'detail' => null])->all(),
            'units' => Unit::query()->visibleTo($viewer)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Unit $unit): array => ['value' => $unit->id, 'label' => $unit->name, 'detail' => null])->all(),
            'users' => User::query()->where('is_active', true)->withOpenAccess()->orderBy('name')
                ->with(['roles:id,display_name', 'employee.unit:id,name'])->get(['id', 'name'])
                ->map(fn (User $user): array => [
                    'value' => $user->id,
                    'label' => $user->name,
                    'detail' => collect([$user->employee?->position ?? $user->roles->first()?->display_name, $user->employee?->unit?->name])->filter()->implode(' · ') ?: null,
                ])->all(),
        ];
    }
}
