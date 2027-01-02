<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EvidenceSettingsRequest;
use App\Models\EvidenceSetting;
use App\Services\ActivityLogger;
use App\Services\EvidenceSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu "Pengaturan Eviden": wajib or tidak wajib for the foto eviden of every
 * input. Guarded by setting.manage, which only Super Admin holds by default.
 */
class EvidenceSettingsController extends Controller
{
    public function __construct(
        private readonly EvidenceSettings $settings,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::SettingManage), 403);

        $last = EvidenceSetting::query()->with('updatedBy:id,name')->latest('updated_at')->latest('id')->first();

        return Inertia::render('admin/evidence-settings/index', [
            'groups' => $this->settings->groups(),
            'last_change' => $last === null ? null : [
                'at' => $last->updated_at?->timezone('Asia/Makassar')->format('d/m/Y H:i'),
                'by' => $last->updatedBy?->name,
            ],
        ]);
    }

    public function update(EvidenceSettingsRequest $request): RedirectResponse
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::SettingManage), 403);

        $changes = $this->settings->save($request->validated('inputs'), $request->user());

        if ($changes !== []) {
            $this->activityLogger->log(
                ActivityEvent::Updated,
                Str::limit('Mengubah pengaturan foto eviden — '.implode('; ', $changes), 240),
                properties: ['perubahan' => $changes],
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => match (count($changes)) {
            0 => 'Tidak ada pengaturan yang berubah.',
            1 => "{$changes[0]}.",
            default => count($changes).' pengaturan foto eviden disimpan dan langsung berlaku.',
        }]);

        return back();
    }
}
