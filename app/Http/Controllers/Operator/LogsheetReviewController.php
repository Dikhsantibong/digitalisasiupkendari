<?php

namespace App\Http\Controllers\Operator;

use App\Enums\ActivityEvent;
use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\Operator\LogsheetDailyReview;
use App\Support\Indonesian;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/**
 * Marks a unit's daily Logsheet Operator reviewed — Koordinator Operasi first,
 * then TL Operasi (user, 2026-12-11). See {@see LogsheetDailyReview}.
 */
class LogsheetReviewController extends Controller
{
    public function __construct(
        private readonly LogsheetDailyReview $reviews,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if(LogsheetDailyReview::stageOf($user) === null, 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'log_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $review = $this->reviews->review($user, (int) $validated['unit_id'], $validated['log_date']);
        $role = LogsheetDailyReview::stageOf($user) === LogsheetDailyReview::STAGE_KOORDINATOR ? 'Koordinator Operasi' : 'TL Operasi';
        $day = Indonesian::longDate(Carbon::parse($validated['log_date']));

        $this->activityLogger->log(ActivityEvent::Updated, "Mereview Logsheet Operator {$day} sebagai {$role}", $review, unit: $review->unit_id);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Logsheet {$day} ditandai sudah direview {$role}."]);

        return back();
    }
}
