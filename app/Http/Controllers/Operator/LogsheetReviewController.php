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
            'unit_id' => ['required_without:unit_ids', 'integer', 'exists:units,id'],
            'unit_ids' => ['nullable', 'array', 'min:1'],
            'unit_ids.*' => ['integer', 'exists:units,id'],
            'log_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $unitIds = ! empty($validated['unit_ids'])
            ? array_values(array_unique(array_map('intval', $validated['unit_ids'])))
            : [(int) $validated['unit_id']];

        $isKoordinator = LogsheetDailyReview::stageOf($user) === LogsheetDailyReview::STAGE_KOORDINATOR;
        $day = Indonesian::longDate(Carbon::parse($validated['log_date']));
        $role = 'TL Operasi';

        foreach ($unitIds as $uid) {
            // TL Ophar on an Ophar unit such as PLTD Langara (user, 2026-12-22).
            $role = $isKoordinator ? 'Koordinator Operasi' : $this->reviews->tlLabel($uid);
            $review = $this->reviews->review($user, $uid, $validated['log_date']);
            $this->activityLogger->log(ActivityEvent::Updated, "Mereview Logsheet Operator {$day} sebagai {$role}", $review, unit: $review->unit_id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Logsheet {$day} ditandai sudah direview {$role}."]);

        return back();
    }
}
