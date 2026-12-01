<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityEvent;
use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\MaintenanceMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super Admin control panel for toggling application-wide maintenance mode.
 */
class MaintenanceModeController extends Controller
{
    public function __construct(
        private readonly MaintenanceMode $maintenance,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isSuperAdmin() ?? false, 403);

        return Inertia::render('admin/maintenance/index', [
            'maintenance' => $this->maintenance->fullState(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user?->isSuperAdmin() ?? false, 403);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'title' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:1000'],
            'estimated_end' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validated['enabled']) {
            $this->maintenance->enable(
                $user,
                $validated['title'] ?? null,
                $validated['message'] ?? null,
                $validated['estimated_end'] ?? null,
            );

            $this->activityLogger->log(
                ActivityEvent::Updated,
                'Mengaktifkan Mode Maintenance aplikasi',
            );

            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'Mode Maintenance diaktifkan. Hanya Super Admin yang dapat mengakses aplikasi.',
            ]);
        } else {
            $this->maintenance->disable();

            $this->activityLogger->log(
                ActivityEvent::Updated,
                'Menonaktifkan Mode Maintenance aplikasi',
            );

            Inertia::flash('toast', [
                'type' => 'success',
                'message' => 'Mode Maintenance dinonaktifkan. Aplikasi kembali normal untuk seluruh pengguna.',
            ]);
        }

        return back();
    }
}
