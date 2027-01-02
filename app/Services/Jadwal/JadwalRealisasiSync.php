<?php

namespace App\Services\Jadwal;

use App\Casts\DayList;
use App\Models\AccidentReport;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\FireExtinguisherCheck;
use App\Models\HarBatteryVoltage;
use App\Models\HarCombustionPressure;
use App\Models\HarDailyMeeting;
use App\Models\HarInspeksiP0P5;
use App\Models\HarInstruksiKerja;
use App\Models\HarLaporanGangguan;
use App\Models\HarLembarRow;
use App\Models\HarLubeQuality;
use App\Models\HarMaterialPeralatan;
use App\Models\HarMotorCurrent;
use App\Models\HarPatrolCheckReading;
use App\Models\HarProgram5s5rEvidence;
use App\Models\HarProgram5s5rItem;
use App\Models\HarVibration;
use App\Models\InputAplikasi;
use App\Models\Inspection;
use App\Models\K3AirLimbah;
use App\Models\K3DokumenIk;
use App\Models\K3EmergencyFacilityCheck;
use App\Models\K3FireAlarmInspection;
use App\Models\K3FormulirRecord;
use App\Models\K3HydrantInspection;
use App\Models\K3KesiapanApd;
use App\Models\K3KondisiK3;
use App\Models\K3MetodePengujianPeralatan;
use App\Models\K3Program5s5rEvidence;
use App\Models\K3Program5s5rItem;
use App\Models\K3RambuInspection;
use App\Models\LogistikFormRow;
use App\Models\LogistikInstruksiKerja;
use App\Models\LogistikJadwalRow;
use App\Models\Machine;
use App\Models\OperasiChecklistCommissioningMesin;
use App\Models\OperasiFlmMonitoring;
use App\Models\OperasiInstruksiKerja;
use App\Models\OperasiMaterialPeralatan;
use App\Models\OperasiPatrolCheckEntry;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperasiPermitToWork;
use App\Models\OperasiProgram5s5rEvidence;
use App\Models\OperasiProgram5s5rItem;
use App\Models\OperatorLogsheet;
use App\Models\OperatorMutasi;
use App\Models\OperatorOpname;
use App\Models\OperatorStartStop;
use App\Models\PdmFormDocument;
use App\Models\PdmInstruksiKerja;
use App\Models\PdmJadwalMeeting;
use App\Models\PdmLaporanKegiatan;
use App\Models\PdmPermitToWork;
use App\Models\PdmSampleMonitoring;
use App\Models\SecurityPatrol;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Notifications\ScheduleCatalog;
use App\Services\Operasi\LogsheetMachineHours;
use App\Services\Operasi\ShiftScheduleLookup;
use App\Services\Operator\PresenceRecorder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Resolves automatic realisasi days from saved field inputs so jadwal grids
 * across Operasi, Pemeliharaan (HAR), K3, PdM, and Logistik & Gudang display
 * a green check mark (`✓`) automatically whenever field inputs are recorded.
 */
class JadwalRealisasiSync
{
    /**
     * Merge hand-ticked days with synced days into a sorted, unique day list.
     *
     * @param  array<int|string, mixed>  $manual
     * @param  list<int>  $synced
     * @return list<int>
     */
    public static function mergeDays(array $manual, array $synced): array
    {
        $days = array_map('intval', array_values($manual));
        $merged = array_values(array_unique(array_filter(
            [...$days, ...$synced],
            fn (int $day): bool => $day >= 1 && $day <= 31,
        )));
        sort($merged);

        return $merged;
    }

    /**
     * The input days still shown, and those taken off by hand (user, 2026-12-23:
     * filled from the realisasi, yet adjustable by hand). An "off" day without
     * input is dropped: there is nothing left to take off.
     *
     * @param  list<int>  $input
     * @return array{0: list<int>, 1: list<int>}
     */
    public static function withoutOffDays(array $input, mixed $off): array
    {
        $off = DayList::normalize($off);

        return [array_values(array_diff($input, $off)), array_values(array_intersect($input, $off))];
    }

    /**
     * Merge a day-keyed map (e.g. `['1' => 1]`) with synced days, keeping manual
     * non-empty entries intact and adding `$value` for missing synced days.
     *
     * @param  array<int|string, mixed>  $manual
     * @param  list<int>  $synced
     * @return array<string, mixed>
     */
    public static function mergeDayMap(array $manual, array $synced, mixed $value = 1): array
    {
        $merged = [];
        foreach ($manual as $day => $entry) {
            if ($entry !== null && trim((string) $entry) !== '') {
                $merged[(string) $day] = $entry;
            }
        }

        foreach ($synced as $day) {
            $key = (string) $day;
            if (! array_key_exists($key, $merged)) {
                $merged[$key] = $value;
            }
        }

        ksort($merged, SORT_NUMERIC);

        return $merged;
    }

    /**
     * Auto-synced realisasi days per row for Jadwal Pelaksanaan 5S5R Operasi.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, list<int>>
     */
    public function operasi5s5rDaysForRows(int $unitId, int $year, int $month, array $rows): array
    {
        $items = OperasiProgram5s5rItem::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->get(['day', 'shift', 'input_by']);

        $evidences = OperasiProgram5s5rEvidence::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->get(['day', 'shift', 'input_by']);

        if ($items->isEmpty() && $evidences->isEmpty()) {
            return [];
        }

        $employees = Employee::query()
            ->where('unit_id', $unitId)
            ->where('is_active', true)
            ->get(['id', 'user_id', 'regu']);

        $userIdByEmployee = [];
        $reguByEmployee = [];
        $reguByUser = [];

        foreach ($employees as $emp) {
            $regu = $emp->regu ? strtoupper(trim($emp->regu)) : null;
            if ($emp->user_id !== null) {
                $userIdByEmployee[(int) $emp->id] = (int) $emp->user_id;
                if ($regu !== null && $regu !== '') {
                    $reguByUser[(int) $emp->user_id] = $regu;
                }
            }
            if ($regu !== null && $regu !== '') {
                $reguByEmployee[(int) $emp->id] = $regu;
            }
        }

        // Scheduled shift period ('Pagi'|'Sore'|'Malam') per employee per day.
        $scheduledShiftByEmpDay = [];
        $scheduleIds = WorkSchedule::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->pluck('id');

        if ($scheduleIds->isNotEmpty()) {
            $entries = WorkScheduleEntry::query()
                ->with('attendanceCode')
                ->whereIn('work_schedule_id', $scheduleIds)
                ->whereYear('work_date', $year)
                ->whereMonth('work_date', $month)
                ->get(['employee_id', 'work_date', 'attendance_code_id']);

            foreach ($entries as $entry) {
                $code = $entry->attendanceCode;
                if ($code === null || ! $code->hitung_hadir) {
                    continue;
                }
                $period = ShiftScheduleLookup::detectShiftPeriod($code->code)
                    ?? ShiftScheduleLookup::detectShiftPeriod($code->label);
                if ($period !== null) {
                    $scheduledShiftByEmpDay[(int) $entry->employee_id][(int) $entry->work_date->day] = $period;
                }
            }
        }

        // Index input signals by day: users, regus, shift names, and any-input marker.
        $inputsByDay = [];
        foreach ([$items, $evidences] as $collection) {
            foreach ($collection as $record) {
                $day = (int) $record->day;
                if ($day < 1 || $day > 31) {
                    continue;
                }
                $inputsByDay[$day]['any'] = true;

                $shiftName = trim((string) ($record->shift ?? ''));
                if ($shiftName !== '') {
                    $inputsByDay[$day]['shifts'][strtolower($shiftName)] = true;
                }

                if ($record->input_by !== null) {
                    $uid = (int) $record->input_by;
                    $inputsByDay[$day]['users'][$uid] = true;
                    if (isset($reguByUser[$uid])) {
                        $inputsByDay[$day]['regus'][$reguByUser[$uid]] = true;
                    }
                }
            }
        }

        $result = [];
        foreach ($rows as $idx => $row) {
            $empId = ! empty($row['employee_id']) ? (int) $row['employee_id'] : null;
            $rowUserId = $empId !== null ? ($userIdByEmployee[$empId] ?? null) : null;
            $rowRegus = ScheduleCatalog::extractReguCodes((string) ($row['shift'] ?? ''));
            if ($rowRegus === [] && $empId !== null && isset($reguByEmployee[$empId])) {
                $rowRegus = [$reguByEmployee[$empId]];
            }

            $plannedSet = array_flip(array_map('intval', (array) ($row['rencana'] ?? [])));
            $days = [];

            foreach ($inputsByDay as $day => $signals) {
                if ($rowUserId !== null && isset($signals['users'][$rowUserId])) {
                    $days[] = $day;

                    continue;
                }

                $reguMatched = false;
                foreach ($rowRegus as $regu) {
                    if (isset($signals['regus'][$regu])) {
                        $reguMatched = true;
                        break;
                    }
                }
                if ($reguMatched) {
                    $days[] = $day;

                    continue;
                }

                if (isset($plannedSet[$day])) {
                    $expectedPeriod = ($empId !== null && isset($scheduledShiftByEmpDay[$empId][$day]))
                        ? strtolower($scheduledShiftByEmpDay[$empId][$day])
                        : 'pagi';

                    if (isset($signals['shifts'][$expectedPeriod]) || ($empId === null && $rowRegus === [])) {
                        $days[] = $day;
                    }
                }
            }

            sort($days);
            $result[(int) $idx] = $days;
        }

        return $result;
    }

    /**
     * Distinct days in the month where FLM Monitoring was recorded.
     *
     * @return list<int>
     */
    public function operasiFlmDays(int $unitId, int $year, int $month): array
    {
        return $this->distinctDateDays(
            OperasiFlmMonitoring::query()->where('unit_id', $unitId),
            'tanggal',
            $year,
            $month,
        );
    }

    /**
     * Distinct days in the month where Operator Mutasi was recorded, grouped by shift period.
     *
     * @return array{pagi: list<int>, sore: list<int>, malam: list<int>, all: list<int>}
     */
    public function operasiMeetingShiftDaysByPeriod(int $unitId, int $year, int $month): array
    {
        $entries = OperatorMutasi::query()
            ->where('unit_id', $unitId)
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', $month)
            ->get(['tanggal', 'shift']);

        $byPeriod = ['pagi' => [], 'sore' => [], 'malam' => [], 'all' => []];
        foreach ($entries as $entry) {
            if ($entry->tanggal === null) {
                continue;
            }
            $day = (int) $entry->tanggal->day;
            $byPeriod['all'][$day] = true;

            $period = strtolower(trim((string) ($entry->shift ?? '')));
            if (array_key_exists($period, $byPeriod)) {
                $byPeriod[$period][$day] = true;
            }
        }

        return array_map(function (array $daySet): array {
            $days = array_keys($daySet);
            sort($days);

            return $days;
        }, $byPeriod);
    }

    /**
     * Distinct days where Material & Peralatan Operasi was checked.
     *
     * @return list<int>
     */
    public function operasiInventarisDays(int $unitId, int $year, int $month): array
    {
        $checkedDates = OperasiMaterialPeralatan::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->whereNotNull('checked_at')
            ->pluck('checked_at');

        return $this->daysFromTimestampsInPeriod($checkedDates, $year, $month);
    }

    /**
     * Auto-synced realisasi days per operator row for Jadwal Patrol Check HAR.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, list<int>>
     */
    public function harPatrolDaysForRows(int $unitId, int $year, int $month, array $rows): array
    {
        $lembarRows = HarLembarRow::query()
            ->where('unit_id', $unitId)
            ->where('lembar', 'patrol-check-pemeliharaan')
            ->where('year', $year)
            ->where('month', $month)
            ->get(['cells', 'input_by']);

        $readings = HarPatrolCheckReading::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->get(['day', 'input_by']);

        if ($lembarRows->isEmpty() && $readings->isEmpty()) {
            return [];
        }

        $anyByDay = [];
        $byUserDay = [];

        foreach ($lembarRows as $lembarRow) {
            $uid = $lembarRow->input_by !== null ? (int) $lembarRow->input_by : null;
            foreach ((array) ($lembarRow->cells['main'] ?? []) as $dayKey => $value) {
                $day = (int) $dayKey;
                if ($day < 1 || $day > 31 || $value === null || trim((string) $value) === '') {
                    continue;
                }
                $anyByDay[$day] = true;
                if ($uid !== null) {
                    $byUserDay[$uid][$day] = true;
                }
            }
        }

        foreach ($readings as $reading) {
            $day = (int) $reading->day;
            if ($day < 1 || $day > 31) {
                continue;
            }
            $anyByDay[$day] = true;
            if ($reading->input_by !== null) {
                $byUserDay[(int) $reading->input_by][$day] = true;
            }
        }

        $userIdByEmployee = Employee::query()
            ->where('unit_id', $unitId)
            ->whereNotNull('user_id')
            ->pluck('user_id', 'id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $result = [];
        foreach ($rows as $idx => $row) {
            $empId = ! empty($row['employee_id']) ? (int) $row['employee_id'] : null;
            $uid = $empId !== null ? ($userIdByEmployee[$empId] ?? null) : null;
            $planned = (array) ($row['rencana'] ?? []);

            $daySet = [];
            if ($uid !== null && isset($byUserDay[$uid])) {
                foreach (array_keys($byUserDay[$uid]) as $day) {
                    $daySet[(int) $day] = true;
                }
            }

            foreach ($anyByDay as $day => $_) {
                $planVal = $planned[(string) $day] ?? $planned[$day] ?? null;
                if ($planVal !== null && trim((string) $planVal) !== '') {
                    $daySet[(int) $day] = true;
                }
            }

            $days = array_keys($daySet);
            sort($days);
            $result[(int) $idx] = $days;
        }

        return $result;
    }

    /**
     * Distinct days in the month where Daily Meeting Pemeliharaan was recorded.
     *
     * @return list<int>
     */
    public function harMeetingDays(int $unitId, int $year, int $month): array
    {
        return $this->distinctDateDays(
            HarDailyMeeting::query()->where('unit_id', $unitId),
            'tanggal',
            $year,
            $month,
        );
    }

    /**
     * Days of the month with an Input Program 5S 5R Pemeliharaan (a filled program
     * row or an eviden photo): the realisasi of the Jadwal 5S 5R Pemeliharaan.
     *
     * @return list<int>
     */
    public function har5s5rDays(int $unitId, int $year, int $month): array
    {
        return $this->unionDayLists(
            $this->distinctDayColumn(HarProgram5s5rItem::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)),
            $this->distinctDayColumn(HarProgram5s5rEvidence::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)),
        );
    }

    /**
     * Auto-synced realisasi days per row for K3 Patrol Check, Pekerjaan Rutin K3L,
     * and Time Frame K3 matrices.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, list<int>>
     */
    public function k3DaysForRows(
        int $unitId,
        int $year,
        int $month,
        array $rows,
        bool $fallbackToPatrolOnPlan = false,
    ): array {
        $signals = $this->k3Signals($unitId, $year, $month);
        $result = [];

        foreach ($rows as $idx => $row) {
            $text = strtolower(trim((string) ($row['uraian'] ?? $row['kegiatan'] ?? '')));
            $matched = $this->matchK3Topics($text, $signals);

            if ($matched === null) {
                if (! $fallbackToPatrolOnPlan) {
                    $result[(int) $idx] = [];

                    continue;
                }

                $plannedSet = array_flip(array_map('intval', (array) ($row['rencana'] ?? [])));
                $fallbackDays = array_values(array_intersect(
                    self::mergeDays($signals['patrol'], $signals['inspection']),
                    array_keys($plannedSet),
                ));
                sort($fallbackDays);
                $result[(int) $idx] = $fallbackDays;

                continue;
            }

            $result[(int) $idx] = $matched;
        }

        return $result;
    }

    /**
     * Auto-synced realisasi days per row for the Jadwal Kegiatan of every divisi
     * (`operasi`|`har`|`k3`|`pdm`|`logistik`), matched on the row's `kegiatan`.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, list<int>>
     */
    public function kegiatanDaysForRows(string $module, int $unitId, int $year, int $month, array $rows): array
    {
        $absensiDays = $this->distinctDateDays(
            EmployeePresence::query()->where('unit_id', $unitId),
            'work_date',
            $year,
            $month,
        );
        // PdM and Logistik read the same permits in kegiatanSources.
        $ptwDays = in_array($module, ['pdm', 'logistik'], true) ? [] : $this->distinctDateDays(
            OperasiPermitToWork::query()->where('unit_id', $unitId),
            'tanggal',
            $year,
            $month,
        );

        $days = match ($module) {
            'operasi' => $this->operasiKegiatanDays($unitId, $year, $month, $rows, $absensiDays, $ptwDays),
            'har' => $this->harKegiatanDays($unitId, $year, $month, $rows, $absensiDays, $ptwDays),
            'k3' => $this->k3KegiatanDays($unitId, $year, $month, $rows, $absensiDays, $ptwDays),
            default => array_map(
                fn (array $row): array => str_contains(strtolower((string) ($row['kegiatan'] ?? '')), 'absensi') ? $absensiDays : [],
                $rows,
            ),
        };

        $sources = $this->kegiatanSources($module, $unitId, $year, $month);
        $loaded = [];
        foreach ($rows as $idx => $row) {
            // " laporan apd " — padded, so " apd " and " ik " only match whole words.
            $text = ' '.trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) ($row['kegiatan'] ?? '')))).' ';

            foreach ($sources as $key => $source) {
                if (! $this->containsAny($text, $source['match']) || $this->containsAny($text, $source['except'] ?? [])) {
                    continue;
                }
                $loaded[$key] ??= ($source['days'])();
                $days[$idx] = self::mergeDays($days[$idx] ?? [], $loaded[$key]);
            }
        }

        return $days;
    }

    /**
     * The field input behind the other activities of a Jadwal Kegiatan (user,
     * 2026-12-23: filled from what was really done). An activity without an
     * input of its own (e.g. data typed in an outside application) is not
     * listed: it stays hand-ticked, never guessed from another input.
     *
     * @return list<array{match: list<string>, except?: list<string>, days: \Closure(): list<int>}>
     */
    private function kegiatanSources(string $module, int $unitId, int $year, int $month): array
    {
        $dated = fn (string $model, string $column): \Closure => fn (): array => $this->distinctDateDays($model::query()->where('unit_id', $unitId), $column, $year, $month);
        $saved = fn (string $model, array $where = []): \Closure => fn (): array => $this->daysFromTimestampsInPeriod(
            $model::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)->where($where)->pluck('updated_at'),
            $year,
            $month,
        );
        $logistik = fn (string $jadwal, string ...$codes): \Closure => fn (): array => $this->logistikCodeDays($jadwal, array_values($codes), $unitId, $year, $month);
        // Any aplikasi filled in that day (Laporan Input Data Aplikasi of Operasi, Pemeliharaan, PdM).
        $aplikasi = fn (): array => $this->unionDayLists(...InputAplikasi::period($module, $unitId, $year, $month)->get(['id', 'days'])->pluck('days')->all());
        $pdmForm = fn (string $form, string $field): \Closure => fn (): array => $this->pdmFormDays($form, $field, $unitId, $year, $month);
        // The PTW of Operasi (user, 2027-01-02); what PdM / Logistik saved itself before only in a month without one.
        $ptw = fn (\Closure $own): \Closure => fn (): array => $dated(OperasiPermitToWork::class, 'tanggal')() ?: $own();
        $meeting = ['daily meeting', 'safety briefing', 'safety breefing'];
        $ik = [' ik ', 'instruksi kerja'];
        $material = ['material', 'peralatan', 'tools'];

        return match ($module) {
            'k3' => [
                ['match' => $meeting, 'days' => $dated(HarDailyMeeting::class, 'tanggal')],
                ['match' => [' apd '], 'days' => $saved(K3KesiapanApd::class)],
                ['match' => $material, 'except' => ['fire fighting', ' apar ', ' apab '], 'days' => fn (): array => $this->unionDayLists(
                    $saved(K3MetodePengujianPeralatan::class)(),
                    $saved(K3FormulirRecord::class, ['form' => 'sarana-prasarana'])(),
                )],
                ['match' => [' b3 ', ' lb3 '], 'except' => ['rambu'], 'days' => $saved(K3FormulirRecord::class, ['form' => 'pemeliharaan-tps-lb3'])],
                ['match' => ['checklist harian', 'cheklist harian', 'ceklist harian'], 'days' => fn (): array => $this->unionDayLists(
                    ...array_values(array_diff_key($this->k3Signals($unitId, $year, $month), ['kondisi' => true, '5s5r' => true])),
                )],
                ['match' => ['kecelakaan', 'insiden'], 'days' => fn (): array => $this->distinctDateDays(
                    AccidentReport::query()->where('unit_id', $unitId)->where('is_nihil', false),
                    'incident_date',
                    $year,
                    $month,
                )],
                ['match' => $ik, 'days' => $dated(K3DokumenIk::class, 'tanggal')],
            ],
            'operasi' => [
                ['match' => ['pencatatan kwh', 'pencatatan bbm', 'pencatatan pelumas', 'opname'], 'days' => $dated(OperatorOpname::class, 'tanggal')],
                ['match' => ['start stop'], 'days' => $dated(OperatorStartStop::class, 'tanggal')],
                ['match' => ['commissioning'], 'days' => $dated(OperasiChecklistCommissioningMesin::class, 'tanggal')],
                ['match' => ['aplikasi'], 'days' => $aplikasi],
                ['match' => $ik, 'days' => $dated(OperasiInstruksiKerja::class, 'tanggal')],
            ],
            'har' => [
                ['match' => ['baterai'], 'days' => $dated(HarBatteryVoltage::class, 'test_date')],
                ['match' => ['aplikasi'], 'days' => $aplikasi],
                ['match' => ['pemeliharaan periodik', 'overhaul'], 'days' => $dated(HarInspeksiP0P5::class, 'inspection_date')],
                ['match' => $ik, 'days' => $dated(HarInstruksiKerja::class, 'tanggal')],
            ],
            'pdm' => [
                ['match' => $meeting, 'days' => fn (): array => $this->unionDayLists(
                    ...PdmJadwalMeeting::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)->get(['realisasi'])->pluck('realisasi')->all(),
                )],
                ['match' => [' 5s ', ' 5r ', ' 5s5r '], 'days' => fn (): array => $this->pdm5s5rDays($unitId, $year, $month)],
                ['match' => ['kualitas air', 'air pendingin'], 'days' => $pdmForm('air-pendingin', 'tanggal')],
                ['match' => ['pelumas'], 'days' => fn (): array => $this->unionDayLists(
                    $dated(HarLubeQuality::class, 'test_date')(),
                    $pdmForm('pelumas', 'tanggal')(),
                )],
                ['match' => ['vibrasi'], 'days' => fn (): array => $this->unionDayLists(
                    $dated(HarVibration::class, 'test_date')(),
                    $pdmForm('vibrasi', 'tanggal_ukur')(),
                )],
                ['match' => ['aplikasi'], 'days' => $aplikasi],
                ['match' => ['tekanan pembakaran'], 'days' => $dated(HarCombustionPressure::class, 'test_date')],
                ['match' => ['arus elmot', 'arus motor'], 'days' => $dated(HarMotorCurrent::class, 'test_date')],
                ['match' => ['baterai', 'battery'], 'days' => $dated(HarBatteryVoltage::class, 'test_date')],
                ['match' => ['patrol'], 'days' => fn (): array => $this->unionDayLists(
                    $pdmForm('patrol-check-pdm', 'tanggal')(),
                    $pdmForm('checklist-patrol-check', 'tanggal_patroli')(),
                )],
                ['match' => $material, 'days' => $saved(PdmFormDocument::class, ['form' => 'kontrol-material'])],
                ['match' => ['permit to work', ' ptw '], 'days' => $ptw($dated(PdmPermitToWork::class, 'tanggal'))],
                ['match' => ['sampel'], 'days' => fn (): array => $this->pdmSampleDays($unitId, $year, $month)],
                ['match' => ['hasil pemeriksaan'], 'days' => $dated(PdmLaporanKegiatan::class, 'activity_date')],
                ['match' => $ik, 'days' => $dated(PdmInstruksiKerja::class, 'tanggal')],
            ],
            'logistik' => [
                ['match' => $meeting, 'days' => $logistik('meeting', 'D')],
                ['match' => [' 5s ', ' 5r ', ' 5s5r '], 'days' => fn (): array => $this->logistikSyncedDays('5s5r', $unitId, $year, $month)],
                ['match' => ['patrol'], 'days' => $logistik('patrol-check', 'N', 'T')],
                ['match' => ['aplikasi'], 'days' => $logistik('input-aplikasi', 'D')],
                ['match' => ['inventarisasi'], 'days' => $logistik('inventarisasi', 'D')],
                ['match' => ['inventaris lainnya'], 'days' => $saved(LogistikFormRow::class, ['form' => 'inventaris-lainnya'])],
                ['match' => $material, 'except' => ['inventarisasi'], 'days' => $saved(LogistikFormRow::class, ['form' => 'peralatan'])],
                ['match' => ['unsafe'], 'days' => $saved(LogistikFormRow::class, ['form' => 'unsafe'])],
                ['match' => ['permit to work', ' ptw '], 'days' => $ptw(fn (): array => $this->daysFromDates(
                    LogistikFormRow::query()->where('unit_id', $unitId)->where('form', 'permit-to-work')->where('year', $year)->where('month', $month)->get(['data'])->pluck('data.tanggal')->all(),
                    $year,
                    $month,
                ))],
                ['match' => $ik, 'days' => $dated(LogistikInstruksiKerja::class, 'tanggal')],
            ],
            default => [],
        };
    }

    /**
     * Days a Logistik sheet carries one of the codes (a rencana alone is not realisasi).
     *
     * @param  list<string>  $codes
     * @return list<int>
     */
    private function logistikCodeDays(string $jadwal, array $codes, int $unitId, int $year, int $month): array
    {
        return $this->unionDayLists(
            ...LogistikJadwalRow::query()
                ->where('unit_id', $unitId)->where('jadwal', $jadwal)->where('year', $year)->where('month', $month)
                ->get(['days'])
                ->map(fn (LogistikJadwalRow $row): array => array_keys(array_filter((array) $row->days, fn ($code): bool => in_array($code, $codes, true))))
                ->all(),
        );
    }

    /**
     * Days of a PdM form: the date in its header, and in its rows.
     *
     * @return list<int>
     */
    private function pdmFormDays(string $form, string $field, int $unitId, int $year, int $month): array
    {
        $documents = PdmFormDocument::query()
            ->where('unit_id', $unitId)->where('form', $form)->where('year', $year)->where('month', $month)
            ->with('items')->get();

        return $this->daysFromDates([
            ...$documents->pluck('subject')->all(),
            ...$documents->pluck("header.{$field}")->all(),
            ...$documents->flatMap->items->pluck("data.{$field}")->all(),
        ], $year, $month);
    }

    /**
     * Days a PdM sample was taken or sent.
     *
     * @return list<int>
     */
    private function pdmSampleDays(int $unitId, int $year, int $month): array
    {
        $items = PdmSampleMonitoring::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)->with('items')->get()->flatMap->items;

        return $this->daysFromDates([
            ...$items->pluck('data.tanggal_pengambilan')->all(),
            ...$items->pluck('data.tanggal_pengiriman')->all(),
        ], $year, $month);
    }

    /**
     * Typed `Y-m-d` dates that fall in the period; anything else is skipped.
     *
     * @param  array<int, mixed>  $dates
     * @return list<int>
     */
    private function daysFromDates(array $dates, int $year, int $month): array
    {
        $prefix = sprintf('%04d-%02d-', $year, $month);

        return self::mergeDays([], array_map(
            fn ($date): int => is_string($date) && str_starts_with($date, $prefix) ? (int) substr($date, 8, 2) : 0,
            array_values($dates),
        ));
    }

    /**
     * Distinct days in the month where PdM Checklist 5S5R was recorded.
     *
     * @return list<int>
     */
    public function pdm5s5rDays(int $unitId, int $year, int $month): array
    {
        $docs = PdmFormDocument::query()
            ->where('unit_id', $unitId)
            ->where('form', 'checklist-5s5r')
            ->where('year', $year)
            ->where('month', $month)
            ->get(['subject', 'header', 'updated_at']);

        $prefix = sprintf('%04d-%02d-', $year, $month);
        $daySet = [];
        foreach ($docs as $doc) {
            $subject = trim((string) $doc->subject);
            if (str_starts_with($subject, $prefix) && preg_match('/^\d{4}-\d{2}-(\d{2})$/', $subject, $matches)) {
                $daySet[(int) $matches[1]] = true;

                continue;
            }

            $headerDate = trim((string) ($doc->header['tanggal'] ?? ''));
            if ($headerDate !== '') {
                try {
                    $parsed = Carbon::parse($headerDate);
                    if ((int) $parsed->year === $year && (int) $parsed->month === $month) {
                        $daySet[(int) $parsed->day] = true;

                        continue;
                    }
                } catch (\Throwable) {
                    // Fallback to updated_at below.
                }
            }

            if ($doc->updated_at !== null) {
                $local = $doc->updated_at->copy()->timezone(PresenceRecorder::TIMEZONE);
                if ((int) $local->year === $year && (int) $local->month === $month) {
                    $daySet[(int) $local->day] = true;
                }
            }
        }

        $days = array_keys($daySet);
        sort($days);

        return $days;
    }

    /**
     * Distinct days in the month where the backing Logistik input sheet was recorded.
     *
     * @return list<int>
     */
    public function logistikSyncedDays(string $jadwal, int $unitId, int $year, int $month): array
    {
        $inputKey = match ($jadwal) {
            '5s5r' => 'inspeksi-5s5r',
            'piket-patrol-check' => 'patrol-check',
            default => null,
        };

        if ($inputKey === null) {
            return [];
        }

        $rows = LogistikJadwalRow::query()
            ->where('unit_id', $unitId)
            ->where('jadwal', $inputKey)
            ->where('year', $year)
            ->where('month', $month)
            ->get(['days', 'updated_at']);

        $daySet = [];
        foreach ($rows as $row) {
            $hasExplicitDay = false;
            foreach ((array) ($row->days ?? []) as $dayKey => $value) {
                $day = (int) $dayKey;
                if ($day >= 1 && $day <= 31 && $value !== null && trim((string) $value) !== '') {
                    $daySet[$day] = true;
                    $hasExplicitDay = true;
                }
            }

            if (! $hasExplicitDay && $jadwal === '5s5r' && $row->updated_at !== null) {
                $local = $row->updated_at->copy()->timezone(PresenceRecorder::TIMEZONE);
                if ((int) $local->year === $year && (int) $local->month === $month) {
                    $daySet[(int) $local->day] = true;
                }
            }
        }

        $days = array_keys($daySet);
        sort($days);

        return $days;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  list<int>  $absensiDays
     * @param  list<int>  $ptwDays
     * @return array<int, list<int>>
     */
    private function operasiKegiatanDays(
        int $unitId,
        int $year,
        int $month,
        array $rows,
        array $absensiDays,
        array $ptwDays,
    ): array {
        $s5rDays = $this->unionDayLists(
            $this->distinctDayColumn(OperasiProgram5s5rItem::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)),
            $this->distinctDayColumn(OperasiProgram5s5rEvidence::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)),
        );
        $patrolDays = $this->operasiPatrolDays($unitId, $year, $month);
        $mutasiDays = $this->operasiMeetingShiftDaysByPeriod($unitId, $year, $month)['all'];
        $flmDays = $this->operasiFlmDays($unitId, $year, $month);
        $logsheetDays = $this->distinctDateDays(OperatorLogsheet::query()->where('unit_id', $unitId), 'log_date', $year, $month);
        $logsheetDays = [...$logsheetDays, ...$this->restingLogsheetDays($unitId, $year, $month)];
        $inventarisDays = $this->operasiInventarisDays($unitId, $year, $month);

        $result = [];
        foreach ($rows as $idx => $row) {
            $text = strtolower(trim((string) ($row['kegiatan'] ?? '')));
            $days = [];

            if (str_contains($text, 'absensi')) {
                $days = [...$days, ...$absensiDays];
            }
            if ($this->containsAny($text, ['permit to work', 'ptw'])) {
                $days = [...$days, ...$ptwDays];
            }
            if ($this->containsAny($text, ['5s', '5r'])) {
                $days = [...$days, ...$s5rDays];
            }
            if ($this->containsAny($text, ['patrol', 'patroli'])) {
                $days = [...$days, ...$patrolDays];
            }
            if ($this->containsAny($text, ['mutasi', 'serah terima', 'meeting shift'])) {
                $days = [...$days, ...$mutasiDays];
            }
            if ($this->containsAny($text, ['flm', 'first line'])) {
                $days = [...$days, ...$flmDays];
            }
            if (str_contains($text, 'logsheet')) {
                $days = [...$days, ...$logsheetDays];
            }
            if ($this->containsAny($text, ['inventarisasi', 'material'])) {
                $days = [...$days, ...$inventarisDays];
            }

            $result[(int) $idx] = self::mergeDays([], $days);
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  list<int>  $absensiDays
     * @param  list<int>  $ptwDays
     * @return array<int, list<int>>
     */
    private function harKegiatanDays(
        int $unitId,
        int $year,
        int $month,
        array $rows,
        array $absensiDays,
        array $ptwDays,
    ): array {
        $s5rDays = $this->har5s5rDays($unitId, $year, $month);
        $meetingDays = $this->harMeetingDays($unitId, $year, $month);
        $patrolDays = $this->harPatrolAnyDays($unitId, $year, $month);
        $materialDays = $this->daysFromTimestampsInPeriod(
            HarMaterialPeralatan::query()
                ->where('unit_id', $unitId)
                ->where('year', $year)
                ->where('month', $month)
                ->whereNotNull('checked_at')
                ->pluck('checked_at'),
            $year,
            $month,
        );
        $batteryDays = $this->distinctDateDays(HarBatteryVoltage::query()->where('unit_id', $unitId), 'test_date', $year, $month);
        $vibrationDays = $this->distinctDateDays(HarVibration::query()->where('unit_id', $unitId), 'test_date', $year, $month);
        $gangguanDays = $this->distinctDateDays(HarLaporanGangguan::query()->where('unit_id', $unitId), 'tanggal_laporan', $year, $month);

        $result = [];
        foreach ($rows as $idx => $row) {
            $text = strtolower(trim((string) ($row['kegiatan'] ?? '')));
            $days = [];

            if (str_contains($text, 'absensi')) {
                $days = [...$days, ...$absensiDays];
            }
            if ($this->containsAny($text, ['permit to work', 'ptw'])) {
                $days = [...$days, ...$ptwDays];
            }
            if ($this->containsAny($text, ['5s', '5r'])) {
                $days = [...$days, ...$s5rDays];
            }
            if ($this->containsAny($text, ['daily meeting', 'safety breefing', 'safety briefing', 'meeting pemeliharaan'])) {
                $days = [...$days, ...$meetingDays];
            }
            if ($this->containsAny($text, ['patrol', 'patroli'])) {
                $days = [...$days, ...$patrolDays];
            }
            if ($this->containsAny($text, ['material', 'peralatan', 'inventarisasi'])) {
                $days = [...$days, ...$materialDays];
            }
            if (str_contains($text, 'battery')) {
                $days = [...$days, ...$batteryDays];
            }
            if (str_contains($text, 'vibrasi')) {
                $days = [...$days, ...$vibrationDays];
            }
            if (str_contains($text, 'gangguan')) {
                $days = [...$days, ...$gangguanDays];
            }

            $result[(int) $idx] = self::mergeDays([], $days);
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  list<int>  $absensiDays
     * @param  list<int>  $ptwDays
     * @return array<int, list<int>>
     */
    private function k3KegiatanDays(
        int $unitId,
        int $year,
        int $month,
        array $rows,
        array $absensiDays,
        array $ptwDays,
    ): array {
        $byTopic = $this->k3DaysForRows($unitId, $year, $month, $rows);
        $result = [];

        foreach ($rows as $idx => $row) {
            $text = strtolower(trim((string) ($row['kegiatan'] ?? '')));
            $days = $byTopic[(int) $idx] ?? [];

            if (str_contains($text, 'absensi')) {
                $days = [...$days, ...$absensiDays];
            }
            if ($this->containsAny($text, ['permit to work', 'ptw'])) {
                $days = [...$days, ...$ptwDays];
            }

            $result[(int) $idx] = self::mergeDays([], $days);
        }

        return $result;
    }

    /**
     * Load distinct input days for each K3 topic once per unit/period.
     *
     * @return array{
     *     apar: list<int>,
     *     hydrant: list<int>,
     *     alarm: list<int>,
     *     limbah: list<int>,
     *     patrol: list<int>,
     *     inspection: list<int>,
     *     p3k: list<int>,
     *     rambu: list<int>,
     *     emergency: list<int>,
     *     kondisi: list<int>,
     *     5s5r: list<int>,
     * }
     */
    private function k3Signals(int $unitId, int $year, int $month): array
    {
        $p3kTimestamps = K3FormulirRecord::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->where('form', 'like', '%p3k%')
            ->pluck('updated_at');

        $rambuTimestamps = K3RambuInspection::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->pluck('updated_at');

        $emergencyTimestamps = K3EmergencyFacilityCheck::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->pluck('updated_at');

        $kondisiTimestamps = K3KondisiK3::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->pluck('updated_at');

        $s5rDays = $this->unionDayLists(
            $this->distinctDayColumn(OperasiProgram5s5rItem::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)),
            $this->distinctDayColumn(OperasiProgram5s5rEvidence::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)),
            $this->distinctDayColumn(HarProgram5s5rItem::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)),
            $this->distinctDayColumn(HarProgram5s5rEvidence::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)),
            $this->distinctDayColumn(K3Program5s5rItem::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)),
            $this->distinctDayColumn(K3Program5s5rEvidence::query()->where('unit_id', $unitId)->where('year', $year)->where('month', $month)),
        );

        return [
            'apar' => $this->distinctDateDays(FireExtinguisherCheck::query()->where('unit_id', $unitId), 'tgl_periksa', $year, $month),
            'hydrant' => $this->distinctDateDays(K3HydrantInspection::query()->where('unit_id', $unitId), 'tanggal', $year, $month),
            'alarm' => $this->distinctDateDays(K3FireAlarmInspection::query()->where('unit_id', $unitId), 'tanggal_periksa', $year, $month),
            'limbah' => $this->distinctDateDays(K3AirLimbah::query()->where('unit_id', $unitId), 'tanggal', $year, $month),
            'patrol' => $this->distinctDateDays(SecurityPatrol::query()->where('unit_id', $unitId)->where('total_scan', '>', 0), 'patrol_date', $year, $month),
            'inspection' => $this->distinctDateDays(Inspection::query()->where('unit_id', $unitId), 'inspection_date', $year, $month),
            'p3k' => $this->daysFromTimestampsInPeriod($p3kTimestamps, $year, $month),
            'rambu' => $this->daysFromTimestampsInPeriod($rambuTimestamps, $year, $month),
            'emergency' => $this->daysFromTimestampsInPeriod($emergencyTimestamps, $year, $month),
            'kondisi' => $this->daysFromTimestampsInPeriod($kondisiTimestamps, $year, $month),
            '5s5r' => $s5rDays,
        ];
    }

    /**
     * @param  array<string, list<int>>  $signals
     * @return list<int>|null
     */
    private function matchK3Topics(string $text, array $signals): ?array
    {
        if ($text === '') {
            return null;
        }

        $matched = [];
        $hadTopic = false;

        if ($this->containsAny($text, ['5s', '5r', 'housekeeping'])) {
            $matched = [...$matched, ...$signals['5s5r']];
            $hadTopic = true;
        }
        if ($this->containsAny($text, ['apar', 'apab', 'apat'])) {
            $matched = [...$matched, ...$signals['apar']];
            $hadTopic = true;
        }
        if (str_contains($text, 'fire fighting')) {
            $matched = [...$matched, ...$signals['apar'], ...$signals['hydrant'], ...$signals['alarm']];
            $hadTopic = true;
        }
        if ($this->containsAny($text, ['hydrant', 'hidran'])) {
            $matched = [...$matched, ...$signals['hydrant']];
            $hadTopic = true;
        }
        if (str_contains($text, 'alarm')) {
            $matched = [...$matched, ...$signals['alarm']];
            $hadTopic = true;
        }
        if ($this->containsAny($text, ['oil trap', 'kanal', 'lb3', 'limbah', 'saluran', 'drainase', 'lingkungan'])) {
            $matched = [...$matched, ...$signals['limbah']];
            $hadTopic = true;
        }
        if (str_contains($text, 'p3k')) {
            $matched = [...$matched, ...$signals['p3k']];
            $hadTopic = true;
        }
        if (str_contains($text, 'rambu')) {
            $matched = [...$matched, ...$signals['rambu']];
            $hadTopic = true;
        }
        if ($this->containsAny($text, ['tanggap darurat', 'emergency'])) {
            $matched = [...$matched, ...$signals['emergency']];
            $hadTopic = true;
        }
        if ($this->containsAny($text, ['patrol', 'patroli'])) {
            $matched = [...$matched, ...$signals['patrol']];
            $hadTopic = true;
        }
        if (str_contains($text, 'inspeksi')) {
            $matched = [...$matched, ...$signals['inspection']];
            $hadTopic = true;
        }
        if ($this->containsAny($text, ['unsafe', 'temuan'])) {
            $matched = [...$matched, ...$signals['kondisi']];
            $hadTopic = true;
        }

        if (! $hadTopic) {
            return null;
        }

        return self::mergeDays([], $matched);
    }

    /**
     * @return list<int>
     */
    private function operasiPatrolDays(int $unitId, int $year, int $month): array
    {
        $sheets = OperasiPatrolCheckMesin::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->get(['id', 'shift_pagi', 'shift_sore', 'shift_malam']);

        if ($sheets->isEmpty()) {
            return [];
        }

        $daySet = [];
        foreach ($sheets as $sheet) {
            foreach (['shift_pagi', 'shift_sore', 'shift_malam'] as $col) {
                foreach ((array) ($sheet->{$col} ?? []) as $dayKey => $value) {
                    $day = (int) $dayKey;
                    if ($day >= 1 && $day <= 31 && trim((string) $value) !== '') {
                        $daySet[$day] = true;
                    }
                }
            }
        }

        $entryDates = OperasiPatrolCheckEntry::query()
            ->whereIn('patrol_check_mesin_id', $sheets->pluck('id'))
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', $month)
            ->pluck('tanggal');

        foreach ($entryDates as $date) {
            if ($date instanceof CarbonInterface) {
                $daySet[(int) $date->day] = true;
            } elseif ($date !== null) {
                $daySet[(int) Carbon::parse((string) $date)->day] = true;
            }
        }

        $days = array_keys($daySet);
        sort($days);

        return $days;
    }

    /**
     * @return list<int>
     */
    private function harPatrolAnyDays(int $unitId, int $year, int $month): array
    {
        $daySet = [];

        $lembarRows = HarLembarRow::query()
            ->where('unit_id', $unitId)
            ->where('lembar', 'patrol-check-pemeliharaan')
            ->where('year', $year)
            ->where('month', $month)
            ->get(['cells']);

        foreach ($lembarRows as $lembarRow) {
            foreach ((array) ($lembarRow->cells['main'] ?? []) as $dayKey => $value) {
                $day = (int) $dayKey;
                if ($day >= 1 && $day <= 31 && $value !== null && trim((string) $value) !== '') {
                    $daySet[$day] = true;
                }
            }
        }

        $readingDays = HarPatrolCheckReading::query()
            ->where('unit_id', $unitId)
            ->where('year', $year)
            ->where('month', $month)
            ->pluck('day');

        foreach ($readingDays as $day) {
            $d = (int) $day;
            if ($d >= 1 && $d <= 31) {
                $daySet[$d] = true;
            }
        }

        $days = array_keys($daySet);
        sort($days);

        return $days;
    }

    /**
     * Days every active machine of the unit stayed standby / out since its last
     * status: there was no logsheet to fill (user, 2026-12-23).
     *
     * @return list<int>
     */
    private function restingLogsheetDays(int $unitId, int $year, int $month): array
    {
        $machineIds = Machine::query()->where('unit_id', $unitId)->where('is_active', true)->pluck('id')->all();
        $start = Carbon::create($year, $month, 1);
        $resting = app(LogsheetMachineHours::class)->carriedDays($machineIds, $start->toDateString(), $start->copy()->endOfMonth()->toDateString())['resting'];
        if ($machineIds === [] || count($resting) < count($machineIds)) {
            return [];
        }

        return array_map(fn (string $date): int => (int) substr($date, 8, 2), array_keys(array_intersect_key(...array_values($resting))));
    }

    /**
     * @param  Builder<Model>  $query
     * @return list<int>
     */
    private function distinctDateDays(Builder $query, string $column, int $year, int $month): array
    {
        $dates = $query
            ->whereYear($column, $year)
            ->whereMonth($column, $month)
            ->pluck($column);

        $daySet = [];
        foreach ($dates as $date) {
            if ($date instanceof CarbonInterface) {
                $daySet[(int) $date->day] = true;
            } elseif ($date !== null) {
                $daySet[(int) Carbon::parse((string) $date)->day] = true;
            }
        }

        $days = array_keys($daySet);
        sort($days);

        return $days;
    }

    /**
     * @param  Builder<Model>  $query
     * @return list<int>
     */
    private function distinctDayColumn(Builder $query): array
    {
        return $query->distinct()->pluck('day')
            ->map(fn ($day): int => (int) $day)
            ->filter(fn (int $day): bool => $day >= 1 && $day <= 31)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, mixed>  $timestamps
     * @return list<int>
     */
    private function daysFromTimestampsInPeriod(Collection $timestamps, int $year, int $month): array
    {
        $daySet = [];
        foreach ($timestamps as $ts) {
            if ($ts === null) {
                continue;
            }
            $carbon = $ts instanceof CarbonInterface
                ? $ts->copy()
                : Carbon::parse((string) $ts);
            $local = $carbon->timezone(PresenceRecorder::TIMEZONE);
            if ((int) $local->year === $year && (int) $local->month === $month) {
                $daySet[(int) $local->day] = true;
            }
        }

        $days = array_keys($daySet);
        sort($days);

        return $days;
    }

    /**
     * @param  list<int>  ...$lists
     * @return list<int>
     */
    private function unionDayLists(array ...$lists): array
    {
        $all = [];
        foreach ($lists as $list) {
            foreach ($list as $day) {
                $all[] = (int) $day;
            }
        }

        return self::mergeDays([], $all);
    }

    /**
     * @param  list<string>  $needles
     */
    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
