<?php

namespace App\Http\Controllers\Operator;

use App\Enums\ActivityEvent;
use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\Operator\LogsheetCorrectionMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Super Admin: opens or closes mode koreksi of the Logsheet Operator for every
 * unit at once (user, 2026-12-24). See {@see LogsheetCorrectionMode}.
 */
class LogsheetCorrectionController extends Controller
{
    public function __construct(
        private readonly LogsheetCorrectionMode $correctionMode,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat membuka mode koreksi untuk semua unit.');

        $open = (bool) $request->validate(['open' => ['required', 'boolean']])['open'];

        // Already so (another tab or Super Admin): keep who opened it and when.
        if ($open !== $this->correctionMode->isOpen()) {
            $open ? $this->correctionMode->open($user) : $this->correctionMode->close();

            $this->activityLogger->log(
                ActivityEvent::Updated,
                ($open ? 'Membuka' : 'Menutup').' mode koreksi Logsheet Operator untuk semua unit',
            );
        }

        Inertia::flash('toast', [
            'type' => $open ? 'warning' : 'success',
            'message' => $open
                ? 'Mode koreksi terbuka untuk semua unit. Operator bisa mengubah jam yang sudah terkunci.'
                : 'Mode koreksi ditutup untuk semua unit. Jam yang sudah lewat terkunci lagi.',
        ]);

        return back();
    }
}
