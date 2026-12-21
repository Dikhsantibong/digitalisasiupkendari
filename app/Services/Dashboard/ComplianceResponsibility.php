<?php

namespace App\Services\Dashboard;

use App\Models\Employee;
use App\Models\OperatorMutasi;
use App\Models\WorkScheduleEntry;
use App\Services\Operator\MutasiShiftWindow;
use App\Support\Indonesian;
use Illuminate\Support\Carbon;

/**
 * Who is responsible for each Kepatuhan & Pengawasan finding (user, 2026-12-21:
 * "sebutkan nama namanya langsung siapa yang tidak patuh dan shift regu apa").
 *
 * - Logsheet: the regu scheduled (Jadwal Shift P / S / M) in the shift the empty
 *   hours fall in — pagi 08–16, sore 16–22, malam 22–08 (before 08:00 = the
 *   previous day's malam).
 * - Lembar Mutasi: the handing-over regu; "belum diterima" = the next shift's regu.
 * - Jadwal tugas: the PIC, or the regu's Leader Shift; unit tasks = the division team.
 * - Penjadwalan: the Koordinator / Project Leader.
 *
 * {@see violators()} folds every finding into one row per regu / person.
 */
class ComplianceResponsibility
{
    private const SHIFT_CODES = ['P' => 'pagi', 'S' => 'sore', 'M' => 'malam'];

    private const NEXT_SHIFT = ['pagi' => 'sore', 'sore' => 'malam', 'malam' => 'pagi'];

    /** @var array<string, array{leader: string|null, members: list<string>}> "unit|regu" */
    private array $roster = [];

    /** @var array<string, list<string>> "unit|Y-m-d|shift" → regu codes */
    private array $shiftRegus = [];

    /**
     * @param  list<int>  $unitIds
     */
    public function load(array $unitIds, string $startStr, string $endStr): void
    {
        $this->roster = [];
        $this->shiftRegus = [];

        if ($unitIds === []) {
            return;
        }

        $employees = Employee::query()
            ->whereIn('unit_id', $unitIds)
            ->where('is_active', true)
            ->whereNotNull('regu')
            ->where('regu', '!=', '')
            ->with('user')
            ->orderByDesc('is_shift_leader')
            ->orderBy('name')
            ->get(['id', 'unit_id', 'user_id', 'name', 'position', 'regu', 'is_shift_leader'])
            ->reject(fn (Employee $e): bool => $e->isTeamLeader());

        foreach ($employees as $employee) {
            $key = $employee->unit_id.'|'.strtoupper(trim((string) $employee->regu));
            $this->roster[$key] ??= ['leader' => null, 'members' => []];

            if ($employee->is_shift_leader && $this->roster[$key]['leader'] === null) {
                $this->roster[$key]['leader'] = $employee->name;
            } else {
                $this->roster[$key]['members'][] = $employee->name;
            }
        }

        $from = Carbon::parse($startStr)->subDay()->toDateString();
        $to = Carbon::parse($endStr)->addDay()->toDateString();

        $entries = WorkScheduleEntry::query()
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $to)
            ->whereHas('employee', fn ($q) => $q->whereIn('unit_id', $unitIds)->where('is_active', true)->whereNotNull('regu')->where('regu', '!=', ''))
            ->whereHas('attendanceCode', fn ($q) => $q->whereIn('code', array_keys(self::SHIFT_CODES)))
            ->with(['employee:id,unit_id,regu', 'attendanceCode:id,code'])
            ->get(['id', 'employee_id', 'work_date', 'attendance_code_id', 'regu']);

        $sets = [];
        foreach ($entries as $entry) {
            $shift = self::SHIFT_CODES[strtoupper(trim((string) $entry->attendanceCode?->code))] ?? null;
            $regu = strtoupper(trim((string) ($entry->regu ?: $entry->employee?->regu)));

            if ($shift === null || $regu === '' || $entry->employee === null) {
                continue;
            }

            $sets[$entry->employee->unit_id.'|'.$entry->work_date->toDateString().'|'.$shift][$regu] = true;
        }

        foreach ($sets as $key => $regus) {
            $codes = array_keys($regus);
            sort($codes);
            $this->shiftRegus[$key] = $codes;
        }
    }

    /**
     * The shifts (and their regu) the given logsheet hours of `$date` fall in.
     *
     * @param  list<string>  $slots  "HH:MM"
     * @return list<array{date: string, shift: string, shift_label: string, slots: int, hours: list<string>, regus: list<array{regu: string, leader_name: string|null, members: list<string>}>}>
     */
    public function forSlots(int $unitId, string $date, array $slots): array
    {
        $groups = [];
        foreach ($slots as $slot) {
            $hour = (int) substr($slot, 0, 2);
            $shift = MutasiShiftWindow::shiftForHour($hour);
            $shiftDate = $shift === 'malam' && $hour < 8 ? Carbon::parse($date)->subDay()->toDateString() : $date;
            $key = $shiftDate.'|'.$shift;
            $groups[$key] ??= ['date' => $shiftDate, 'shift' => $shift, 'slots' => 0, 'hours' => []];
            $groups[$key]['slots']++;
            $groups[$key]['hours'][] = substr($slot, 0, 5);
        }

        return array_values(array_map(fn (array $group): array => [
            ...$this->shift($unitId, $group['date'], $group['shift']),
            'slots' => $group['slots'],
            'hours' => $group['hours'],
        ], $groups));
    }

    /**
     * Who owes the Lembar Mutasi of this shift: the handing-over regu, or the
     * next shift's regu when it only waits to be received.
     *
     * @return array{date: string, shift: string, shift_label: string, role: string, regus: list<array{regu: string, leader_name: string|null, members: list<string>}>}
     */
    public function forMutasi(int $unitId, string $date, string $shift, string $status, ?string $reguPenyerah): array
    {
        if ($status === 'belum_diterima') {
            $nextShift = self::NEXT_SHIFT[$shift] ?? 'pagi';
            $nextDate = $shift === 'malam' ? Carbon::parse($date)->addDay()->toDateString() : $date;

            return [...$this->shift($unitId, $nextDate, $nextShift, exclude: $reguPenyerah), 'role' => 'Regu penerima'];
        }

        return [...$this->shift($unitId, $date, $shift, forcedRegu: $reguPenyerah), 'role' => 'Regu penyerah'];
    }

    /**
     * @return array{regu: string, leader_name: string|null, members: list<string>}
     */
    public function regu(int $unitId, string $regu): array
    {
        $regu = strtoupper(trim($regu));
        $roster = $this->roster[$unitId.'|'.$regu] ?? ['leader' => null, 'members' => []];

        return ['regu' => $regu, 'leader_name' => $roster['leader'], 'members' => $roster['members']];
    }

    /**
     * One row per responsible regu / person, worst first.
     *
     * @param  array<string, mixed>  $sections  logsheet_issues, missed_schedules, unscheduled_coordinators, mutasi_issues
     * @return array{summary: array<string, int>, rows: list<array<string, mixed>>}
     */
    public function violators(array $sections): array
    {
        $rows = [];
        $add = function (string $key, array $base, string $category, string $detail, ?string $shiftLabel = null) use (&$rows): void {
            $rows[$key] ??= [
                ...$base,
                'key' => $key,
                'counts' => ['logsheet' => 0, 'jadwal' => 0, 'penjadwalan' => 0, 'mutasi' => 0],
                'total' => 0,
                'shifts' => [],
                'details' => [],
            ];
            $rows[$key]['counts'][$category]++;
            $rows[$key]['total']++;
            if ($shiftLabel !== null) {
                $rows[$key]['shifts'][$shiftLabel] = ($rows[$key]['shifts'][$shiftLabel] ?? 0) + 1;
            }
            if (count($rows[$key]['details']) < 6) {
                $rows[$key]['details'][] = ['category' => $category, 'text' => $detail];
            }
        };
        // Every finding in full (no cap) for the WhatsApp message & reports: jam logsheet, nama jadwal, shift mutasi.
        // A logsheet finding carries its machine apart, so machines with the same day & hours share one line.
        $find = function (string $key, string $category, string $date, string $text, ?string $subject = null) use (&$rows): void {
            $rows[$key]['findings'][] = ['category' => $category, 'date' => $date, 'text' => $text, 'subject' => $subject];
        };

        $reguRow = fn (int $unitId, string $unitName, array $regu): array => [
            'kind' => 'regu',
            'name' => $regu['leader_name'],
            'members' => $regu['members'],
            'role' => 'Leader Shift',
            'regu' => $regu['regu'],
            'unit_id' => $unitId,
            'unit_name' => $unitName,
        ];
        $teamRow = fn (int $unitId, string $unitName, string $label): array => [
            'kind' => 'team',
            'name' => null,
            'members' => [],
            'role' => $label,
            'regu' => null,
            'unit_id' => $unitId,
            'unit_name' => $unitName,
        ];

        foreach ($sections['logsheet_issues']['items'] ?? [] as $item) {
            // One finding counts once per regu / row, however many of its shifts that row had.
            $perRow = [];
            foreach ($item['responsible'] ?? [] as $shift) {
                $targets = $shift['regus'] === []
                    ? [["team|{$item['unit_id']}|no-shift", $teamRow($item['unit_id'], $item['unit_name'], 'Jadwal Shift belum diisi')]]
                    : array_map(fn (array $regu): array => ["regu|{$item['unit_id']}|{$regu['regu']}", $reguRow($item['unit_id'], $item['unit_name'], $regu)], $shift['regus']);

                foreach ($targets as [$key, $base]) {
                    $perRow[$key] ??= ['base' => $base, 'shifts' => [], 'labels' => [], 'hours' => []];
                    $perRow[$key]['shifts'][] = $shift['slots'].' jam '.$shift['shift'];
                    $perRow[$key]['labels'][] = ucfirst($shift['shift']);
                    $perRow[$key]['hours'][] = $this->hourRanges($shift['hours'] ?? []).' ('.$shift['shift'].')';
                }
            }

            foreach ($perRow as $key => $target) {
                $detail = $this->shortDate($item['date']).' · '.$item['machine_name'].' · '.$item['issue_label'].' ('.implode(', ', $target['shifts']).')';
                $add($key, $target['base'], 'logsheet', $detail, $target['labels'][0]);
                $wholeDay = count($perRow) === 1 && $item['expected_slots'] > 0 && $item['missing_slots_count'] >= $item['expected_slots'];
                $what = match (true) {
                    $item['issue_type'] === 'stop_tanpa_status' => 'status mesin belum diperbarui (mesin stop) jam '.implode('; ', $target['hours']),
                    $wholeDay => 'belum diinput sama sekali ('.$item['expected_slots'].' jam)',
                    default => 'belum diinput jam '.implode('; ', $target['hours']),
                };
                $find($key, 'logsheet', $item['date'], $what, $item['machine_name']);
                foreach (array_slice(array_unique($target['labels']), 1) as $label) {
                    $rows[$key]['shifts'][$label] = ($rows[$key]['shifts'][$label] ?? 0) + 1;
                }
            }
        }

        foreach ($sections['mutasi_issues']['items'] ?? [] as $item) {
            $responsible = $item['responsible'] ?? null;
            $detail = $this->shortDate($item['date']).' · Lembar Mutasi shift '.ucfirst($item['shift']).' · '.$item['status_label'];
            $shiftLabel = ucfirst($responsible['shift'] ?? $item['shift']);

            if ($responsible === null || $responsible['regus'] === []) {
                $add("team|{$item['unit_id']}|no-shift", $teamRow($item['unit_id'], $item['unit_name'], 'Jadwal Shift belum diisi'), 'mutasi', $detail, $shiftLabel);
                $find("team|{$item['unit_id']}|no-shift", 'mutasi', $item['date'], mb_strtolower($item['status_label']), ucfirst($item['shift']));

                continue;
            }

            foreach ($responsible['regus'] as $regu) {
                $add("regu|{$item['unit_id']}|{$regu['regu']}", $reguRow($item['unit_id'], $item['unit_name'], $regu), 'mutasi', $detail.' ('.strtolower($responsible['role']).')', $shiftLabel);
                $find("regu|{$item['unit_id']}|{$regu['regu']}", 'mutasi', $item['date'], mb_strtolower($item['status_label']).' (sebagai '.strtolower($responsible['role']).')', ucfirst($item['shift']));
            }
        }

        foreach ($sections['missed_schedules']['items'] ?? [] as $item) {
            $detail = $this->shortDate($item['date']).' · '.$item['module_label'].' · '.$item['title'];
            $findingText = $this->longDate($item['date']).' · '.$item['module_label'].' · '.$item['title'];

            if ($item['assignment_type'] === 'regu' && $item['regu']) {
                $add("regu|{$item['unit_id']}|{$item['regu']}", $reguRow($item['unit_id'], $item['unit_name'], $this->regu($item['unit_id'], $item['regu'])), 'jadwal', $detail);
                $find("regu|{$item['unit_id']}|{$item['regu']}", 'jadwal', $item['date'], $findingText);
            } elseif ($item['assignment_type'] === 'personal') {
                $add("person|{$item['unit_id']}|{$item['assignee_label']}", [
                    'kind' => 'person',
                    'name' => $item['assignee_label'],
                    'members' => [],
                    'role' => 'PIC '.$item['module_label'],
                    'regu' => $item['regu'],
                    'unit_id' => $item['unit_id'],
                    'unit_name' => $item['unit_name'],
                ], 'jadwal', $detail);
                $find("person|{$item['unit_id']}|{$item['assignee_label']}", 'jadwal', $item['date'], $findingText);
            } else {
                $add("team|{$item['unit_id']}|{$item['module']}", $teamRow($item['unit_id'], $item['unit_name'], 'Tim '.$item['module_label'].' (tanpa PIC)'), 'jadwal', $detail);
                $find("team|{$item['unit_id']}|{$item['module']}", 'jadwal', $item['date'], $findingText);
            }
        }

        foreach ($sections['unscheduled_coordinators']['items'] ?? [] as $item) {
            $role = ucwords(str_replace('_', ' ', (string) $item['coordinator_role']));
            $labels = array_map(fn (array $m): string => $m['label'], $item['missing_schedules']);
            $detail = $item['module_label'].': '.$item['missing_count'].' jadwal bulan ini belum dibuat ('.implode(', ', array_slice($labels, 0, 4)).(count($labels) > 4 ? ', …' : '').')';

            $key = $item['coordinator_name'] ? "person|{$item['unit_id']}|{$item['coordinator_name']}" : "team|{$item['unit_id']}|coord-{$item['module']}";
            $add($key, [
                'kind' => $item['coordinator_name'] ? 'person' : 'team',
                'name' => $item['coordinator_name'],
                'members' => [],
                'role' => $item['coordinator_name'] ? $role : $role.' belum ditetapkan',
                'regu' => null,
                'unit_id' => $item['unit_id'],
                'unit_name' => $item['unit_name'],
            ], 'penjadwalan', $detail);
            foreach ($labels as $label) {
                $find($key, 'penjadwalan', '', $item['module_label'].' · '.$label);
            }
            // A coordinator owes every missing schedule, not one row.
            $rows[$key]['counts']['penjadwalan'] += $item['missing_count'] - 1;
            $rows[$key]['total'] += $item['missing_count'] - 1;
        }

        $list = array_values(array_map(function (array $row): array {
            arsort($row['shifts']);
            $row['findings'] = $this->mergeFindings($row['findings'] ?? []);
            $row['shifts'] = array_map(fn (string $label, int $count): array => ['label' => $label, 'count' => $count], array_keys($row['shifts']), $row['shifts']);

            return $row;
        }, $rows));

        usort($list, fn (array $a, array $b): int => ($b['total'] <=> $a['total'])
            ?: strcmp($a['unit_name'], $b['unit_name'])
            ?: strcmp((string) $a['regu'], (string) $b['regu']));

        $named = array_filter($list, fn (array $row): bool => $row['name'] !== null);

        return [
            'summary' => [
                'rows' => count($list),
                'named' => count($named),
                'unnamed' => count($list) - count($named),
                'regus' => count(array_filter($list, fn (array $row): bool => $row['kind'] === 'regu')),
                'people' => count(array_filter($list, fn (array $row): bool => $row['kind'] === 'person')),
            ],
            'rows' => $list,
        ];
    }

    /**
     * @return array{date: string, shift: string, shift_label: string, regus: list<array{regu: string, leader_name: string|null, members: list<string>}>}
     */
    private function shift(int $unitId, string $date, string $shift, ?string $forcedRegu = null, ?string $exclude = null): array
    {
        $codes = $forcedRegu !== null && trim($forcedRegu) !== ''
            ? [strtoupper(trim($forcedRegu))]
            : array_values(array_filter(
                $this->shiftRegus[$unitId.'|'.$date.'|'.$shift] ?? [],
                fn (string $code): bool => $exclude === null || $code !== strtoupper(trim($exclude)),
            ));

        return [
            'date' => $date,
            'shift' => $shift,
            'shift_label' => ucfirst($shift).' ('.(OperatorMutasi::SHIFTS[$shift] ?? '').')',
            'regus' => array_map(fn (string $code): array => $this->regu($unitId, $code), $codes),
        ];
    }

    /**
     * Sorted by category & date; findings of one day with the same text become
     * one line naming every machine (logsheet) or shift (mutasi, Pagi→Malam).
     *
     * @param  list<array{category: string, date: string, text: string, subject: string|null}>  $findings
     * @return list<array{category: string, text: string}>
     */
    private function mergeFindings(array $findings): array
    {
        $merged = [];
        foreach ($findings as $finding) {
            $key = $finding['category'].'|'.$finding['date'].'|'.$finding['text'];
            $merged[$key] ??= [...$finding, 'subjects' => []];
            if ($finding['subject'] !== null) {
                $merged[$key]['subjects'][] = $finding['subject'];
            }
        }

        uasort($merged, fn (array $a, array $b): int => [$a['category'], $a['date']] <=> [$b['category'], $b['date']]);

        $shiftOrder = ['Pagi' => 0, 'Sore' => 1, 'Malam' => 2];

        return array_values(array_map(function (array $f) use ($shiftOrder): array {
            if ($f['subjects'] === []) {
                return ['category' => $f['category'], 'text' => $f['text']];
            }

            $subjects = array_values(array_unique($f['subjects']));
            if ($f['category'] === 'mutasi') {
                usort($subjects, fn (string $a, string $b): int => ($shiftOrder[$a] ?? 9) <=> ($shiftOrder[$b] ?? 9));
            }
            $subject = ($f['category'] === 'mutasi' ? 'shift ' : '').implode(', ', $subjects);

            return ['category' => $f['category'], 'text' => $this->longDate($f['date']).' · '.$subject.' · '.$f['text']];
        }, $merged));
    }

    /** "Sen, 14 Des". */
    private function longDate(string $date): string
    {
        $carbon = Carbon::parse($date);

        return mb_substr(Indonesian::dayName($carbon), 0, 3).', '.$this->shortDate($date);
    }

    /**
     * Hourly slots as ranges: ["08:00","09:00","10:00","14:00"] → "08.00–10.00, 14.00".
     *
     * @param  list<string>  $hours
     */
    private function hourRanges(array $hours): string
    {
        $minutes = array_values(array_unique(array_map(fn (string $h): int => ((int) substr($h, 0, 2)) * 60 + (int) substr($h, 3, 2), $hours)));
        sort($minutes);
        $label = fn (int $m): string => sprintf('%02d.%02d', intdiv($m, 60), $m % 60);
        $ranges = [];
        foreach ($minutes as $minute) {
            $last = count($ranges) - 1;
            if ($last >= 0 && $minute - $ranges[$last][1] === 60) {
                $ranges[$last][1] = $minute;
            } else {
                $ranges[] = [$minute, $minute];
            }
        }

        return implode(', ', array_map(fn (array $r): string => $r[0] === $r[1] ? $label($r[0]) : $label($r[0]).'–'.$label($r[1]), $ranges));
    }

    private function shortDate(string $date): string
    {
        $carbon = Carbon::parse($date);

        return $carbon->day.' '.mb_substr(Indonesian::monthName($carbon->month), 0, 3);
    }
}
