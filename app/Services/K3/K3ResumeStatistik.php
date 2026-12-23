<?php

namespace App\Services\K3;

use App\Enums\CertificateStatus;
use App\Services\Reports\Chart3d;
use App\Support\K3FormulirRegistry;

/**
 * The Resume Statistik of the Laporan Project K3 (user, 2026-12-23): one line
 * per K3 jadwal, inspection and input of the month, counted from the same data
 * the report points print, with its charts. Nothing is assumed: a line without
 * input says so, one without a target has no kinerja, and a target nobody
 * worked on counts as 0 %.
 *
 * @phpstan-type ResumeRow array{no: int, deskripsi: string, target: int|null, realisasi: int, satuan: string, analisa: string, keterangan: string, score: float|null}
 * @phpstan-type ResumeGroup array{roman: string, title: string, rows: list<ResumeRow>}
 */
class K3ResumeStatistik
{
    public function __construct(private readonly Chart3d $charts) {}

    private const NO_INPUT = 'Belum ada input';

    /**
     * @param  array<string, mixed>  $report  the {@see K3ReportBuilder::monthly()} data
     * @return array{groups: list<ResumeGroup>, average: string, filled: int, total: int, kesimpulan: string}
     */
    public function build(array $report): array
    {
        $groups = [
            ['roman' => 'I', 'title' => 'JADWAL & PROGRAM K3L', 'rows' => $this->programs($report)],
            ['roman' => 'II', 'title' => 'INSPEKSI & KESIAPAN PERALATAN K3', 'rows' => $this->inspections($report)],
            ['roman' => 'III', 'title' => 'KESELAMATAN, KEAMANAN, LINGKUNGAN & DOKUMEN', 'rows' => $this->safety($report)],
        ];

        $no = 0;
        $scores = [];
        $weak = [];
        $filled = 0;
        foreach ($groups as &$group) {
            foreach ($group['rows'] as &$row) {
                $score = $row['score'];
                $row = ['no' => ++$no, ...$row, 'analisa' => $score === null ? '-' : round($score).'%'];
                // Filled = something was really done, or a nihil accident report.
                $filled += $row['realisasi'] > 0 || $score === 100.0 ? 1 : 0;
                if ($score !== null) {
                    $scores[] = min(100, $score);
                    if (Chart3d::capaianStatus($score) === 'kurang') {
                        $weak[$row['deskripsi']] = $score;
                    }
                }
            }
            unset($row);
        }
        unset($group);

        $average = $scores === [] ? '-' : round(array_sum($scores) / count($scores)).'%';
        asort($weak);
        $attention = collect($weak)->take(3)->map(fn (float $score, string $name): string => $name.' ('.round($score).'%)')->implode(', ');

        return [
            'groups' => $groups,
            'average' => $average,
            'filled' => $filled,
            'total' => $no,
            'kesimpulan' => "{$filled} dari {$no} data K3 bulan {$report['period']['label']} sudah terisi, rata-rata kinerja {$average}."
                .($attention === '' ? '' : " Perlu perhatian: {$attention}."),
        ];
    }

    /**
     * The charts of the resume as PNG data URIs, the same drawings as the
     * Resume Statistik of the Laporan Operasi. A chart without any data is null.
     *
     * @param  array<string, mixed>  $report  the {@see K3ReportBuilder::monthly()} data
     * @return array{gauge: string, capaian: string, kegiatan: string|null, inspeksi: string|null, program_5s5r: string|null, harian: string|null}
     */
    public function charts(array $report): array
    {
        $groups = $report['resume_statistik']['groups'];
        $measured = collect($groups)->flatMap(fn (array $g): array => $g['rows'])
            ->filter(fn (array $r): bool => (int) $r['target'] > 0)
            ->map(fn (array $r): array => ['label' => $r['deskripsi'], 'target' => $r['target'], 'realisasi' => $r['realisasi']])
            ->values()->all();
        $scores = collect($groups)->flatMap(fn (array $g): array => $g['rows'])->whereNotNull('score')
            ->map(fn (array $r): array => ['label' => $r['deskripsi'], 'target' => 100, 'realisasi' => min(100, $r['score'])])
            ->values()->all();

        $kegiatan = collect($report['kegiatan_k3l']['groups'] ?? [])
            ->mapWithKeys(fn (array $g): array => [$g['label'] => (int) collect($g['rows'])->sum(fn (array $r): int => count((array) $r['jadwal']))])
            ->filter();

        $short = [
            'Patrol Check APAR / APAB' => 'APAR', 'Inspeksi Hydrant' => 'Hydrant', 'Inspeksi Fire Alarm' => 'Fire Alarm',
            'Inspeksi Rambu-Rambu K3' => 'Rambu', 'Kesiapan Emergency Facility' => 'Emergency', 'CCTV Berfungsi' => 'CCTV',
            'Sertifikasi Peralatan Berlaku' => 'Sertifikat',
        ];
        $equipment = collect($measured)->filter(fn (array $r): bool => isset($short[$r['label']]));

        $programs = collect($report['program_5s5r'] ?? [])->where('saved', true);

        $days = range(1, (int) $report['period']['days_in_month']);
        $jadwalDays = collect($report['kegiatan_k3l']['groups'] ?? [])->flatMap(fn (array $g): array => $g['rows'])->flatMap(fn (array $r): array => (array) $r['jadwal'])->countBy();
        $patrolDays = collect($report['patrol_check_jadwal'] ?? [])->flatMap(fn (array $r): array => $r['realisasi'])->countBy();

        return [
            // Capped at 100 % per line like the average of the table, so both show the same figure.
            'gauge' => $this->charts->capaianGauge('Rata-rata Kinerja K3', $scores),
            'capaian' => $this->charts->capaianBars('Capaian Setiap Data K3', $measured),
            'kegiatan' => $kegiatan->isEmpty() ? null : $this->charts->donut('Realisasi Jadwal Kegiatan K3L (kali)', $kegiatan->keys()->all(), $kegiatan->values()->all(), height: 335),
            'inspeksi' => $equipment->isEmpty() ? null : $this->charts->columns(
                'Inspeksi Peralatan K3: Target & Realisasi',
                $equipment->map(fn (array $r): string => $short[$r['label']])->values()->all(),
                ['Target' => $equipment->pluck('target')->values()->all(), 'Realisasi' => $equipment->pluck('realisasi')->values()->all()],
                height: 335,
            ),
            'program_5s5r' => $programs->isEmpty() ? null : $this->charts->columns(
                'Program 5S5R per Divisi: Rencana & Realisasi',
                $programs->pluck('sumber')->values()->all(),
                ['Rencana' => $programs->pluck('total.rencana')->values()->all(), 'Realisasi' => $programs->pluck('total.realisasi')->values()->all()],
                width: 720,
                height: 390,
            ),
            'harian' => $jadwalDays->isEmpty() && $patrolDays->isEmpty() ? null : $this->charts->lines(
                'Kegiatan K3 Terlaksana per Tanggal',
                array_map('strval', $days),
                [
                    'Jadwal Kegiatan K3L' => array_map(fn (int $day): int => (int) $jadwalDays->get($day, 0), $days),
                    'Patrol Check' => array_map(fn (int $day): int => (int) $patrolDays->get($day, 0), $days),
                ],
                width: 720,
                height: 390,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<array<string, mixed>>
     */
    private function programs(array $report): array
    {
        $rows = [];
        $kegiatan = collect($report['kegiatan_k3l']['groups'] ?? []);
        foreach ($kegiatan as $group) {
            $items = collect($group['rows']);
            if ($items->isEmpty()) {
                continue;
            }
            $rows[] = $this->row(
                'Jadwal Kegiatan K3L '.$group['label'],
                (int) $items->sum(fn (array $r): int => (int) $r['target']),
                (int) $items->sum(fn (array $r): int => count((array) $r['jadwal'])),
                'kali',
                $items->filter(fn (array $r): bool => (array) $r['jadwal'] !== [])->count().' dari '.$items->count().' kegiatan terlaksana',
            );
        }

        $all = $kegiatan->flatMap(fn (array $group): array => $group['rows']);
        foreach (['Daily Meeting & Safety Briefing' => '/daily meeting|safety briefing/i', 'Pengawasan Penggunaan APD' => '/\bapd\b/i'] as $title => $pattern) {
            $items = $all->filter(fn (array $r): bool => (bool) preg_match($pattern, (string) $r['kegiatan']));
            $done = (int) $items->sum(fn (array $r): int => count((array) $r['jadwal']));
            $rows[] = $this->row($title, (int) $items->sum(fn (array $r): int => (int) $r['target']), $done, 'kali', $done > 0 ? 'Dari Jadwal Kegiatan K3L' : self::NO_INPUT);
        }

        $patrol = collect($report['patrol_check_jadwal'] ?? []);
        $planned = (int) $patrol->sum('rencana_count');
        $done = (int) $patrol->sum('realisasi_count');
        $rows[] = $this->row('Patrol Check Harian K3L & Lingkungan', $planned, $done, 'kali', $planned + $done > 0 ? $patrol->count().' uraian patrol' : self::NO_INPUT);

        $programs = collect($report['program_5s5r'] ?? [])->where('saved', true);
        $rows[] = $this->row(
            'Program 5S5R Semua Divisi',
            (int) $programs->sum('total.rencana'),
            (int) $programs->sum('total.realisasi'),
            'kali',
            $programs->isEmpty() ? self::NO_INPUT : $programs->map(fn (array $p): string => "{$p['sumber']} {$p['total']['kinerja']}")->implode(', '),
        );

        $month = (int) $report['period']['month'];
        $ik = collect($report['pembuatan_ik'] ?? []);
        $plannedIk = $ik->filter(fn (array $r): bool => in_array($month, $r['rencana_bulan'], true));
        $doneIk = $ik->filter(fn (array $r): bool => in_array($month, $r['realisasi_bulan'], true));
        $rows[] = $this->row('Pembuatan / Review IK K3', $plannedIk->count(), $doneIk->count(), 'IK', match (true) {
            $ik->isEmpty() => self::NO_INPUT,
            $plannedIk->isEmpty() && $doneIk->isEmpty() => 'Tidak ada rencana IK bulan ini',
            default => 'Dari Jadwal Pembuatan IK',
        });

        return $rows;
    }

    /**
     * Target = the points / units on the list, realisasi = those checked or ready.
     *
     * @param  array<string, mixed>  $report
     * @return list<array<string, mixed>>
     */
    private function inspections(array $report): array
    {
        $period = sprintf('%04d-%02d', $report['period']['year'], $report['period']['month']);
        $filled = fn (mixed $value): bool => trim((string) $value) !== '';

        $apar = collect($report['apar'] ?? []);
        $checkedApar = $apar->filter(fn (array $a): bool => str_starts_with((string) $a['tgl_periksa'], $period));
        $expiredApar = $apar->where('status', CertificateStatus::Expired->value)->count();

        $hydrant = $report['hydrant_recap']['summary'] ?? [];
        $fireAlarm = collect($report['fire_alarm'] ?? []);
        $rambu = collect($report['rambu'] ?? []);
        $goodOf = fn ($items): string => $items->filter(fn (array $r): bool => in_array(mb_strtolower(trim((string) $r['kondisi'])), ['baik', 'normal', 'ok', 'layak'], true))->count().' kondisi baik';

        $emergency = collect($report['emergency'] ?? []);
        $cctv = collect($report['cctv'] ?? []);
        $cctvOn = $cctv->filter(fn (array $c): bool => in_array(mb_strtolower((string) $c['status']), ['on', 'aktif', 'baik'], true))->count();
        // Without saved certificates the report lists the default equipment, status "aman".
        $certificates = collect($report['certificates'] ?? [])->where('status', '!=', 'aman');
        $valid = $certificates->whereIn('status', [CertificateStatus::Aktif->value, CertificateStatus::Mendekati->value])->count();
        $near = $certificates->where('status', CertificateStatus::Mendekati->value)->count();
        $checklists = collect($report['inspections'] ?? []);

        return [
            $this->row('Form Inspeksi Checklist K3', null, $checklists->count(), 'form', $checklists->isEmpty() ? self::NO_INPUT : $checklists->sum('items').' item diperiksa'),
            $this->row('Patrol Check APAR / APAB', $apar->count(), $checkedApar->count(), 'unit', $checkedApar->isEmpty() ? self::NO_INPUT : ($expiredApar > 0 ? "{$expiredApar} APAR kedaluwarsa" : 'Tidak ada APAR kedaluwarsa')),
            $this->row('Inspeksi Hydrant', (int) ($hydrant['total'] ?? 0), (int) ($hydrant['diperiksa'] ?? 0), 'titik', ($hydrant['diperiksa'] ?? 0) > 0 ? "{$hydrant['baik']} baik, {$hydrant['perbaikan']} perlu perbaikan" : self::NO_INPUT),
            $this->row('Inspeksi Fire Alarm', $fireAlarm->count(), $fireAlarm->filter(fn (array $r): bool => $filled($r['kondisi']) || $filled($r['tanggal']))->count(), 'titik', $fireAlarm->isEmpty() ? self::NO_INPUT : $goodOf($fireAlarm)),
            $this->row('Inspeksi Rambu-Rambu K3', $rambu->count(), $rambu->filter(fn (array $r): bool => $filled($r['kondisi']))->count(), 'rambu', $rambu->isEmpty() ? self::NO_INPUT : $goodOf($rambu)),
            $this->row('Kesiapan Emergency Facility', (int) $emergency->sum('total'), (int) $emergency->sum('ready'), 'unit', $emergency->isEmpty() ? self::NO_INPUT : ((int) $emergency->sum('not_ready')).' unit tidak siap'),
            $this->row('CCTV Berfungsi', $cctv->count(), $cctvOn, 'unit', $cctv->isEmpty() ? self::NO_INPUT : ($cctv->count() - $cctvOn).' unit tidak aktif'),
            $this->row('Sertifikasi Peralatan Berlaku', $certificates->count(), $valid, 'alat', $certificates->isEmpty() ? self::NO_INPUT : ($certificates->count() - $valid).' belum / habis berlaku, '.$near.' mendekati habis'),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<array<string, mixed>>
     */
    private function safety(array $report): array
    {
        $accidents = $report['accidents'] ?? ['nihil' => true, 'casualties' => 0, 'rows' => []];
        $incidents = collect($accidents['rows'])->where('is_nihil', false)->count();
        $unsafe = collect($report['unsafe_conditions'] ?? []);
        $actions = $unsafe->filter(fn (array $u): bool => str_contains(mb_strtolower((string) $u['kategori']), 'action'))->count();
        $patrol = collect($report['patrol'] ?? []);
        // Without saved rows the logbook lists its default areas, dated "—".
        $water = collect($report['air_limbah'] ?? [])->where('tanggal_formatted', '!=', '—');
        $debit = rtrim(rtrim(number_format((float) $water->sum('debit_jumlah'), 2, ',', '.'), '0'), ',');
        $sheets = $report['formulir_sheets'] ?? ['metode_pengujian' => null, 'sheets' => []];
        $savedForms = count($sheets['sheets']) + ($sheets['metode_pengujian'] === null ? 0 : 1);
        $documents = count($report['dokumen_ik'] ?? []);
        $attachments = count($report['attachments'] ?? []);

        return [
            [
                ...$this->row('Kecelakaan Kerja (target nihil)', 0, $incidents, 'kejadian', match (true) {
                    $accidents['rows'] === [] => self::NO_INPUT,
                    $incidents === 0 => 'Nihil kecelakaan',
                    default => "{$accidents['casualties']} korban",
                }),
                'score' => $accidents['rows'] === [] ? null : ($incidents === 0 ? 100.0 : 0.0),
            ],
            $this->row('Unsafe Action & Condition Ditindaklanjuti', $unsafe->count(), $unsafe->filter(fn (array $u): bool => trim((string) $u['tindak_lanjut']) !== '')->count(), 'temuan', $unsafe->isEmpty() ? 'Tidak ada temuan yang diinput' : "{$actions} action, ".($unsafe->count() - $actions).' condition'),
            $this->row('Patroli Keamanan', null, (int) $patrol->sum('total'), 'scan', $patrol->isEmpty() ? self::NO_INPUT : $patrol->count().' titik patroli'),
            $this->row('Pemanfaatan Air Limbah', null, $water->count(), 'kegiatan', $water->isEmpty() ? self::NO_INPUT : "Total debit {$debit}"),
            $this->row('Formulir K3 Tersimpan', count(K3FormulirRegistry::keys()) + 1, $savedForms, 'formulir', $savedForms === 0 ? self::NO_INPUT : 'Termasuk Metode Pengujian Peralatan'),
            $this->row('Dokumen IK K3', null, $documents, 'dokumen', $documents === 0 ? self::NO_INPUT : 'Terlampir di laporan'),
            $this->row('Lampiran & Foto Eviden', null, $attachments, 'berkas', $attachments === 0 ? self::NO_INPUT : 'Terlampir di laporan'),
        ];
    }

    /**
     * @return array{deskripsi: string, target: int|null, realisasi: int, satuan: string, keterangan: string, score: float|null}
     */
    private function row(string $deskripsi, ?int $target, int $realisasi, string $satuan, string $keterangan): array
    {
        return [
            'deskripsi' => $deskripsi,
            'target' => $target,
            'realisasi' => $realisasi,
            'satuan' => $satuan,
            'keterangan' => $keterangan,
            'score' => $target === null || $target === 0 ? null : $realisasi / $target * 100,
        ];
    }
}
