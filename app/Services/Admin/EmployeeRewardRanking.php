<?php

namespace App\Services\Admin;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Unit;
use App\Services\Operator\OperatorResume;
use App\Services\Operator\PresenceRecorder;
use App\Services\Operator\ResumeCompliance;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Perhitungan Reward & Peringkat Kinerja Pegawai secara adil & transparan:
 *
 * 1. Absensi & Ketepatan Waktu (bobot dasar 25%):
 *    50% rasio hadir terjadwal + 50% rasio tepat waktu (tidak terlambat).
 *    Bila pegawai belum punya jadwal kerja di bulan tsb, bobot dialihkan
 *    proporsional ke pilar lain agar tidak mendapat poin gratis.
 * 2. Frekuensi & Konsistensi Input (bobot dasar 25%, selalu dinilai):
 *    60% volume input terhadap peer tertinggi di bagiannya + 40% hari aktif
 *    input terhadap peer tertinggi di bagiannya (benchmark minimum 5).
 * 3. Kerajinan Mengisi Logsheet (bobot dasar 20%, khusus Operator):
 *    50% rasio jam logsheet wajib terisi + 50% jumlah logsheet sendiri vs
 *    peer operator tertinggi (benchmark minimum 5). Non-operator mendapat
 *    null sehingga bobotnya dibagi proporsional ke pilar yang berlaku.
 * 4. Kepatuhan / Minim Tidak Menginput (bobot dasar 30%):
 *    Persentase kewajiban yang terpenuhi (jadwal tugas, jam/status logsheet,
 *    lembar mutasi, dan kelengkapan penjadwalan bulanan).
 *
 * Tidak ada tabel/migrasi baru: seluruh angka dibaca langsung dari sumber live.
 */
class EmployeeRewardRanking
{
    public const WEIGHT_ABSENSI = 25;

    public const WEIGHT_INPUT = 25;

    public const WEIGHT_LOGSHEET = 20;

    public const WEIGHT_KEPATUHAN = 30;

    public const MIN_INPUT_BENCHMARK = 5;

    public const MIN_ACTIVE_DAYS_BENCHMARK = 5;

    public const MIN_LOGSHEET_BENCHMARK = 5;

    public function __construct(
        private readonly OperatorResume $resume,
        private readonly ResumeCompliance $compliance,
    ) {}

    /**
     * @param  Collection<int, Unit>  $units
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     summary: array{total_employees: int, avg_score: float, zero_missed_count: int, perfect_ontime_count: int},
     *     highlights: array<string, array<string, mixed>|null>,
     *     weights: array{absensi: int, input: int, logsheet: int, kepatuhan: int}
     * }
     */
    public function forUnits(Collection $units, int $month, int $year, ?CarbonInterface $now = null): array
    {
        $from = Carbon::create($year, $month, 1, 0, 0, 0, PresenceRecorder::TIMEZONE)->startOfDay();
        $to = $from->copy()->endOfMonth()->startOfDay();
        $fromUtc = $from->copy()->utc();
        $toUtc = $to->copy()->endOfDay()->utc();

        $rawRows = [];
        $allUserIds = [];

        foreach ($units as $unit) {
            $employees = $this->resume->employees($unit, $month, $year);
            if ($employees === []) {
                continue;
            }

            $ids = array_column($employees, 'id');
            $accounts = Employee::query()
                ->whereIn('id', $ids)
                ->with('user:id,name')
                ->get(['id', 'user_id'])
                ->keyBy('id');

            $eligibleIds = [];
            foreach ($employees as $emp) {
                $account = $accounts->get($emp['id']);
                if ($account?->user?->isSuperAdmin()) {
                    continue;
                }
                $eligibleIds[] = (int) $emp['id'];
            }

            if ($eligibleIds === []) {
                continue;
            }

            $complianceMap = $this->compliance->forEmployees($unit, $eligibleIds, $month, $year, $now);
            $eligibleLookup = array_flip($eligibleIds);

            foreach ($employees as $emp) {
                $empId = (int) $emp['id'];
                if (! isset($eligibleLookup[$empId])) {
                    continue;
                }

                $account = $accounts->get($empId);
                $userId = $account?->user_id !== null ? (int) $account->user_id : null;
                if ($userId !== null) {
                    $allUserIds[] = $userId;
                }

                $kehadiran = (array) ($emp['kehadiran'] ?? []);
                $absen = (array) ($kehadiran['absen'] ?? []);
                $jadwalKerja = (int) ($kehadiran['jadwal_kerja'] ?? 0);
                $hadir = (int) ($kehadiran['hadir'] ?? 0);
                $terlambat = (int) ($kehadiran['terlambat'] ?? 0);
                $tidakHadir = (int) ($kehadiran['tidak_hadir'] ?? 0);
                $diLuarJadwal = (int) ($kehadiran['di_luar_jadwal'] ?? 0);
                $alpha = (int) ($absen['A'] ?? 0);
                $hadirTerjadwal = max(0, min($jadwalKerja, $hadir - $diLuarJadwal));
                $tepatWaktu = max(0, $hadirTerjadwal - $terlambat);

                $pekerjaanAll = (array) ($emp['pekerjaan'] ?? []);
                $totalAktivitas = (int) ($pekerjaanAll['aktivitas'] ?? 0);
                $pekerjaanModul = $pekerjaanAll;
                unset($pekerjaanModul['aktivitas']);
                $totalInputModul = array_sum(array_map('intval', $pekerjaanModul));
                $effectiveInputs = $totalInputModul + $totalAktivitas;
                $ownLogsheet = (int) ($pekerjaanAll['logsheet'] ?? 0);

                $bagian = (string) ($emp['bagian'] ?? 'umum');
                $comp = $complianceMap[$empId] ?? [];
                $jadwalComp = (array) ($comp['jadwal'] ?? []);
                $logsheetComp = $comp['logsheet'] ?? null;
                $mutasiComp = $comp['mutasi'] ?? null;
                $penjadwalanKosong = count((array) ($comp['penjadwalan'] ?? []));

                $isOperator = $logsheetComp !== null || $bagian === 'operasi';
                $jamWajib = (int) ($logsheetComp['jam_wajib'] ?? 0);
                $jamDiisi = (int) ($logsheetComp['jam_diisi'] ?? 0);
                $jamKosong = (int) ($logsheetComp['jam_kosong'] ?? 0);
                $statusWajib = (int) ($logsheetComp['status_wajib'] ?? 0);
                $statusKosong = (int) ($logsheetComp['status_kosong'] ?? 0);

                $jadwalWajib = (int) ($jadwalComp['total'] ?? 0);
                $jadwalDiinput = (int) ($jadwalComp['diinput'] ?? 0);
                $jadwalTidak = (int) ($jadwalComp['tidak'] ?? 0);
                $mutasiWajib = (int) ($mutasiComp['wajib'] ?? 0);
                $mutasiKosong = (int) ($mutasiComp['kosong'] ?? 0);

                $totalWajib = $jadwalWajib + $jamWajib + $statusWajib + $mutasiWajib + $penjadwalanKosong;
                $totalTidakInput = $jadwalTidak + $jamKosong + $statusKosong + $mutasiKosong + $penjadwalanKosong;
                $totalTerpenuhi = max(0, $totalWajib - $totalTidakInput);

                $rawRows[] = [
                    'employee_id' => $empId,
                    'user_id' => $userId,
                    'name' => (string) ($emp['name'] ?? ''),
                    'position' => $emp['position'] ?? null,
                    'regu' => $emp['regu'] ?? null,
                    'unit_id' => (int) $unit->id,
                    'unit_name' => (string) $unit->name,
                    'bagian' => $bagian,
                    'bagian_label' => (string) ($emp['bagian_label'] ?? (OperatorResume::BAGIAN[$bagian] ?? 'Umum')),
                    'has_account' => (bool) ($emp['has_account'] ?? false),
                    'jadwal_kerja' => $jadwalKerja,
                    'hadir' => $hadir,
                    'hadir_terjadwal' => $hadirTerjadwal,
                    'tepat_waktu' => $tepatWaktu,
                    'terlambat' => $terlambat,
                    'tidak_hadir' => $tidakHadir,
                    'di_luar_jadwal' => $diLuarJadwal,
                    'alpha' => $alpha,
                    'total_input_modul' => $totalInputModul,
                    'total_aktivitas' => $totalAktivitas,
                    'effective_inputs' => $effectiveInputs,
                    'own_logsheet' => $ownLogsheet,
                    'is_operator' => $isOperator,
                    'jam_wajib' => $jamWajib,
                    'jam_diisi' => $jamDiisi,
                    'jam_kosong' => $jamKosong,
                    'status_wajib' => $statusWajib,
                    'status_kosong' => $statusKosong,
                    'jadwal_wajib' => $jadwalWajib,
                    'jadwal_diinput' => $jadwalDiinput,
                    'jadwal_tidak' => $jadwalTidak,
                    'mutasi_wajib' => $mutasiWajib,
                    'mutasi_kosong' => $mutasiKosong,
                    'penjadwalan_kosong' => $penjadwalanKosong,
                    'total_wajib' => $totalWajib,
                    'total_tidak_input' => $totalTidakInput,
                    'total_terpenuhi' => $totalTerpenuhi,
                ];
            }
        }

        // Batch-query unique WITA active input days across all eligible accounts.
        $activeDaysByUser = $this->activeDaysByUser(array_values(array_unique($allUserIds)), $fromUtc, $toUtc);

        $maxInputs = [];
        $maxDays = [];
        $maxLogsheet = self::MIN_LOGSHEET_BENCHMARK;

        foreach ($rawRows as &$raw) {
            $days = $raw['user_id'] !== null ? ($activeDaysByUser[$raw['user_id']] ?? 0) : 0;
            $raw['hari_aktif_input'] = $days;

            $b = $raw['bagian'];
            $maxInputs[$b] = max($maxInputs[$b] ?? self::MIN_INPUT_BENCHMARK, $raw['effective_inputs']);
            $maxDays[$b] = max($maxDays[$b] ?? self::MIN_ACTIVE_DAYS_BENCHMARK, $days);

            if ($raw['is_operator']) {
                $maxLogsheet = max($maxLogsheet, $raw['own_logsheet']);
            }
        }
        unset($raw);

        $rows = [];
        foreach ($rawRows as $raw) {
            $b = $raw['bagian'];

            // 1. Absensi & Ketepatan Waktu (base 25%)
            $absensiScore = null;
            if ($raw['jadwal_kerja'] > 0) {
                $attendanceRate = min(1.0, $raw['hadir_terjadwal'] / $raw['jadwal_kerja']);
                $ontimeRate = $raw['hadir_terjadwal'] > 0 ? min(1.0, $raw['tepat_waktu'] / $raw['hadir_terjadwal']) : 0.0;
                $absensiScore = round(($attendanceRate * 0.5 + $ontimeRate * 0.5) * 100, 1);
            }

            // 2. Frekuensi & Konsistensi Input (base 25%, always scored)
            $volRatio = $raw['effective_inputs'] > 0 ? min(1.0, $raw['effective_inputs'] / $maxInputs[$b]) : 0.0;
            $dayRatio = $raw['hari_aktif_input'] > 0 ? min(1.0, $raw['hari_aktif_input'] / $maxDays[$b]) : 0.0;
            $inputScore = round(($volRatio * 0.6 + $dayRatio * 0.4) * 100, 1);

            // 3. Kerajinan Mengisi Logsheet (base 20%, Operators only)
            $logsheetScore = null;
            if ($raw['is_operator']) {
                $ownRatio = $raw['own_logsheet'] > 0 ? min(1.0, $raw['own_logsheet'] / $maxLogsheet) : 0.0;
                if ($raw['jam_wajib'] > 0) {
                    $jamRatio = min(1.0, $raw['jam_diisi'] / $raw['jam_wajib']);
                    $logsheetScore = round(($jamRatio * 0.5 + $ownRatio * 0.5) * 100, 1);
                } elseif ($raw['own_logsheet'] > 0) {
                    $logsheetScore = round($ownRatio * 100, 1);
                }
            }

            // 4. Kepatuhan / Minim Tidak Menginput (base 30%)
            $kepatuhanScore = null;
            if ($raw['total_wajib'] > 0) {
                $kepatuhanScore = round(($raw['total_terpenuhi'] / $raw['total_wajib']) * 100, 1);
            }

            $pillars = [
                'absensi' => [$absensiScore, self::WEIGHT_ABSENSI],
                'input' => [$inputScore, self::WEIGHT_INPUT],
                'logsheet' => [$logsheetScore, self::WEIGHT_LOGSHEET],
                'kepatuhan' => [$kepatuhanScore, self::WEIGHT_KEPATUHAN],
            ];

            $weightSum = 0;
            $weightedTotal = 0.0;
            foreach ($pillars as [$score, $weight]) {
                if ($score !== null) {
                    $weightSum += $weight;
                    $weightedTotal += $score * $weight;
                }
            }

            $totalScore = $weightSum > 0 ? round($weightedTotal / $weightSum, 1) : 0.0;

            $effectiveWeights = [];
            foreach ($pillars as $key => [$score, $weight]) {
                $effectiveWeights[$key] = $score !== null && $weightSum > 0
                    ? round(($weight / $weightSum) * 100, 1)
                    : 0.0;
            }

            $rows[] = [
                ...$raw,
                'rank' => 0,
                'absensi_score' => $absensiScore,
                'input_score' => $inputScore,
                'logsheet_score' => $logsheetScore,
                'kepatuhan_score' => $kepatuhanScore,
                'total_score' => $totalScore,
                'effective_weights' => $effectiveWeights,
                'benchmarks' => [
                    'max_inputs' => $maxInputs[$b],
                    'max_days' => $maxDays[$b],
                    'max_logsheet' => $maxLogsheet,
                ],
            ];
        }

        // Deterministic fair ranking order.
        usort($rows, function (array $a, array $b): int {
            return ($b['total_score'] <=> $a['total_score'])
                ?: ($a['total_tidak_input'] <=> $b['total_tidak_input'])
                ?: ($b['tepat_waktu'] <=> $a['tepat_waktu'])
                ?: ($b['effective_inputs'] <=> $a['effective_inputs'])
                ?: strcmp($a['name'], $b['name']);
        });

        foreach ($rows as $index => &$row) {
            $row['rank'] = $index + 1;
        }
        unset($row);

        return [
            'rows' => $rows,
            'summary' => self::summarize($rows),
            'highlights' => self::highlights($rows),
            'weights' => [
                'absensi' => self::WEIGHT_ABSENSI,
                'input' => self::WEIGHT_INPUT,
                'logsheet' => self::WEIGHT_LOGSHEET,
                'kepatuhan' => self::WEIGHT_KEPATUHAN,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{total_employees: int, avg_score: float, zero_missed_count: int, perfect_ontime_count: int}
     */
    public static function summarize(array $rows): array
    {
        $total = count($rows);
        if ($total === 0) {
            return [
                'total_employees' => 0,
                'avg_score' => 0.0,
                'zero_missed_count' => 0,
                'perfect_ontime_count' => 0,
            ];
        }

        $avgScore = round(array_sum(array_column($rows, 'total_score')) / $total, 1);
        $zeroMissed = count(array_filter($rows, fn (array $r): bool => $r['total_wajib'] > 0 && $r['total_tidak_input'] === 0));
        $perfectOntime = count(array_filter($rows, fn (array $r): bool => $r['jadwal_kerja'] > 0 && $r['hadir_terjadwal'] >= $r['jadwal_kerja'] && $r['terlambat'] === 0));

        return [
            'total_employees' => $total,
            'avg_score' => $avgScore,
            'zero_missed_count' => $zeroMissed,
            'perfect_ontime_count' => $perfectOntime,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{
     *     best_overall: array<string, mixed>|null,
     *     most_inputs: array<string, mixed>|null,
     *     most_punctual: array<string, mixed>|null,
     *     best_logsheet: array<string, mixed>|null,
     *     least_missed: array<string, mixed>|null
     * }
     */
    public static function highlights(array $rows): array
    {
        $bestOverall = isset($rows[0]) && $rows[0]['total_score'] > 0 ? $rows[0] : null;

        $mostInputsPool = array_values(array_filter($rows, fn (array $r): bool => $r['effective_inputs'] > 0));
        usort($mostInputsPool, fn (array $a, array $b): int => ($b['effective_inputs'] <=> $a['effective_inputs'])
            ?: ($b['hari_aktif_input'] <=> $a['hari_aktif_input'])
            ?: ($b['total_score'] <=> $a['total_score']));

        $mostPunctualPool = array_values(array_filter($rows, fn (array $r): bool => $r['jadwal_kerja'] > 0 && $r['hadir_terjadwal'] > 0));
        usort($mostPunctualPool, fn (array $a, array $b): int => (($b['absensi_score'] ?? 0) <=> ($a['absensi_score'] ?? 0))
            ?: ($b['tepat_waktu'] <=> $a['tepat_waktu'])
            ?: ($a['terlambat'] <=> $b['terlambat']));

        $bestLogsheetPool = array_values(array_filter($rows, fn (array $r): bool => $r['is_operator'] && $r['logsheet_score'] !== null));
        usort($bestLogsheetPool, fn (array $a, array $b): int => (($b['logsheet_score'] ?? 0) <=> ($a['logsheet_score'] ?? 0))
            ?: ($b['own_logsheet'] <=> $a['own_logsheet'])
            ?: ($b['jam_diisi'] <=> $a['jam_diisi']));

        $leastMissedPool = array_values(array_filter($rows, fn (array $r): bool => $r['total_wajib'] > 0));
        usort($leastMissedPool, fn (array $a, array $b): int => (($b['kepatuhan_score'] ?? 0) <=> ($a['kepatuhan_score'] ?? 0))
            ?: ($a['total_tidak_input'] <=> $b['total_tidak_input'])
            ?: ($b['total_wajib'] <=> $a['total_wajib']));

        return [
            'best_overall' => $bestOverall,
            'most_inputs' => $mostInputsPool[0] ?? null,
            'most_punctual' => $mostPunctualPool[0] ?? null,
            'best_logsheet' => $bestLogsheetPool[0] ?? null,
            'least_missed' => $leastMissedPool[0] ?? null,
        ];
    }

    /**
     * Unique active WITA dates in ActivityLog per user_id (database-agnostic
     * so SQLite tests and MySQL production behave identically).
     *
     * @param  list<int>  $userIds
     * @return array<int, int>
     */
    private function activeDaysByUser(array $userIds, Carbon $fromUtc, Carbon $toUtc): array
    {
        if ($userIds === []) {
            return [];
        }

        $days = [];
        foreach (array_chunk($userIds, 500) as $chunk) {
            ActivityLog::query()
                ->whereIn('user_id', $chunk)
                ->whereBetween('created_at', [$fromUtc, $toUtc])
                ->get(['user_id', 'created_at'])
                ->each(function (ActivityLog $log) use (&$days): void {
                    if ($log->user_id === null || $log->created_at === null) {
                        return;
                    }
                    $date = $log->created_at->timezone(PresenceRecorder::TIMEZONE)->toDateString();
                    $days[$log->user_id][$date] = true;
                });
        }

        return array_map('count', $days);
    }
}
