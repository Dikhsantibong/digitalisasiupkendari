<?php

namespace App\Services\Dashboard;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\User;
use App\Services\Notifications\ScheduleTaskTracker;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * What the phone shell's Beranda shows besides today's tasks (user,
 * 2026-12-22): the scheduled inputs missed in the last days, the account's own
 * activity per day (a small chart) and its attendance this month. Loaded only
 * when the phone home asks for it (an optional dashboard prop).
 */
class MobileHomeSummary
{
    /** How many past days count for missed tasks and the activity chart. */
    public const DAYS = 7;

    /** The most missed tasks listed (the count covers all). */
    public const MISSED_LIMIT = 6;

    public function __construct(private readonly ScheduleTaskTracker $tracker) {}

    /**
     * @return array{
     *     missed: array{count: int, items: list<array{id: string, label: string, title: string, module_label: string, date: string, url: string|null, action_label: string|null}>},
     *     activity: array{total: int, days: list<array{date: string, count: int}>},
     *     attendance: array{month: string, present: int, late: int}|null,
     * }
     */
    public function build(User $user, CarbonInterface $now): array
    {
        $today = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE)->startOfDay();
        $missed = $this->tracker->missedForUser($user, $now, self::DAYS);

        return [
            'missed' => [
                'count' => count($missed),
                'items' => array_map(fn (array $task): array => [
                    'id' => $task['id'].':'.$task['date'],
                    'label' => $task['label'],
                    'title' => $task['title'],
                    'module_label' => $task['module_label'],
                    'date' => $task['date'],
                    'url' => $task['url'],
                    'action_label' => $task['action_label'],
                ], array_slice($missed, 0, self::MISSED_LIMIT)),
            ],
            'activity' => $this->activity($user, $today),
            'attendance' => $this->attendance($user, $today),
        ];
    }

    /**
     * The account's own saved inputs & changes per day, oldest first, today last.
     *
     * @return array{total: int, days: list<array{date: string, count: int}>}
     */
    private function activity(User $user, Carbon $today): array
    {
        $from = $today->copy()->subDays(self::DAYS - 1);
        $counts = array_fill_keys(
            array_map(fn (int $offset): string => $from->copy()->addDays($offset)->toDateString(), range(0, self::DAYS - 1)),
            0,
        );

        ActivityLog::query()
            ->where('user_id', $user->id)
            ->whereNotIn('event', [ActivityEvent::LoggedIn->value, ActivityEvent::LoggedOut->value])
            ->where('created_at', '>=', $from->copy()->utc())
            ->pluck('created_at')
            ->each(function (CarbonInterface $createdAt) use (&$counts): void {
                $day = Carbon::instance($createdAt)->timezone(PresenceRecorder::TIMEZONE)->toDateString();

                if (array_key_exists($day, $counts)) {
                    $counts[$day]++;
                }
            });

        return [
            'total' => array_sum($counts),
            'days' => array_map(
                fn (string $date, int $count): array => ['date' => $date, 'count' => $count],
                array_keys($counts),
                array_values($counts),
            ),
        ];
    }

    /**
     * Days present (absen masuk) and days late this month; null without an employee record.
     *
     * @return array{month: string, present: int, late: int}|null
     */
    private function attendance(User $user, Carbon $today): ?array
    {
        $employeeId = Employee::query()->where('user_id', $user->id)->where('is_active', true)->value('id');

        if ($employeeId === null) {
            return null;
        }

        $presences = EmployeePresence::query()
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', '>=', $today->copy()->startOfMonth()->toDateString())
            ->whereDate('work_date', '<=', $today->toDateString())
            ->get(['work_date', 'late_minutes']);

        return [
            'month' => Indonesian::monthName($today->month).' '.$today->year,
            'present' => $presences->pluck('work_date')->map(fn ($date): string => Carbon::parse($date)->toDateString())->unique()->count(),
            'late' => $presences->where('late_minutes', '>', 0)->count(),
        ];
    }
}
