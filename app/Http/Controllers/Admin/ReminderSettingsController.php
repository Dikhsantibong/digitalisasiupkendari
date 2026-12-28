<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReminderSettingsRequest;
use App\Models\ReminderSetting;
use App\Services\ActivityLogger;
use App\Services\Broadcast\BroadcastRunner;
use App\Services\Notifications\ReminderSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu "Pengaturan Notifikasi": the switch and the times of every automatic
 * reminder. Guarded by setting.manage, which only Super Admin holds by default.
 */
class ReminderSettingsController extends Controller
{
    public function __construct(
        private readonly ReminderSettings $settings,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request, BroadcastRunner $scheduler): Response
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::SettingManage), 403);

        $last = ReminderSetting::query()->with('updatedBy:id,name')->latest('updated_at')->first();

        return Inertia::render('admin/reminder-settings/index', [
            'groups' => $this->settings->groups(),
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
}
