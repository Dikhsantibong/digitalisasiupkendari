<?php

namespace App\Services\Monitoring;

use App\Enums\AttendanceRequestStatus;
use App\Enums\AttendanceRequestType;
use App\Enums\PermissionName;
use App\Enums\ScheduleGroupType;
use App\Models\AttendanceCode;
use App\Models\AttendanceRequest;
use App\Models\EmployeePresence;
use App\Models\HarJadwalPatrolCheck;
use App\Models\HarLaporanGangguan;
use App\Models\K3PatrolCheckJadwal;
use App\Models\KondisiAbnormal;
use App\Models\OperasiFlmJadwal;
use App\Models\OperasiFlmMonitoring;
use App\Models\OperasiPatrolCheckJadwal;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\PdmJadwalPatrolCheck;
use App\Models\SecurityPatrol;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\Operasi\PatrolCheckJadwalSync;
use App\Services\Operator\AttendanceCalculator;
use App\Services\Operator\AttendanceRoster;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Operational monitoring read models (Kehadiran / Sakit / Tukar Shift,
 * Patrol Check, FLM, and Abnormal / Gangguan) for Super Admin, Project Leader,
 * Koordinator bidang, and Team Leader bidang within their unit & module scope.
 */
class OperationalMonitoring
{
    public function __construct(
        private readonly AttendanceRoster $roster,
        private readonly AttendanceCalculator $calculator,
        private readonly PatrolCheckJadwalSync $patrolSync,
        private readonly ModuleAccess $access,
        private readonly LogsheetMonitoring $logsheetMonitoring,
    ) {}

    /**
     * Lightweight overview counters shown on Ringkasan Monitoring (`/monitoring`).
     *
     * @param  Collection<int, Unit>  $units
     * @return array<string, mixed>
     */
    public function overview(Collection $units, int $month, int $year, User $user): array
    {
        $caps = $this->access->capabilities($user);
        $areas = $this->access->areas($user);
        $attendance = $this->attendance($units, $month, $year);

        $logsheet = $caps['logsheet']
            ? $this->logsheetMonitoring->summary($units, $month, $year)
            : null;

        $patrol = null;
        if ($caps['patrol_check']) {
            $patrolData = $this->patrolCheck($units, $month, $year, $user->isSuperAdmin() ? array_keys(ModuleAccess::AREAS) : $areas);
            $patrol = $patrolData['summary'];
        }

        $flm = null;
        if ($caps['flm']) {
            $flmData = $this->flm($units, $month, $year, $user);
            $flm = $flmData['summary'];
        }

        $abnormal = null;
        if ($caps['abnormal']) {
            $includeLh05 = $user->isSuperAdmin() || $this->access->hasArea($user, 'pemeliharaan');
            $abnormalData = $this->abnormal($units, $month, $year, $user, $includeLh05);
            $abnormal = $abnormalData['summary'];
        }

        return [
            'attendance' => $attendance['summary'],
            'logsheet' => $logsheet,
            'patrol_check' => $patrol,
            'flm' => $flm,
            'abnormal' => $abnormal,
        ];
    }

    /**
     * Attendance recap + Sakit, Izin, Cuti, Alpha & Tukar Shift requests.
     *
     * @param  Collection<int, Unit>  $units
     * @return array{
     *     summary: array{
     *         total_employees: int,
     *         hadir: int,
     *         terlambat: int,
     *         tidak_hadir: int,
     *         jadwal_kerja: int,
     *         percent: int|null,
     *         sakit: int,
     *         izin: int,
     *         cuti: int,
     *         alpha: int,
     *         tukar_shift: int,
     *         pending_requests: int
     *     },
     *     employees: list<array<string, mixed>>,
     *     requests: list<array<string, mixed>>
     * }
     */
    public function attendance(Collection $units, int $month, int $year): array
    {
        $unitIds = $units->pluck('id')->all();
        $today = Carbon::now(PresenceRecorder::TIMEZONE)->toDateString();
        $monthStart = Carbon::create($year, $month, 1)->toDateString();
        $monthEnd = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $codes = AttendanceCode::query()->where('is_active', true)->get()->keyBy('id');
        $schedulesByUnit = WorkSchedule::query()
            ->with('entries')
            ->whereIn('unit_id', $unitIds)
            ->where('year', $year)
            ->where('month', $month)
            ->get()
            ->groupBy('unit_id');

        $presencesByUnit = EmployeePresence::query()
            ->whereIn('unit_id', $unitIds)
            ->whereDate('work_date', '>=', $monthStart)
            ->whereDate('work_date', '<=', $monthEnd)
            ->get()
            ->groupBy('unit_id');

        $requests = $unitIds === [] ? collect() : AttendanceRequest::query()
            ->with(['unit:id,name', 'employee:id,name,nip,position,regu', 'substitute:id,name,regu', 'decider:id,name'])
            ->whereIn('unit_id', $unitIds)
            ->whereDate('start_date', '<=', $monthEnd)
            ->whereDate('end_date', '>=', $monthStart)
            ->orderByDesc('created_at')
            ->get();

        $tukarByEmployee = [];
        $pendingRequests = 0;
        $requestRows = [];

        foreach ($requests as $req) {
            if ($req->status->isPending()) {
                $pendingRequests++;
            }

            if ($req->type === AttendanceRequestType::TukarShift && $req->status === AttendanceRequestStatus::Disetujui) {
                $tukarByEmployee[$req->employee_id] = ($tukarByEmployee[$req->employee_id] ?? 0) + 1;
            }

            $requestRows[] = [
                'id' => $req->id,
                'unit_id' => $req->unit_id,
                'unit_name' => $req->unit?->name ?? '—',
                'employee_name' => $req->employee?->name ?? '—',
                'regu' => $req->employee?->regu,
                'position' => $req->employee?->position,
                'type' => $req->type->value,
                'type_label' => $req->type->label(),
                'status' => $req->status->value,
                'status_label' => $req->status->label(),
                'status_tone' => $req->status->tone(),
                'start_date' => $req->start_date->toDateString(),
                'end_date' => $req->end_date->toDateString(),
                'swap_date' => $req->swap_date?->toDateString(),
                'substitute_name' => $req->substitute?->name,
                'substitute_regu' => $req->substitute?->regu,
                'reason' => $req->reason,
                'decider_name' => $req->decider?->name,
                'decided_at' => $req->decided_at?->toIso8601String(),
                'url' => route('operator.pengajuan.index', ['unit_id' => $req->unit_id], false),
            ];
        }

        $employeeRows = [];
        $totals = [
            'hadir' => 0,
            'terlambat' => 0,
            'tidak_hadir' => 0,
            'jadwal_kerja' => 0,
            'sakit' => 0,
            'izin' => 0,
            'cuti' => 0,
            'alpha' => 0,
            'tukar_shift' => 0,
        ];

        foreach ($units as $unit) {
            $unitPresences = $presencesByUnit->get($unit->id, collect());
            $unitSchedules = $schedulesByUnit->get($unit->id, collect());
            $entries = $unitSchedules->flatMap->entries;
            $summaryMap = $this->calculator->summarise($entries, $codes, $unitPresences, $today)['per_employee'];

            foreach (ScheduleGroupType::cases() as $group) {
                foreach ($this->roster->employees($unit, $group) as $employee) {
                    $stats = $summaryMap[$employee->id] ?? [
                        'counts' => [],
                        'hadir' => 0,
                        'terlambat' => 0,
                        'tidak_hadir' => 0,
                        'jadwal_kerja' => 0,
                        'di_luar_jadwal' => 0,
                        'percent' => null,
                    ];

                    $counts = $stats['counts'];
                    $sakit = (int) ($counts['SKT'] ?? 0);
                    $izin = (int) ($counts['I'] ?? 0);
                    $cuti = (int) ($counts['C'] ?? 0);
                    $alpha = (int) ($counts['A'] ?? 0);
                    $tukar = (int) ($tukarByEmployee[$employee->id] ?? 0);

                    $totals['hadir'] += (int) $stats['hadir'];
                    $totals['terlambat'] += (int) $stats['terlambat'];
                    $totals['tidak_hadir'] += (int) $stats['tidak_hadir'];
                    $totals['jadwal_kerja'] += (int) $stats['jadwal_kerja'];
                    $totals['sakit'] += $sakit;
                    $totals['izin'] += $izin;
                    $totals['cuti'] += $cuti;
                    $totals['alpha'] += $alpha;
                    $totals['tukar_shift'] += $tukar;

                    $employeeRows[] = [
                        'id' => $employee->id,
                        'unit_id' => $unit->id,
                        'unit_name' => $unit->name,
                        'name' => $employee->name,
                        'nip' => $employee->nip,
                        'position' => $employee->position,
                        'regu' => $employee->regu,
                        'group' => $group->value,
                        'group_label' => $group === ScheduleGroupType::Shift ? 'Kerja Shift' : 'Non Shift',
                        'hadir' => (int) $stats['hadir'],
                        'terlambat' => (int) $stats['terlambat'],
                        'tidak_hadir' => (int) $stats['tidak_hadir'],
                        'jadwal_kerja' => (int) $stats['jadwal_kerja'],
                        'sakit' => $sakit,
                        'izin' => $izin,
                        'cuti' => $cuti,
                        'alpha' => $alpha,
                        'tukar_shift' => $tukar,
                        'percent' => $stats['percent'] !== null ? (int) round($stats['percent'] * 100) : null,
                        'schedule_url' => route('operator.absensi.index', ['unit_id' => $unit->id, 'month' => $month, 'year' => $year], false),
                    ];
                }
            }
        }

        // Attended scheduled shifts divided by total due working shifts.
        $dueAttended = max(0, $totals['jadwal_kerja'] - $totals['tidak_hadir']);
        $overallPercent = $totals['jadwal_kerja'] > 0
            ? (int) round(($dueAttended / $totals['jadwal_kerja']) * 100)
            : null;

        return [
            'summary' => [
                'total_employees' => count($employeeRows),
                ...$totals,
                'percent' => $overallPercent,
                'pending_requests' => $pendingRequests,
            ],
            'employees' => $employeeRows,
            'requests' => $requestRows,
        ];
    }

    /**
     * Patrol Check monitoring scoped to the user's module areas.
     *
     * @param  Collection<int, Unit>  $units
     * @param  list<string>  $areas
     * @return array<string, mixed>
     */
    public function patrolCheck(Collection $units, int $month, int $year, array $areas): array
    {
        $unitIds = $units->pluck('id')->all();
        $unitNames = $units->pluck('name', 'id');

        $totalPlanned = 0;
        $totalDone = 0;
        $findingsCount = 0;
        $sections = [];

        if (in_array('operasi', $areas, true)) {
            $operasiData = $this->operasiPatrol($units, $month, $year);
            $totalPlanned += $operasiData['planned'];
            $totalDone += $operasiData['done'];
            $findingsCount += count($operasiData['findings']);
            $sections['operasi'] = $operasiData;
        }

        if (in_array('pemeliharaan', $areas, true)) {
            $harData = $this->harPatrol($unitIds, $unitNames, $month, $year);
            $totalPlanned += $harData['planned'];
            $totalDone += $harData['done'];
            $sections['pemeliharaan'] = $harData;
        }

        if (in_array('k3', $areas, true)) {
            $k3Data = $this->k3Patrol($unitIds, $unitNames, $month, $year);
            $totalPlanned += $k3Data['planned'];
            $totalDone += $k3Data['done'];
            $sections['k3'] = $k3Data;
        }

        if (in_array('pdm', $areas, true)) {
            $pdmData = $this->pdmPatrol($unitIds, $unitNames, $month, $year);
            $totalPlanned += $pdmData['planned'];
            $sections['pdm'] = $pdmData;
        }

        return [
            'summary' => [
                'planned' => $totalPlanned,
                'done' => $totalDone,
                'percent' => $totalPlanned > 0 ? (int) round(($totalDone / $totalPlanned) * 100) : null,
                'abnormal_findings' => $findingsCount,
                'areas' => array_keys($sections),
            ],
            'sections' => $sections,
        ];
    }

    /**
     * FLM Monitoring & Schedule compliance for Operasi + Pemeliharaan roles.
     *
     * @param  Collection<int, Unit>  $units
     * @return array<string, mixed>
     */
    public function flm(Collection $units, int $month, int $year, User $user): array
    {
        $unitIds = $units->pluck('id')->all();
        $routeName = ($user->hasPermissionTo(PermissionName::HarInputView) && ! $user->hasPermissionTo(PermissionName::OperasiInputView))
            ? 'har.flm-operasi.index'
            : 'operasi.input.flm-monitoring.index';

        $rows = $unitIds === [] ? collect() : OperasiFlmMonitoring::query()
            ->with('unit:id,name')
            ->whereIn('unit_id', $unitIds)
            ->where('year', $year)
            ->where('month', $month)
            ->orderByDesc('tanggal')
            ->orderBy('no_urut')
            ->get();

        $now = Carbon::now(PresenceRecorder::TIMEZONE);
        $open = 0;
        $openOverdue = 0;
        $close = 0;
        $rutin = 0;
        $nonRutin = 0;
        $fromPatrol = 0;
        $items = [];

        foreach ($rows as $row) {
            $isOpen = $row->status !== 'close';
            $daysOpen = $row->openDays($now);

            if ($isOpen) {
                $open++;
                if ($daysOpen !== null && $daysOpen >= 3) {
                    $openOverdue++;
                }
            } else {
                $close++;
            }

            if ($row->kategori === OperasiFlmMonitoring::KATEGORI_NON_RUTIN) {
                $nonRutin++;
            } else {
                $rutin++;
            }

            if ($row->source_key !== null) {
                $fromPatrol++;
            }

            $items[] = [
                'id' => $row->id,
                'unit_id' => $row->unit_id,
                'unit_name' => $row->unit?->name ?? '—',
                'tanggal' => $row->tanggal?->toDateString(),
                'jam' => $row->jam,
                'mesin' => $row->mesin ?? '—',
                'masalah' => $row->masalah ?? '—',
                'tindakan' => array_values(array_map(
                    fn (string $key): string => OperasiFlmMonitoring::KONDISI_AWAL[$key] ?? $key,
                    (array) ($row->kondisi_awal ?? []),
                )),
                'kondisi_akhir' => $row->kondisi_akhir,
                'catatan' => $row->catatan,
                'status' => $row->status,
                'open_days' => $daysOpen,
                'kategori' => $row->kategori,
                'kategori_label' => OperasiFlmMonitoring::KATEGORI_LABELS[$row->kategori] ?? $row->kategori,
                'from_patrol' => $row->source_key !== null,
                'reporter_name' => $row->reporter_name,
                'reporter_shift' => $row->reporter_shift,
                'closed_by_name' => $row->closed_by_name,
                'url' => route($routeName, ['unit_id' => $row->unit_id, 'month' => $month, 'year' => $year], false),
            ];
        }

        // Jadwal FLM planned vs realisasi shifts.
        $jadwalRows = $unitIds === [] ? collect() : OperasiFlmJadwal::query()
            ->whereIn('unit_id', $unitIds)
            ->where('year', $year)
            ->where('month', $month)
            ->get();

        $jadwalPlanned = 0;
        $jadwalDone = 0;

        foreach ($jadwalRows as $jRow) {
            $count = count(array_filter((array) ($jRow->days ?? []), fn ($v): bool => trim((string) $v) !== ''));
            if ($jRow->row_type === 'realisasi') {
                $jadwalDone += $count;
            } elseif ($jRow->row_type === 'shift') {
                $jadwalPlanned += $count;
            }
        }

        return [
            'summary' => [
                'total' => count($items),
                'open' => $open,
                'open_overdue' => $openOverdue,
                'close' => $close,
                'rutin' => $rutin,
                'non_rutin' => $nonRutin,
                'from_patrol' => $fromPatrol,
                'jadwal_planned' => $jadwalPlanned,
                'jadwal_done' => $jadwalDone,
                'jadwal_percent' => $jadwalPlanned > 0 ? (int) round(($jadwalDone / $jadwalPlanned) * 100) : null,
            ],
            'items' => $items,
        ];
    }

    /**
     * Kondisi Abnormal & Gangguan (+ LH-05 for HAR / PL / Super Admin).
     *
     * @param  Collection<int, Unit>  $units
     * @return array<string, mixed>
     */
    public function abnormal(Collection $units, int $month, int $year, User $user, bool $includeHarLh05): array
    {
        $unitIds = $units->pluck('id')->all();
        $routeName = ($user->hasPermissionTo(PermissionName::HarInputView) && ! $user->hasPermissionTo(PermissionName::OperasiInputView))
            ? 'har.input.abnormal-gangguan.index'
            : 'operasi.input.kondisi-abnormal.index';

        $rows = $unitIds === [] ? collect() : KondisiAbnormal::query()
            ->with(['unit:id,name', 'machine:id,name'])
            ->whereIn('unit_id', $unitIds)
            ->where('year', $year)
            ->where('month', $month)
            ->orderByDesc('tanggal')
            ->orderBy('no_urut')
            ->get();

        $abnormalCount = 0;
        $gangguanCount = 0;
        $durasiAbnormal = 0.0;
        $durasiGangguan = 0.0;
        $tlSr = 0;
        $tlFlm = 0;
        $fromPatrol = 0;
        $items = [];

        foreach ($rows as $row) {
            if ((int) $row->is_abnormal > 0) {
                $abnormalCount++;
            }
            if ((int) $row->is_gangguan > 0) {
                $gangguanCount++;
            }
            $durasiAbnormal += (float) $row->durasi_abnormal;
            $durasiGangguan += (float) $row->durasi_gangguan;
            if ($row->tl_pendek_sr) {
                $tlSr++;
            }
            if ($row->tl_pendek_flm) {
                $tlFlm++;
            }
            if ($row->source_key !== null) {
                $fromPatrol++;
            }

            $tindak = [];
            if ($row->tl_pendek_sr) {
                $tindak[] = 'SR';
            }
            if ($row->tl_pendek_flm) {
                $tindak[] = 'FLM';
            }
            if ($row->tl_pendek_lainnya) {
                $tindak[] = 'Lainnya';
            }

            $items[] = [
                'id' => $row->id,
                'unit_id' => $row->unit_id,
                'unit_name' => $row->unit?->name ?? '—',
                'tanggal' => $row->tanggal?->toDateString(),
                'shift' => $row->shift,
                'jam_kejadian' => $row->jam_kejadian,
                'jam_mulai' => $row->jam_mulai,
                'jam_selesai' => $row->jam_selesai,
                'machine' => $row->machine?->name,
                'peralatan' => $row->peralatan,
                'uraian_kondisi' => $row->uraian_kondisi ?? '—',
                'is_abnormal' => (int) $row->is_abnormal > 0,
                'is_gangguan' => (int) $row->is_gangguan > 0,
                'durasi_abnormal' => (float) $row->durasi_abnormal,
                'durasi_gangguan' => (float) $row->durasi_gangguan,
                'tindak_lanjut' => $tindak,
                'tl_pendek_keterangan' => $row->tl_pendek_keterangan,
                'tl_panjang' => $row->tl_panjang,
                'dampak_sistem' => $row->dampak_sistem,
                'from_patrol' => $row->source_key !== null,
                'url' => route($routeName, ['unit_id' => $row->unit_id, 'month' => $month, 'year' => $year], false),
            ];
        }

        $lh05 = [];
        if ($includeHarLh05 && $unitIds !== []) {
            $monthStart = Carbon::create($year, $month, 1)->toDateString();
            $monthEnd = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

            $lh05 = HarLaporanGangguan::query()
                ->with(['unit:id,name', 'machine:id,name'])
                ->whereIn('unit_id', $unitIds)
                ->whereDate('tanggal_laporan', '>=', $monthStart)
                ->whereDate('tanggal_laporan', '<=', $monthEnd)
                ->orderByDesc('tanggal_laporan')
                ->get()
                ->map(fn (HarLaporanGangguan $r): array => [
                    'id' => $r->id,
                    'unit_name' => $r->unit?->name ?? '—',
                    'nomor' => $r->nomor ?? '—',
                    'tanggal' => $r->tanggal_laporan?->toDateString(),
                    'machine' => $r->machine?->name ?? $r->unit_kesatuan ?? '—',
                    'peralatan_rusak' => $r->peralatan_rusak ?? '—',
                    'gejala' => $r->gejala,
                    'tindak_lanjut_pendek' => $r->tindak_lanjut_pendek,
                    'url' => route('har.formulir.laporan-gangguan.index', ['unit_id' => $r->unit_id], false),
                ])
                ->all();
        }

        return [
            'summary' => [
                'total' => count($items),
                'abnormal_count' => $abnormalCount,
                'gangguan_count' => $gangguanCount,
                'durasi_abnormal' => round($durasiAbnormal, 2),
                'durasi_gangguan' => round($durasiGangguan, 2),
                'tl_sr' => $tlSr,
                'tl_flm' => $tlFlm,
                'from_patrol' => $fromPatrol,
                'lh05_count' => count($lh05),
                'include_lh05' => $includeHarLh05,
            ],
            'items' => $items,
            'lh05' => $lh05,
        ];
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @return array<string, mixed>
     */
    private function operasiPatrol(Collection $units, int $month, int $year): array
    {
        $unitIds = $units->pluck('id')->all();
        $unitNames = $units->pluck('name', 'id');

        $jadwals = $unitIds === [] ? collect() : OperasiPatrolCheckJadwal::query()
            ->whereIn('unit_id', $unitIds)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('unit_id')
            ->orderBy('sort_order')
            ->get()
            ->groupBy('unit_id');

        $plannedTotal = 0;
        $doneTotal = 0;
        $reguRows = [];

        foreach ($units as $unit) {
            $unitRows = $jadwals->get($unit->id, collect());
            $rencanaByRegu = [];

            foreach ($unitRows as $row) {
                $rencanaByRegu[$row->regu] = (array) ($row->rencana ?? []);
            }

            $synced = $unitRows->isEmpty()
                ? []
                : $this->patrolSync->realisasiByRegu($unit->id, $year, $month, $rencanaByRegu);

            foreach ($unitRows as $row) {
                $rencanaDays = array_keys(array_filter((array) ($row->rencana ?? []), fn ($v): bool => trim((string) $v) !== ''));
                $manualDone = array_map('intval', (array) ($row->realisasi ?? []));
                $syncedDone = $synced[$row->regu] ?? [];
                $doneDays = array_values(array_unique(array_intersect(
                    array_map('intval', $rencanaDays),
                    array_merge($manualDone, $syncedDone),
                )));

                $pCount = count($rencanaDays);
                $dCount = count($doneDays);
                $plannedTotal += $pCount;
                $doneTotal += $dCount;

                $reguRows[] = [
                    'unit_id' => $unit->id,
                    'unit_name' => $unit->name,
                    'regu' => $row->regu,
                    'planned' => $pCount,
                    'done' => $dCount,
                    'percent' => $pCount > 0 ? (int) round(($dCount / $pCount) * 100) : null,
                    'url' => route('operasi.jadwal.patrol-check.index', ['unit_id' => $unit->id, 'month' => $month, 'year' => $year], false),
                ];
            }
        }

        // Patrol Check Mesin inspections (checklist entries + monthly format findings).
        $sheets = $unitIds === [] ? collect() : OperasiPatrolCheckMesin::query()
            ->with(['entries', 'inputUser:id,name'])
            ->whereIn('unit_id', $unitIds)
            ->where('year', $year)
            ->where('month', $month)
            ->get();

        $totalChecks = 0;
        $normalItems = 0;
        $findings = [];
        // Input results per machine sheet (user, 2026-12-05): what was filled in this month.
        $sheetRows = [];

        foreach ($sheets as $sheet) {
            $unitName = (string) ($unitNames->get($sheet->unit_id) ?? '—');
            $inputUrl = route('operasi.input.patrol-check-mesin.index', ['unit_id' => $sheet->unit_id, 'month' => $month, 'year' => $year], false);
            [$checksBefore, $normalBefore, $findingsBefore] = [$totalChecks, $normalItems, count($findings)];
            $days = [];

            if ($sheet->format === OperasiPatrolCheckMesin::FORMAT_CHECKLIST) {
                foreach ($sheet->entries as $entry) {
                    $totalChecks++;
                    $days[$entry->tanggal->toDateString()] = true;

                    foreach ((array) $entry->items as $item) {
                        $status = (string) ($item['status'] ?? '');
                        if ($status === 'N') {
                            $normalItems++;
                        } elseif ($status === 'TN') {
                            $findings[] = [
                                'unit_name' => $unitName,
                                'tanggal' => $entry->tanggal->toDateString(),
                                'shift' => $entry->shift,
                                'jam' => $entry->jam,
                                'mesin' => (string) ($sheet->nama_mesin ?? 'Mesin'),
                                'system' => (string) ($item['system'] ?? ''),
                                'peralatan' => (string) ($item['peralatan'] ?? ''),
                                'catatan' => (string) ($item['catatan'] ?? ''),
                                'tindak_lanjut' => strtolower(trim((string) ($item['tindak_lanjut'] ?? ''))),
                                'operator' => $entry->operator_name,
                                'source' => 'checklist',
                                'url' => $inputUrl,
                            ];
                        }
                    }
                }
            } else {
                foreach ((array) $sheet->items as $item) {
                    $checks = is_array($item['checks'] ?? null) ? $item['checks'] : [];
                    $itemFindings = is_array($item['findings'] ?? null) ? $item['findings'] : [];

                    foreach ($checks as $dayKey => $rawMark) {
                        // N / T marks (and the legacy "normal" / "TN" spellings) are all checks.
                        $mark = OperasiPatrolCheckMesin::checkMark($rawMark);
                        if ($mark === null) {
                            continue;
                        }
                        $totalChecks++;
                        $dayInt = max(1, min(Carbon::create($year, $month, 1)->daysInMonth, (int) $dayKey));
                        $days[Carbon::create($year, $month, $dayInt)->toDateString()] = true;

                        if ($mark === 'N') {
                            $normalItems++;
                        } else {
                            $meta = is_array($itemFindings[$dayKey] ?? null) ? $itemFindings[$dayKey] : [];
                            $dateStr = Carbon::create($year, $month, $dayInt)->toDateString();

                            $findings[] = [
                                'unit_name' => $unitName,
                                'tanggal' => $dateStr,
                                'shift' => (string) ($meta['shift'] ?? 'Pagi'),
                                'jam' => (string) ($meta['jam'] ?? ''),
                                'mesin' => (string) ($sheet->nama_mesin ?? 'Mesin'),
                                'system' => (string) ($item['system'] ?? ''),
                                'peralatan' => (string) ($item['peralatan'] ?? ''),
                                'catatan' => (string) ($meta['catatan'] ?? ''),
                                'tindak_lanjut' => strtolower(trim((string) ($meta['tindak_lanjut'] ?? ''))),
                                'operator' => (string) ($sheet->inputUser?->name ?? 'Operator'),
                                'source' => 'monthly',
                                'url' => $inputUrl,
                            ];
                        }
                    }
                }
            }

            ksort($days);
            $sheetRows[] = [
                'unit_name' => $unitName,
                'mesin' => (string) ($sheet->nama_mesin ?? 'Mesin'),
                'format' => $sheet->format === OperasiPatrolCheckMesin::FORMAT_CHECKLIST ? 'Checklist' : 'Bulanan',
                'days' => count($days),
                'last_date' => array_key_last($days),
                'checks' => $totalChecks - $checksBefore,
                'normal' => $normalItems - $normalBefore,
                'findings' => count($findings) - $findingsBefore,
                'operator' => $sheet->inputUser?->name,
                'url' => $inputUrl,
            ];
        }

        usort($findings, fn (array $a, array $b): int => [$b['tanggal'], $b['jam']] <=> [$a['tanggal'], $a['jam']]);
        usort($sheetRows, fn (array $a, array $b): int => [$a['unit_name'], $a['mesin']] <=> [$b['unit_name'], $b['mesin']]);

        return [
            'planned' => $plannedTotal,
            'done' => $doneTotal,
            'percent' => $plannedTotal > 0 ? (int) round(($doneTotal / $plannedTotal) * 100) : null,
            'total_checks' => $totalChecks,
            'normal_items' => $normalItems,
            'regu' => $reguRows,
            'findings' => $findings,
            'sheets' => $sheetRows,
        ];
    }

    /**
     * @param  list<int>  $unitIds
     * @param  Collection<int, string>  $unitNames
     * @return array{planned: int, done: int, percent: int|null, rows: list<array<string, mixed>>}
     */
    private function harPatrol(array $unitIds, Collection $unitNames, int $month, int $year): array
    {
        if ($unitIds === []) {
            return ['planned' => 0, 'done' => 0, 'percent' => null, 'rows' => []];
        }

        $planned = 0;
        $done = 0;
        $rows = [];

        $records = HarJadwalPatrolCheck::query()
            ->with('employee:id,name,position')
            ->whereIn('unit_id', $unitIds)
            ->where('year', $year)
            ->where('month', $month)
            ->get();

        foreach ($records as $record) {
            $pCount = count(array_filter((array) ($record->rencana ?? []), fn ($v): bool => $v !== null && $v !== ''));
            $dCount = count(array_filter((array) ($record->realisasi ?? []), fn ($v): bool => $v !== null && $v !== '' && $v !== false));
            $planned += $pCount;
            $done += $dCount;

            $rows[] = [
                'unit_name' => (string) ($unitNames->get($record->unit_id) ?? '—'),
                'employee_name' => $record->employee?->name ?? '—',
                'position' => $record->employee?->position,
                'planned' => $pCount,
                'done' => $dCount,
                'percent' => $pCount > 0 ? (int) round(($dCount / $pCount) * 100) : null,
                'url' => route('har.jadwal.patrol-check.index', ['unit_id' => $record->unit_id, 'month' => $month, 'year' => $year], false),
            ];
        }

        return [
            'planned' => $planned,
            'done' => $done,
            'percent' => $planned > 0 ? (int) round(($done / $planned) * 100) : null,
            'rows' => $rows,
        ];
    }

    /**
     * @param  list<int>  $unitIds
     * @param  Collection<int, string>  $unitNames
     * @return array<string, mixed>
     */
    private function k3Patrol(array $unitIds, Collection $unitNames, int $month, int $year): array
    {
        if ($unitIds === []) {
            return ['planned' => 0, 'done' => 0, 'percent' => null, 'total_scans' => 0, 'security_days' => 0, 'rows' => []];
        }

        $planned = 0;
        $done = 0;
        $rows = [];

        $records = K3PatrolCheckJadwal::query()
            ->with('employee:id,name')
            ->whereIn('unit_id', $unitIds)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('unit_id')
            ->orderBy('sort_order')
            ->get();

        foreach ($records as $record) {
            $pCount = count((array) ($record->rencana ?? []));
            $dCount = count((array) ($record->realisasi ?? []));
            $planned += $pCount;
            $done += $dCount;

            $rows[] = [
                'unit_name' => (string) ($unitNames->get($record->unit_id) ?? '—'),
                'uraian' => $record->uraian,
                'pic' => $record->employee?->name,
                'planned' => $pCount,
                'done' => $dCount,
                'percent' => $pCount > 0 ? (int) round(($dCount / $pCount) * 100) : null,
                'url' => route('k3.jadwal.patrol-check.index', ['unit_id' => $record->unit_id, 'month' => $month, 'year' => $year], false),
            ];
        }

        $monthStart = Carbon::create($year, $month, 1)->toDateString();
        $monthEnd = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
        $security = SecurityPatrol::query()
            ->whereIn('unit_id', $unitIds)
            ->whereDate('patrol_date', '>=', $monthStart)
            ->whereDate('patrol_date', '<=', $monthEnd)
            ->get();

        return [
            'planned' => $planned,
            'done' => $done,
            'percent' => $planned > 0 ? (int) round(($done / $planned) * 100) : null,
            'total_scans' => (int) $security->sum('total_scan'),
            'security_days' => $security->pluck('patrol_date')->map->toDateString()->unique()->count(),
            'rows' => $rows,
        ];
    }

    /**
     * @param  list<int>  $unitIds
     * @param  Collection<int, string>  $unitNames
     * @return array{planned: int, rows: list<array<string, mixed>>}
     */
    private function pdmPatrol(array $unitIds, Collection $unitNames, int $month, int $year): array
    {
        if ($unitIds === []) {
            return ['planned' => 0, 'rows' => []];
        }

        $planned = 0;
        $rows = [];

        $records = PdmJadwalPatrolCheck::query()
            ->whereIn('unit_id', $unitIds)
            ->where('year', $year)
            ->where('month', $month)
            ->where('is_category_header', false)
            ->orderBy('unit_id')
            ->orderBy('sort_order')
            ->get();

        foreach ($records as $record) {
            $days = is_array($record->jadwal) ? count($record->jadwal) : 0;
            $planned += $days;

            $rows[] = [
                'unit_name' => (string) ($unitNames->get($record->unit_id) ?? '—'),
                'nama' => $record->nama,
                'kategori' => $record->kategori,
                'target' => $record->target,
                'scheduled_days' => $days,
                'url' => route('pdm.jadwal.patrol-check.index', ['unit_id' => $record->unit_id, 'month' => $month, 'year' => $year], false),
            ];
        }

        return [
            'planned' => $planned,
            'rows' => $rows,
        ];
    }
}
