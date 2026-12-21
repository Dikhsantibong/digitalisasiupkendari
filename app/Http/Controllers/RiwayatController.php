<?php

namespace App\Http\Controllers;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Riwayat": what the signed-in account itself saved, changed, deleted or
 * exported (its own activity log, without sign-ins), newest first. The tab of
 * the phone shell's footer; open to every account.
 */
class RiwayatController extends Controller
{
    /** Periods (in days, today included) the account can pick. */
    public const PERIODS = [7, 30, 90];

    public const DEFAULT_PERIOD = 30;

    /** The most entries one period shows. */
    public const LIMIT = 200;

    public function __invoke(Request $request): Response
    {
        $days = in_array($request->integer('hari'), self::PERIODS, true)
            ? $request->integer('hari')
            : self::DEFAULT_PERIOD;

        $query = ActivityLog::query()
            ->where('user_id', $request->user()->id)
            ->whereNotIn('event', [ActivityEvent::LoggedIn->value, ActivityEvent::LoggedOut->value])
            ->where('created_at', '>=', now()->subDays($days - 1)->startOfDay());

        $total = (clone $query)->count();

        $items = $query
            ->with('unit:id,name')
            ->latest('created_at')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (ActivityLog $log): array => [
                'id' => $log->id,
                'event' => $log->event->value,
                'event_label' => $log->event->label(),
                'tone' => $log->event->tone(),
                'description' => $log->description,
                'unit' => $log->unit?->name,
                'created_at' => $log->created_at?->toIso8601String(),
            ])
            ->all();

        return Inertia::render('riwayat/index', [
            'items' => $items,
            'total' => $total,
            'days' => $days,
            'periods' => self::PERIODS,
            'limit' => self::LIMIT,
        ]);
    }
}
