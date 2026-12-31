<?php

namespace App\Services\Har;

use App\Models\HarLembarRow;
use App\Models\HarMaterialPeralatan;
use App\Models\HarTabelRow;
use App\Models\KondisiAbnormal;
use App\Models\Unit;
use App\Services\Reports\Chart3d;
use App\Support\HarLembar\HarLembar;
use App\Support\HarLembar\InventarisasiToolsLembar;
use App\Support\Indonesian;
use Illuminate\Support\Collection;

/**
 * The Resume Statistik of the Laporan Project Pemeliharaan (user, 2026-12-31:
 * the same shape as the other reports): one line per jadwal, work order and
 * input of the month, counted from the data the report itself prints, with its
 * charts. Nothing is assumed: a line without input says so and has no kinerja.
 *
 * @phpstan-type ResumeRow array{no: int, deskripsi: string, target: int|null, realisasi: int, satuan: string, analisa: string, keterangan: string, score: float|null}
 * @phpstan-type ResumeGroup array{roman: string, title: string, rows: list<ResumeRow>}
 */
class HarResumeStatistik
{
    public function __construct(private readonly Chart3d $charts) {}

    private const NO_INPUT = 'Belum ada input';

    /**
     * @param  array<string, mixed>  $report  the {@see HarReportBuilder::monthly()} data
     * @param  list<array<string, mixed>>  $parts  the embedded parts of {@see HarDocumentBuilder}
     * @return array{groups: list<ResumeGroup>, average: string, filled: int, total: int, kesimpulan: string}
     */
    public function build(Unit $unit, array $report, array $parts): array
    {
        $groups = [
            ['roman' => 'I', 'title' => 'JADWAL PEMELIHARAAN', 'rows' => $this->schedules($unit, $report)],
            ['roman' => 'II', 'title' => 'WORK ORDER, SERVICE REQUEST & GANGGUAN', 'rows' => $this->workOrders($unit, $report, $parts)],
            ['roman' => 'III', 'title' => 'INPUT & FORMULIR PEMELIHARAAN', 'rows' => $this->inputs($unit, $report, $parts)],
        ];

        $no = 0;
        $scores = [];
        $weak = [];
        $filled = 0;
        foreach ($groups as &$group) {
            foreach ($group['rows'] as &$row) {
                $score = $row['score'];
                $row = ['no' => ++$no, ...$row, 'analisa' => $score === null ? '-' : round($score).'%'];
                $filled += $row['realisasi'] > 0 ? 1 : 0;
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
            'kesimpulan' => "{$filled} dari {$no} data pemeliharaan bulan {$report['period']['label']} sudah terisi, ".($scores === [] ? 'kinerja belum bisa dihitung.' : "rata-rata kinerja {$average}.")
                .($attention === '' ? '' : " Perlu perhatian: {$attention}."),
        ];
    }

    /**
     * The charts as PNG data URIs, the same drawings as the resume of the
     * Laporan Operasi & K3. A chart without any data is null.
     *
     * @param  array<string, mixed>  $report  with `resume_statistik` from {@see build()}
     * @return array{gauge: string, capaian: string|null, kegiatan: string|null, work_order: string|null, p0_p5: string|null, harian: string|null}
     */
    public function charts(array $report): array
    {
        $rows = collect($report['resume_statistik']['groups'])->flatMap(fn (array $group): array => $group['rows'])->whereNotNull('score');
        $jadwal = $report['jadwal'];

        $kegiatan = collect($jadwal['harian']['groups'])
            ->mapWithKeys(fn (array $group): array => [$group['label'] => (int) collect($group['rows'])->sum('realisasi_count')])
            ->filter();

        $workOrders = collect($report['maintenance_summary']['rekap_terbit_complete']['rows'] ?? []);

        $machines = collect($jadwal['p0_p5']['rows'])
            ->map(fn (array $row): array => ['name' => $row['name'], 'rencana' => $this->filledDays($row['rencana']), 'realisasi' => $this->filledDays($row['realisasi'])])
            ->filter(fn (array $row): bool => $row['rencana'] + $row['realisasi'] > 0)
            ->values();

        $days = array_column($jadwal['days'], 'day');
        $perDay = [
            'Jadwal Kegiatan' => collect($jadwal['harian']['rows'])->flatMap(fn (array $row): array => (array) $row['jadwal'])->countBy(),
            'Piket On Call' => collect($jadwal['piket_on_call']['groups'])->flatMap(fn (array $group): array => $group['personnel'])->flatMap(fn (array $row): array => (array) $row['piket'])->countBy(),
            'Patrol Check' => collect($jadwal['patrol_check']['rows'])->flatMap(fn (array $row): array => array_keys(array_filter((array) $row['realisasi'])))->countBy(),
        ];

        return [
            // Capped at 100 % per line like the average of the table, so both show the same figure.
            'gauge' => $this->charts->capaianGauge('Rata-rata Kinerja Pemeliharaan', $rows->map(fn (array $row): array => ['label' => $row['deskripsi'], 'target' => 100, 'realisasi' => min(100, $row['score'])])->values()->all()),
            'capaian' => $rows->isEmpty() ? null : $this->charts->capaianBars('Capaian Setiap Data Pemeliharaan', $rows->map(fn (array $row): array => ['label' => $row['deskripsi'], 'target' => $row['target'], 'realisasi' => $row['realisasi']])->values()->all()),
            'kegiatan' => $kegiatan->isEmpty() ? null : $this->charts->donut('Realisasi Jadwal Kegiatan Pemeliharaan (kali)', $kegiatan->keys()->all(), $kegiatan->values()->all()),
            'work_order' => $workOrders->sum('terbit') === 0 ? null : $this->charts->columns(
                'Work Order 6 Bulan: Terbit & Selesai',
                $workOrders->map(fn (array $row): string => mb_substr(Indonesian::monthName((int) $row['bulan'] % 100), 0, 3).' '.intdiv((int) $row['bulan'], 100))->values()->all(),
                ['Terbit' => $workOrders->pluck('terbit')->values()->all(), 'Selesai' => $workOrders->map(fn (array $row): int => (int) array_sum($row['complete']))->values()->all()],
            ),
            'p0_p5' => $machines->isEmpty() ? null : $this->charts->columns(
                'P0 - P5 per Mesin: Rencana & Realisasi',
                $machines->pluck('name')->all(),
                ['Rencana' => $machines->pluck('rencana')->all(), 'Realisasi' => $machines->pluck('realisasi')->all()],
                width: 720,
                height: 390,
            ),
            'harian' => collect($perDay)->every(fn (Collection $counts): bool => $counts->isEmpty()) ? null : $this->charts->columns(
                'Kegiatan Terlaksana per Tanggal',
                array_map('strval', $days),
                array_map(fn (Collection $counts): array => array_map(fn (int $day): int => (int) $counts->get($day, 0), $days), $perDay),
                stacked: true,
                width: 720,
                height: 390,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @return list<array<string, mixed>>
     */
    private function schedules(Unit $unit, array $report): array
    {
        $jadwal = $report['jadwal'];
        [$month, $year] = [(int) $report['period']['month'], (int) $report['period']['year']];
        $rows = [];

        foreach ($jadwal['harian']['groups'] as $group) {
            $items = collect($group['rows']);
            $rows[] = $this->row(
                'Jadwal Kegiatan '.$group['label'],
                (int) $items->sum('target'),
                (int) $items->sum('realisasi_count'),
                'kali',
                $items->filter(fn (array $row): bool => $row['realisasi_count'] > 0)->count().' dari '.$items->count().' kegiatan terlaksana',
                $jadwal['harian']['saved'],
            );
        }

        $machines = collect($jadwal['p0_p5']['rows']);
        $planned = $machines->filter(fn (array $row): bool => $this->filledDays($row['rencana']) > 0)->count();
        $rows[] = $this->row(
            'Pemeliharaan Rutin P0 - P5',
            (int) $machines->sum(fn (array $row): int => $this->filledDays($row['rencana'])),
            (int) $machines->sum(fn (array $row): int => $this->filledDays($row['realisasi'])),
            'kali',
            "{$planned} dari {$machines->count()} mesin dijadwalkan",
            $jadwal['p0_p5']['saved'],
        );

        $personnel = collect($jadwal['piket_on_call']['groups'])->flatMap(fn (array $group): array => $group['personnel']);
        $rows[] = $this->row('Jadwal Piket On Call', (int) $personnel->sum('target'), (int) $personnel->sum('realisasi'), 'hari', $personnel->count().' petugas piket', $jadwal['piket_on_call']['saved']);

        $patrol = $jadwal['patrol_check'];
        $rows[] = $this->row('Jadwal Patrol Cek Pemeliharaan', (int) $patrol['target_working_days'], (int) $patrol['total_realisasi'], 'hari', "Target hari kerja, rencana {$patrol['total_rencana']}", $patrol['saved']);

        $meetings = collect($jadwal['meeting_pemeliharaan']['rows']);
        $rows[] = $this->row('Jadwal Meeting Pemeliharaan', (int) $meetings->sum('target'), (int) $meetings->sum('total_realisasi'), 'kali', 'Rencana '.$meetings->sum('total_rencana').' kali', $jadwal['meeting_pemeliharaan']['saved']);

        // The sheet covers the year; the resume counts this month only.
        $ik = collect($jadwal['pembuatan_ik']['rows']);
        $plannedIk = $ik->filter(fn (array $row): bool => in_array($month, $row['rencana_bulan']))->count();
        $doneIk = $ik->filter(fn (array $row): bool => in_array($month, $row['realisasi_bulan']))->count();
        $rows[] = $this->row('Jadwal Pembuatan IK Pemeliharaan', $plannedIk, $doneIk, 'IK', $plannedIk + $doneIk === 0 ? 'Tidak ada rencana IK bulan ini' : 'Dari Jadwal Pembuatan IK', $jadwal['pembuatan_ik']['saved']);

        $blackstart = $this->sheet($unit, 'pemeriksaan-blackstart', 0, $year);
        [$plannedWeeks, $doneWeeks] = array_map(
            fn (string $line): int => (int) $blackstart->sum(fn (HarLembarRow $row): int => HarLembar::count($row->cells[$line] ?? [], "m{$month}w")),
            ['rencana', 'realisasi'],
        );
        $rows[] = $this->row('Pemeriksaan Instalasi Blackstart', $plannedWeeks, $doneWeeks, 'kali', $plannedWeeks + $doneWeeks === 0 ? 'Tidak dijadwalkan bulan ini' : $blackstart->count().' uraian pemeriksaan', $blackstart->isNotEmpty());

        $tools = $this->sheet($unit, 'inventarisasi-tools', $month, $year);
        $rows[] = $this->row(
            'Inventarisasi Tools & Material',
            $tools->count() * InventarisasiToolsLembar::WEEKS,
            (int) $tools->sum(fn (HarLembarRow $row): int => HarLembar::count($row->cells['main'] ?? [])),
            'kali',
            $tools->count().' alat, diperiksa setiap minggu',
            $tools->isNotEmpty(),
        );

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  list<array<string, mixed>>  $parts
     * @return list<array<string, mixed>>
     */
    private function workOrders(Unit $unit, array $report, array $parts): array
    {
        $orders = $report['wo_summary'];
        $perType = collect($report['wo_by_type'])
            ->map(fn (array $type): string => "{$type['type']} ".collect($type['rows'])->where('closed', true)->count().'/'.count($type['rows']))
            ->implode(', ');

        $requests = $report['sr_summary'];
        $perCategory = collect($requests['by_category'])->map(fn (array $category): string => "{$category['category']} {$category['count']}")->implode(', ');

        $period = ['unit_id' => $unit->id, 'year' => $report['period']['year'], 'month' => $report['period']['month']];
        $disruptions = HarTabelRow::query()->where([...$period, 'tabel' => 'laporan-gangguan'])->get(['id', 'data']);
        $closed = $disruptions->filter(fn (HarTabelRow $row): bool => in_array(mb_strtolower((string) ($row->data['status'] ?? '')), ['close', 'selesai'], true))->count();

        $conditions = KondisiAbnormal::query()->where($period)->get(['id', 'is_abnormal', 'is_gangguan']);
        $reports = $this->savedParts($parts, 'laporan-gangguan-lh05');

        return [
            $this->row('Ratio Work Order (Closed / Total)', $orders['total'], $orders['complete'], 'WO', "Selesai: {$perType}", $orders['total'] > 0),
            $this->row('Service Request Ditutup', $requests['total'], $requests['close'], 'SR', $perCategory, $requests['total'] > 0),
            $this->row('Gangguan Selesai Ditangani', $disruptions->count(), $closed, 'gangguan', ($disruptions->count() - $closed).' masih open', $disruptions->isNotEmpty()),
            $this->row('Laporan Gangguan (LH-05)', null, $reports, 'laporan', 'Terlampir di laporan', $reports > 0),
            $this->row('Kondisi Abnormal & Gangguan', null, $conditions->count(), 'kejadian', $conditions->where('is_abnormal', true)->count().' abnormal, '.$conditions->where('is_gangguan', true)->count().' gangguan', $conditions->isNotEmpty()),
        ];
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  list<array<string, mixed>>  $parts
     * @return list<array<string, mixed>>
     */
    private function inputs(Unit $unit, array $report, array $parts): array
    {
        $patrol = $this->savedParts($parts, 'lembar-patrol-check-pemeliharaan');
        $rows = [$this->row('Patrol Check Pemeliharaan per Mesin', count($report['machines']), $patrol, 'mesin', 'Mesin aktif yang diperiksa', $patrol > 0)];

        foreach ([
            ['Job Card P0 - P5', 'job-card-p0-p5', 'mesin'],
            ['Daily Meeting Pemeliharaan', 'daily-meeting', 'rapat'],
            ['Logbook Mutasi Harian', 'logbook-mutasi', 'hari'],
            ['Program 5S5R Pemeliharaan', 'program-5s5r', 'hari'],
            ['Instruksi Kerja (IK) Dibuat', 'instruksi-kerja', 'dokumen'],
        ] as [$deskripsi, $key, $satuan]) {
            $count = $this->savedParts($parts, $key);
            $rows[] = $this->row($deskripsi, null, $count, $satuan, 'Terlampir di laporan', $count > 0);
        }

        $materials = HarMaterialPeralatan::query()
            ->where(['unit_id' => $unit->id, 'year' => $report['period']['year'], 'month' => $report['period']['month']])
            ->get(['id', 'checked_at']);
        $checked = $materials->whereNotNull('checked_at')->count();
        $rows[] = $this->row('Material & Peralatan Tercatat', null, $materials->count(), 'barang', $checked === 0 ? 'Kelengkapan belum diperiksa' : "{$checked} kelengkapan diperiksa", $materials->isNotEmpty());

        // Part of the resume of the kontrak; only a unit that lists the work in its Jadwal Kegiatan has a figure for it.
        $online = collect($report['jadwal']['harian']['rows'])->filter(fn (array $row): bool => (bool) preg_match('/aplikasi|online|maximo/i', (string) $row['kegiatan']));
        if ($online->isNotEmpty()) {
            $rows[] = $this->row('Input Data Aplikasi Online Pemeliharaan', (int) $online->sum('target'), (int) $online->sum('realisasi_count'), 'kali', 'Dari Jadwal Kegiatan', $report['jadwal']['harian']['saved']);
        }

        return $rows;
    }

    /**
     * @return Collection<int, HarLembarRow>
     */
    private function sheet(Unit $unit, string $key, int $month, int $year): Collection
    {
        return HarLembarRow::query()
            ->where(['unit_id' => $unit->id, 'lembar' => $key, 'year' => $year, 'month' => $month])
            ->get(['id', 'cells'])
            ->toBase();
    }

    /**
     * How many of a formulir / input the report carries: one part per machine,
     * meeting, day or document, keyed `{key}` or `{key}-…`.
     *
     * @param  list<array<string, mixed>>  $parts
     */
    private function savedParts(array $parts, string $key): int
    {
        return collect($parts)->filter(fn (array $part): bool => $part['saved'] && ($part['key'] === $key || str_starts_with($part['key'], $key.'-')))->count();
    }

    /**
     * @param  array<int|string, mixed>|null  $days
     */
    private function filledDays(?array $days): int
    {
        return count(array_filter($days ?? []));
    }

    /**
     * @param  bool  $hasInput  false = nothing was saved: no target, no kinerja
     * @return array{deskripsi: string, target: int|null, realisasi: int, satuan: string, keterangan: string, score: float|null}
     */
    private function row(string $deskripsi, ?int $target, int $realisasi, string $satuan, string $keterangan, bool $hasInput): array
    {
        $target = $hasInput ? $target : null;

        return [
            'deskripsi' => $deskripsi,
            'target' => $target,
            'realisasi' => $hasInput ? $realisasi : 0,
            'satuan' => $satuan,
            'keterangan' => $hasInput ? $keterangan : self::NO_INPUT,
            'score' => $target === null || $target === 0 ? null : $realisasi / $target * 100,
        ];
    }
}
