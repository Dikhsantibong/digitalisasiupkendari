<?php

namespace App\Services\Operator;

use App\Models\Employee;
use Illuminate\Support\Collection;

/**
 * "Isi Otomatis" of the Jadwal Shift: the month follows what the user filled in
 * (user, 2026-12-20: "jadwal shift ini saya ingin bisa menyesuaikan"), one day
 * is enough and no regu needs a Leader Shift.
 *
 * - A filled cell is never overwritten, so a complete row stays as it is.
 *   Exception: typing date 1 again on a complete row starts that row over,
 *   together with the regu mates that had the very same schedule.
 * - The rotation (which shift follows which) is taken from, in this order: the
 *   other starts of this month, last month's real schedule, the unit's pattern
 *   master, the usual rotations.
 * - A start that fits several points of the rotation (one day "P" = first or
 *   second Pagi) goes with the regu mates, else carries on last month, else
 *   leaves the fewest regu on the same shift, else is the first day of its block.
 * - Who has no start follows the regu: its Leader Shift when that one has a
 *   start, else the schedule most members share. A regu without any start
 *   carries on last month, moved only when it would collide with a started regu.
 *
 * Pure calculation: reads nothing and saves nothing.
 */
class ShiftSchedulePlanner
{
    private const SHIFT_CODES = ['P', 'S', 'M', 'OFF'];

    /** Rotations in common use, tried after the unit's own. */
    private const COMMON_CYCLES = [
        ['P', 'P', 'S', 'S', 'M', 'M', 'OFF', 'OFF'],
        ['OFF', 'OFF', 'S', 'S', 'P', 'P', 'M', 'M'],
        ['P', 'S', 'M', 'OFF'],
    ];

    private const MAX_PERIOD = 14;

    public function __construct(private readonly AttendanceRoster $roster) {}

    /**
     * @param  Collection<int, Employee>  $employees  the Kerja Shift roster
     * @param  Collection<string, list<string>>  $sequences  regu => master pattern
     * @param  array<int, array<int, string>>  $before  employee => day => code, before the typed cells were saved
     * @param  array<int, array<int, string>>  $saved  employee => day => code, typed cells included
     * @param  array<int, array<int, string>>  $typed  employee => day => code typed on screen
     * @param  array<int, array<int, true>>  $fixed  cells set by an approved pengajuan (tukar shift …): not part of the rotation
     * @param  array<int, array<int, string>>  $previous  employee => day => code of last month
     * @param  bool  $masterFirst  the pattern master was changed after last month was filled
     * @return array{plans: array<int, list<string>>, keep: array<int, list<int>>} the codes per employee and the days that stay as they are
     */
    public function plan(Collection $employees, Collection $sequences, array $before, array $saved, array $typed, array $fixed, array $previous, int $previousDays, int $days, bool $masterFirst = false): array
    {
        $employees = $employees->keyBy('id');
        $order = array_flip($employees->keys()->all());
        $history = $this->history($employees, $previous, $previousDays);

        $keep = [];
        $seeds = [];
        $plans = [];
        $following = [];
        $monthCycles = [];

        foreach ($employees as $id => $employee) {
            $row = $saved[$id] ?? [];
            $keep[$id] ??= array_keys($row);
            $relevant = $this->relevant($row, $fixed[$id] ?? []);
            $start = $this->relevant($typed[$id] ?? [], []);

            if (count($row) < $days) {
                if ($relevant !== []) {
                    $seeds[$id] = $relevant;
                }
            } elseif (isset($start[1]) && count($before[$id] ?? []) >= $days) {
                $seeds[$id] = $start;
                $keep[$id] = array_keys($typed[$id]);
                $old = $this->relevant($before[$id], $fixed[$id] ?? []);

                foreach ($employees as $mateId => $mate) {
                    if ($mateId !== $id && $mate->regu === $employee->regu && ! isset($typed[$mateId]) && count($saved[$mateId] ?? []) >= $days
                        && $this->sameSchedule($old, $this->relevant($saved[$mateId], $fixed[$mateId] ?? []))) {
                        $following[$mateId] ??= $id;
                        $keep[$mateId] = [];
                    }
                }
            }
        }

        // Complete rows that stay show which rotation the unit runs this month.
        foreach ($employees as $id => $employee) {
            if (isset($seeds[$id]) || isset($following[$id]) || count($saved[$id] ?? []) < $days) {
                continue;
            }

            $cycle = $this->detectCycle($this->relevant($saved[$id], $fixed[$id] ?? []), $days);

            if ($cycle !== null) {
                $plans[$id] = $this->spread($cycle, 0, 1, $days);
                $monthCycles[] = $cycle;
            }
        }

        // The longest start first: it says the most, the short ones adapt to it.
        uksort($seeds, fn (int $a, int $b): int => [count($seeds[$b]), (int) $employees[$b]->is_shift_leader, $order[$a]]
            <=> [count($seeds[$a]), (int) $employees[$a]->is_shift_leader, $order[$b]]);

        foreach ($seeds as $id => $seed) {
            $regu = (string) $employees[$id]->regu;
            $tail = $this->tail($this->relevant($previous[$id] ?? [], []), $previousDays);
            $own = isset($before[$id]) && count($before[$id]) >= $days ? $this->detectCycle($this->relevant($before[$id], $fixed[$id] ?? []), $days) : null;
            $candidates = $this->candidates(
                $monthCycles,
                [...($own !== null ? [$own] : []), ...$this->historyCycles($history, $employees, $id)],
                $sequences->get($regu, []),
                $masterFirst,
            );
            $start = $this->relevant($typed[$id] ?? [], []);
            $result = $this->resolve($seed, $start, $candidates, $this->plansOf($plans, $employees, $regu), $this->plansOf($plans, $employees, $regu, others: true), $tail, $days);

            if ($result === null) {
                continue;
            }

            [$plans[$id], $cycle] = $result;

            // Two different codes in the start show the order of the shifts: the others follow it.
            if (count(array_unique($seed)) > 1) {
                array_unshift($monthCycles, $cycle);
            } else {
                $monthCycles[] = $cycle;
            }
        }

        foreach ($following as $mateId => $id) {
            if (isset($plans[$id])) {
                $plans[$mateId] = $plans[$id];
            } else {
                $keep[$mateId] = array_keys($saved[$mateId]);
            }
        }

        foreach ($employees->groupBy('regu') as $regu => $members) {
            $reguPlan = $this->reguPlan($members, $plans);
            $others = $this->plansOf($plans, $employees, (string) $regu, others: true);

            foreach ($members as $member) {
                if (isset($plans[$member->id])) {
                    continue;
                }

                if ($reguPlan === null) {
                    $base = $this->continuation($member, $members, $history, $sequences->get($regu, []), $previous, $previousDays, $days, $masterFirst);
                    $moved = $this->avoidCollisions($base, $monthCycles, $others, $days);

                    // Moved: the whole regu goes along. Not moved: everyone carries on their own last month.
                    $reguPlan = $moved !== $base ? $moved : null;
                    $plans[$member->id] = $moved;

                    continue;
                }

                $plans[$member->id] = $reguPlan;
            }
        }

        return ['plans' => $plans, 'keep' => $keep];
    }

    /**
     * The days that belong to the rotation (no Cuti, Sakit …, no tukar shift).
     *
     * @param  array<int, string>  $row
     * @param  array<int, true>  $fixed
     * @return array<int, string>
     */
    private function relevant(array $row, array $fixed): array
    {
        $relevant = array_filter($row, fn (string $code, int $day): bool => in_array($code, self::SHIFT_CODES, true) && ! isset($fixed[$day]), ARRAY_FILTER_USE_BOTH);
        ksort($relevant);

        return $relevant;
    }

    /**
     * @param  array<int, string>  $a
     * @param  array<int, string>  $b
     */
    private function sameSchedule(array $a, array $b): bool
    {
        $common = array_intersect_key($a, $b);

        return $common !== [] && $common === array_intersect_key($b, $common);
    }

    /**
     * The rotation a month really ran, starting at its day 1: the shortest
     * cycle seen at least twice, with at most one day in ten off (a swap, an
     * extra turn). Null when the row does not rotate.
     *
     * @param  array<int, string>  $row
     * @return list<string>|null
     */
    private function detectCycle(array $row, int $days): ?array
    {
        $known = count($row);

        for ($period = 2; $period <= min(self::MAX_PERIOD, intdiv($days, 2)) && $known >= 2 * $period; $period++) {
            $seen = array_fill(0, $period, []);

            foreach ($row as $day => $code) {
                $seen[($day - 1) % $period][] = $code;
            }

            if (in_array([], $seen, true)) {
                continue;
            }

            $cycle = [];
            $off = 0;

            foreach ($seen as $codes) {
                $counts = array_count_values($codes);
                arsort($counts);
                $cycle[] = (string) array_key_first($counts);
                $off += count($codes) - reset($counts);
            }

            if ($off <= $known / 10 && count(array_unique($cycle)) > 1) {
                return $cycle;
            }
        }

        return null;
    }

    /**
     * Last month's rotation per employee, turned so it starts at day 1 of this month.
     *
     * @param  Collection<int, Employee>  $employees
     * @param  array<int, array<int, string>>  $previous
     * @return array<int, list<string>>
     */
    private function history(Collection $employees, array $previous, int $previousDays): array
    {
        $history = [];

        foreach ($employees as $id => $employee) {
            $cycle = $this->detectCycle($this->relevant($previous[$id] ?? [], []), $previousDays);

            if ($cycle !== null) {
                $history[$id] = $this->spread($cycle, $previousDays, 1, count($cycle));
            }
        }

        return $history;
    }

    /**
     * Last month's rotations, the nearest first: the employee, the regu, the unit.
     *
     * @param  array<int, list<string>>  $history
     * @param  Collection<int, Employee>  $employees
     * @return list<list<string>>
     */
    private function historyCycles(array $history, Collection $employees, int $id): array
    {
        $ranked = [[], [], []];

        foreach ($history as $employeeId => $cycle) {
            $ranked[$employeeId === $id ? 0 : ($employees[$employeeId]->regu === $employees[$id]->regu ? 1 : 2)][] = $cycle;
        }

        return array_merge(...$ranked);
    }

    /**
     * @param  list<list<string>>  $month
     * @param  list<list<string>>  $history
     * @param  list<string>  $master
     * @return list<list<string>> without repeats (a turned cycle is the same cycle)
     */
    private function candidates(array $month, array $history, array $master, bool $masterFirst): array
    {
        $masters = $master !== [] ? [$master] : [];
        $cycles = [];

        foreach ([...$month, ...($masterFirst ? [...$masters, ...$history] : [...$history, ...$masters]), ...self::COMMON_CYCLES] as $cycle) {
            $turns = array_map(fn (int $turn): string => implode(',', $this->spread($cycle, $turn, 1, count($cycle))), range(0, count($cycle) - 1));
            $cycles[min($turns)] ??= $cycle;
        }

        return array_values($cycles);
    }

    /**
     * The month that carries on a start, with the rotation it follows.
     *
     * @param  array<int, string>  $seed
     * @param  array<int, string>  $typed
     * @param  list<list<string>>  $candidates
     * @param  list<list<string>>  $mates  plans already decided in the same regu
     * @param  list<list<string>>  $others  plans already decided in the other regu
     * @param  array<int, string>  $tail  last month's codes, its last day = 0
     * @return array{0: list<string>, 1: list<string>}|null
     */
    private function resolve(array $seed, array $typed, array $candidates, array $mates, array $others, array $tail, int $days): ?array
    {
        $fit = $this->fit($seed, $candidates, $mates, $others, $tail, $days);

        // E.g. the days up to the 10th changed by hand: what was typed now decides the rest.
        if ($fit === null && $typed !== [] && count($typed) < count($seed)) {
            $fit = $this->fit($typed, $candidates, $mates, $others, $tail, $days);
        }

        if ($fit !== null) {
            return $fit;
        }

        $cycle = $this->detectCycle($seed, $days);

        if ($cycle !== null) {
            return [$this->spread($cycle, 0, 1, $days), $cycle];
        }

        // A long start that is off the rotation on a few days only (someone filled in for a colleague).
        if (count($seed) >= 14) {
            foreach ($candidates as $cycle) {
                foreach (array_keys($cycle) as $turn) {
                    $wrong = count(array_filter($seed, fn (string $code, int $day): bool => $this->codeAt($cycle, $turn, $day) !== $code, ARRAY_FILTER_USE_BOTH));

                    if ($wrong <= count($seed) / 5) {
                        return [$this->spread($cycle, $turn, 1, $days), $cycle];
                    }
                }
            }
        }

        return $this->ownRun($seed, $days);
    }

    /**
     * @param  array<int, string>  $seed
     * @param  list<list<string>>  $candidates
     * @param  list<list<string>>  $mates
     * @param  list<list<string>>  $others
     * @param  array<int, string>  $tail
     * @return array{0: list<string>, 1: list<string>}|null
     */
    private function fit(array $seed, array $candidates, array $mates, array $others, array $tail, int $days): ?array
    {
        $matches = fn (array $plan): bool => array_filter($seed, fn (string $code, int $day): bool => $plan[$day - 1] !== $code, ARRAY_FILTER_USE_BOTH) === [];
        $first = array_key_first($seed);

        foreach ($candidates as $cycle) {
            $best = null;
            $bestScore = null;

            foreach (array_keys($cycle) as $turn) {
                $plan = $this->spread($cycle, $turn, 1, $days);

                if (! $matches($plan)) {
                    continue;
                }

                $score = [
                    in_array($plan, $mates, true) ? 1 : 0,
                    $this->continues($cycle, $turn, $tail),
                    -$this->collisions($plan, $others),
                    $this->codeAt($cycle, $turn, $first - 1) !== $seed[$first] ? 1 : 0,
                ];

                if ($bestScore === null || ($score <=> $bestScore) > 0) {
                    [$best, $bestScore] = [$plan, $score];
                }
            }

            if ($best !== null) {
                return [$best, $cycle];
            }
        }

        return null;
    }

    /**
     * A start that fits no known rotation: the user's own run of days, repeated.
     *
     * @param  array<int, string>  $seed
     * @return array{0: list<string>, 1: list<string>}|null
     */
    private function ownRun(array $seed, int $days): ?array
    {
        $first = array_key_first($seed);
        $run = [];

        for ($day = $first; isset($seed[$day]); $day++) {
            $run[] = $seed[$day];
        }

        if (count($run) < 2) {
            return null;
        }

        for ($period = 1; $period < count($run); $period++) {
            if (array_filter($run, fn (string $code, int $i): bool => $run[$i % $period] !== $code, ARRAY_FILTER_USE_BOTH) === []) {
                break;
            }
        }

        $cycle = array_slice($run, 0, $period);

        return [$this->spread($cycle, 1 - $first, 1, $days), $cycle];
    }

    /**
     * The schedule a regu follows: its Leader Shift, else the one most members
     * share (a regu without a Leader Shift), else the first.
     *
     * @param  Collection<int, Employee>  $members
     * @param  array<int, list<string>>  $plans
     * @return list<string>|null
     */
    private function reguPlan(Collection $members, array $plans): ?array
    {
        $decided = $members->filter(fn (Employee $e): bool => isset($plans[$e->id]));
        $leader = $decided->first(fn (Employee $e): bool => (bool) $e->is_shift_leader);

        if ($leader !== null) {
            return $plans[$leader->id];
        }

        return $decided->map(fn (Employee $e): array => $plans[$e->id])
            ->groupBy(fn (array $plan): string => implode(',', $plan))
            ->sortByDesc(fn (Collection $same): int => $same->count())
            ->first()?->first();
    }

    /**
     * The month without any start: last month's rotation goes on.
     *
     * @param  Collection<int, Employee>  $members
     * @param  array<int, list<string>>  $history
     * @param  list<string>  $master
     * @param  array<int, array<int, string>>  $previous
     * @return list<string>
     */
    private function continuation(Employee $employee, Collection $members, array $history, array $master, array $previous, int $previousDays, int $days, bool $masterFirst): array
    {
        $mate = $members->first(fn (Employee $e): bool => isset($history[$e->id]));
        $cycle = $history[$employee->id] ?? ($mate !== null && ($previous[$employee->id] ?? []) === [] ? $history[$mate->id] : null);

        if ($cycle !== null && (! $masterFirst || $master === [])) {
            return $this->spread($cycle, 0, 1, $days);
        }

        $row = $previous[$employee->id] ?? [];
        $tail = isset($row[$previousDays - 1], $row[$previousDays]) ? [$row[$previousDays - 1], $row[$previousDays]] : [];

        return $this->roster->planShift($master !== [] ? $master : self::COMMON_CYCLES[0], $tail, $days);
    }

    /**
     * Keep the plan unless it puts the regu on the same shift as a regu that
     * was filled in this month; then the turn with the fewest such days that
     * stays closest to it.
     *
     * @param  list<string>  $base
     * @param  list<list<string>>  $monthCycles
     * @param  list<list<string>>  $others
     * @return list<string>
     */
    private function avoidCollisions(array $base, array $monthCycles, array $others, int $days): array
    {
        $collisions = $this->collisions($base, $others);

        if ($collisions === 0 || $monthCycles === []) {
            return $base;
        }

        $best = $base;
        $bestScore = [-$collisions, $days];

        foreach (array_keys($monthCycles[0]) as $turn) {
            $plan = $this->spread($monthCycles[0], $turn, 1, $days);
            $score = [-$this->collisions($plan, $others), count(array_intersect_assoc($plan, $base))];

            if (($score <=> $bestScore) > 0) {
                [$best, $bestScore] = [$plan, $score];
            }
        }

        return $best;
    }

    /**
     * Working days on which the plan shares its shift with another regu.
     *
     * @param  list<string>  $plan
     * @param  list<list<string>>  $others
     */
    private function collisions(array $plan, array $others): int
    {
        $count = 0;

        foreach ($others as $other) {
            $count += count(array_filter(array_intersect_assoc($plan, $other), fn (string $code): bool => $code !== 'OFF'));
        }

        return $count;
    }

    /**
     * How many days back from the end of last month the rotation agrees with
     * what was really worked.
     *
     * @param  list<string>  $cycle
     * @param  array<int, string>  $tail
     */
    private function continues(array $cycle, int $turn, array $tail): int
    {
        for ($count = 0; $count < count($cycle); $count++) {
            if (($tail[-$count] ?? null) !== $this->codeAt($cycle, $turn, -$count)) {
                break;
            }
        }

        return $count;
    }

    /**
     * Last month's codes counted back from this month: its last day is 0, the day before -1 …
     *
     * @param  array<int, string>  $previous
     * @return array<int, string>
     */
    private function tail(array $previous, int $previousDays): array
    {
        $tail = [];

        foreach ($previous as $day => $code) {
            $tail[$day - $previousDays] = $code;
        }

        return $tail;
    }

    /**
     * The distinct plans decided so far in the regu, or in every other regu.
     *
     * @param  array<int, list<string>>  $plans
     * @param  Collection<int, Employee>  $employees
     * @return list<list<string>>
     */
    private function plansOf(array $plans, Collection $employees, string $regu, bool $others = false): array
    {
        $found = [];

        foreach ($plans as $id => $plan) {
            if (($employees[$id]->regu === $regu) !== $others) {
                $found[$employees[$id]->regu.'|'.implode(',', $plan)] = $plan;
            }
        }

        return array_values($found);
    }

    /**
     * The codes of `$count` days from `$from`, with the cycle's entry `$turn` on day 1.
     *
     * @param  list<string>  $cycle
     * @return list<string>
     */
    private function spread(array $cycle, int $turn, int $from, int $count): array
    {
        return array_map(fn (int $day): string => $this->codeAt($cycle, $turn, $day), range($from, $from + $count - 1));
    }

    /**
     * @param  list<string>  $cycle
     */
    private function codeAt(array $cycle, int $turn, int $day): string
    {
        $length = count($cycle);

        return $cycle[((($turn + $day - 1) % $length) + $length) % $length];
    }
}
