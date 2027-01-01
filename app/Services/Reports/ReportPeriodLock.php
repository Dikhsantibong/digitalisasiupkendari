<?php

namespace App\Services\Reports;

use App\Enums\ReportStatus;
use App\Models\ReportWorkflowStep;
use App\Models\UlReportStep;
use App\Models\User;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The report of a month is locked until 10 days before it is submitted (user,
 * 2027-01-02: "agar tidak salah mengajukan laporan … akses laporan harusnya
 * terbuka 10 hari sebelum waktu pengajuan"). A report is submitted on the last
 * date of its month, so the report of December opens on 21 December. The Super
 * Admin is never locked out. Input pages, Resume Bulanan, SLA and Monitoring
 * are not reports that are submitted and stay open.
 */
class ReportPeriodLock
{
    public const OPEN_DAYS_BEFORE = 10;

    /** The date the report of the month is submitted: the last one of that month. */
    public static function submissionDate(int $month, int $year): Carbon
    {
        return Carbon::create($year, $month, 1, 0, 0, 0, PresenceRecorder::TIMEZONE)->endOfMonth()->startOfDay();
    }

    public static function opensOn(int $month, int $year): Carbon
    {
        return self::submissionDate($month, $year)->subDays(self::OPEN_DAYS_BEFORE);
    }

    public static function isOpen(int $month, int $year): bool
    {
        return self::today()->greaterThanOrEqualTo(self::opensOn($month, $year));
    }

    /**
     * The newest month whose report is open: this month from its opening day on, the previous one before.
     *
     * @return array{month: int, year: int}
     */
    public static function latest(): array
    {
        $month = self::today()->startOfMonth();
        if (! self::isOpen($month->month, $month->year)) {
            $month->subMonth();
        }

        return ['month' => $month->month, 'year' => $month->year];
    }

    /**
     * Whether the account may not open the report of the month yet. A report
     * that was submitted too early stays open to whoever signs it, so it can
     * still be rejected.
     */
    public function locks(User $user, int $month, int $year): bool
    {
        return ! $user->isSuperAdmin() && ! self::isOpen($month, $year) && ! $this->signs($user, $month, $year);
    }

    /**
     * What the month filter of a report page shows (null = nothing is locked for the account).
     *
     * @return array{month: int, year: int, notice: string}|null
     */
    public static function forPage(User $user): ?array
    {
        if ($user->isSuperAdmin()) {
            return null;
        }

        $latest = self::latest();
        $next = Carbon::create($latest['year'], $latest['month'], 1)->addMonth();

        return [...$latest, 'notice' => 'Laporan '.self::label($next->month, $next->year).' '.self::opening($next->month, $next->year)];
    }

    public static function label(int $month, int $year): string
    {
        return Indonesian::monthName($month).' '.$year;
    }

    public static function message(int $month, int $year): string
    {
        return 'Laporan '.self::label($month, $year).' baru '.self::opening($month, $year).'.';
    }

    private static function opening(int $month, int $year): string
    {
        return 'dibuka mulai '.Indonesian::longDate(self::opensOn($month, $year)).', '.self::OPEN_DAYS_BEFORE.' hari sebelum tanggal pengajuan';
    }

    private static function today(): Carbon
    {
        return Carbon::now(PresenceRecorder::TIMEZONE)->startOfDay();
    }

    private function signs(User $user, int $month, int $year): bool
    {
        $employeeId = $user->employee?->id;
        if ($employeeId === null) {
            return false;
        }

        $submitted = fn (Builder $report): Builder => $report->where('month', $month)->where('year', $year)
            ->whereNotIn('status', [ReportStatus::Draft->value, ReportStatus::Ditolak->value]);

        return ReportWorkflowStep::query()->where('employee_id', $employeeId)->whereHas('workflow', $submitted)->exists()
            || UlReportStep::query()->where('employee_id', $employeeId)->whereHas('document', $submitted)->exists();
    }
}
