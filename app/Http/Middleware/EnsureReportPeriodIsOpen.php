<?php

namespace App\Http\Middleware;

use App\Services\Operator\PresenceRecorder;
use App\Services\Reports\ReportPeriodLock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * On every route of a report that is submitted: a month that is not open yet
 * ({@see ReportPeriodLock}) is not shown, printed, saved nor submitted. A page
 * goes to the newest open month instead, which is also the month a page opens
 * with when none is asked for.
 */
class EnsureReportPeriodIsOpen
{
    public function __construct(private readonly ReportPeriodLock $periods) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        Inertia::share('reportPeriodLock', fn (): ?array => ReportPeriodLock::forPage($user));

        // As the controllers read it: no month is this month, one beyond December is December.
        $now = Carbon::now(PresenceRecorder::TIMEZONE);
        $asked = $request->integer('month');
        $month = max(1, min(12, $asked ?: $now->month));
        $year = $request->integer('year');
        $year = $year >= 2000 && $year <= 2100 ? $year : $now->year;
        if (! $this->periods->locks($user, $month, $year)) {
            return $next($request);
        }

        $latest = ReportPeriodLock::latest();
        if ($asked === 0) {
            $request->merge($latest);

            return $next($request);
        }

        $message = ReportPeriodLock::message($month, $year);
        abort_if(! $request->isMethod('GET') || $request->expectsJson() || str_ends_with($request->path(), '/pdf'), 403, $message);

        Inertia::flash('toast', ['type' => 'warning', 'message' => $message.' Ditampilkan laporan '.ReportPeriodLock::label(...$latest).'.']);

        return redirect()->to($request->fullUrlWithQuery($latest));
    }
}
