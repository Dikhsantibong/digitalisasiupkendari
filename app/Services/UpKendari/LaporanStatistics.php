<?php

namespace App\Services\UpKendari;

use App\Models\Unit;
use App\Models\UpKendariFormulirRecord;
use App\Models\UpKendariProjectRecord;
use App\Services\Reports\Chart3d;
use App\Support\Indonesian;
use App\Support\UpKendariFormulir;
use App\Support\UpKendariJadwal;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The Resume Statistik and the Dashboard Statistik of the Laporan CBM, PDM &
 * Maturity Level (user, 2026-12-24), counted from what the report prints and
 * drawn like the Resume Statistik of the other Laporan Project. Only a jadwal
 * has a target (its rencana); the other lines are counted, not scored.
 *
 * @phpstan-type ResumeRow array{no: int, deskripsi: string, target: int|null, realisasi: int, satuan: string, analisa: string, keterangan: string, score: float|null}
 */
class LaporanStatistics
{
    /** From here on the pembangkit are drawn as horizontal bars: their names no longer fit under columns. */
    private const MAX_COLUMNS = 8;

    /** Three rows of two charts fill a landscape page. */
    private const CHART_HEIGHT = 360;

    public function __construct(
        private readonly Chart3d $charts,
        private readonly JadwalSheet $jadwal,
    ) {}

    /**
     * Per jadwal its rencana and realisasi in each month of the semester.
     *
     * @param  list<int>  $months
     * @return array<string, array{title: string, planned: bool, rencana: list<int>, realisasi: list<int>}>
     */
    public function visits(int $year, array $months): array
    {
        $visits = [];
        foreach (UpKendariJadwal::keys() as $key) {
            $rows = collect($this->jadwal->build($key, $year)['rows']);
            $count = fn (string $status): array => array_map(
                fn (int $month): int => $rows->sum(fn (array $row): int => count(array_filter($row[$status], fn (string $week): bool => (int) $week === $month))),
                $months,
            );
            $visits[$key] = [
                'title' => UpKendariJadwal::SHEETS[$key]['short'],
                'planned' => $rows->contains(fn (array $row): bool => $row['rencana'] !== [] || $row['realisasi'] !== []),
                'rencana' => $count('rencana'),
                'realisasi' => $count('realisasi'),
            ];
        }

        return $visits;
    }

    /**
     * @param  array<string, array{title: string, planned: bool, rencana: list<int>, realisasi: list<int>}>  $visits
     * @param  Collection<int, UpKendariFormulirRecord>  $formulir  the measurements of the semester
     * @param  array<string, Collection<int, UpKendariProjectRecord>>  $project  the records per input
     * @return array{groups: list<array{roman: string, title: string, rows: list<ResumeRow>}>, average: string, filled: int, total: int, kesimpulan: string}
     */
    public function resume(array $visits, Collection $formulir, array $project, string $period, CarbonInterface $validOn): array
    {
        $siteCount = $this->jadwal->sites()->count();

        $jadwalRows = array_map(function (array $visit): array {
            [$target, $done] = [array_sum($visit['rencana']), array_sum($visit['realisasi'])];

            return [
                'deskripsi' => $visit['title'], 'target' => $target ?: null, 'realisasi' => $done, 'satuan' => 'Kunjungan',
                'keterangan' => match (true) {
                    $target === 0 && $done === 0 => $visit['planned'] ? 'Tidak ada rencana di semester ini' : 'Belum ada jadwal tahun ini',
                    $target === 0 => 'Realisasi di luar rencana',
                    $done >= $target => 'Semua rencana terealisasi',
                    default => ($target - $done).' rencana belum terealisasi',
                },
                'score' => $target > 0 ? $done / $target * 100 : null,
            ];
        }, array_values($visits));

        $formulirRows = array_map(function (string $key) use ($formulir, $siteCount): array {
            $records = $formulir->where('formulir', $key);

            return [
                'deskripsi' => self::shortTitle($key), 'target' => null, 'realisasi' => $records->count(), 'satuan' => 'Lembar',
                'keterangan' => $records->isEmpty() ? 'Belum ada input' : $records->pluck('site_unit_id')->unique()->count()." dari {$siteCount} pembangkit terukur",
                'score' => null,
            ];
        }, UpKendariFormulir::keys());

        $certificates = function (string $input) use ($project, $validOn): string {
            $records = $project[$input];
            if ($records->isEmpty()) {
                return 'Belum ada input';
            }

            $expired = $records->filter(fn (UpKendariProjectRecord $r): bool => ($r->data['berlaku_sampai'] ?? '') !== '' && $r->data['berlaku_sampai'] < $validOn->toDateString())->count();

            return $expired === 0 ? 'Tidak ada yang kedaluwarsa' : "{$expired} sertifikat kedaluwarsa";
        };
        $line = fn (string $input, string $label, string $satuan, ?string $note = null): array => [
            'deskripsi' => $label, 'target' => null, 'realisasi' => $project[$input]->count(), 'satuan' => $satuan,
            'keterangan' => $note ?? ($project[$input]->isEmpty() ? 'Belum ada input' : 'Terdata'),
            'score' => null,
        ];
        $good = $project['data-teknis']->filter(fn (UpKendariProjectRecord $r): bool => mb_strtolower(trim($r->data['keterangan'] ?? '')) === 'baik')->count();
        $documentRows = [
            $line('data-teknis', 'Peralatan CBM & PDM', 'Alat', $project['data-teknis']->isEmpty() ? null : "{$good} dalam keadaan baik"),
            $line('daftar-ik', 'Instruksi Kerja (IK)', 'Dokumen'),
            $line('sertifikat-kompetensi', 'Sertifikat Kompetensi', 'Sertifikat', $certificates('sertifikat-kompetensi')),
            $line('sertifikat-peralatan', 'Sertifikat Peralatan', 'Sertifikat', $certificates('sertifikat-peralatan')),
            $line('lampiran', 'Dokumentasi & Lampiran', 'Data'),
        ];

        $no = 0;
        $number = function (array $rows) use (&$no): array {
            return array_map(function (array $row) use (&$no): array {
                return ['no' => ++$no, ...$row, 'analisa' => $row['score'] === null ? '-' : round($row['score']).'%'];
            }, $rows);
        };
        $groups = [
            ['roman' => 'I', 'title' => 'JADWAL VISIT CBM & PDM', 'rows' => $number($jadwalRows)],
            ['roman' => 'II', 'title' => 'DATA PENGUKURAN', 'rows' => $number($formulirRows)],
            ['roman' => 'III', 'title' => 'PERALATAN, IK & SERTIFIKAT', 'rows' => $number($documentRows)],
        ];

        $rows = collect($groups)->flatMap(fn (array $group): array => $group['rows']);
        $scores = $rows->pluck('score')->filter(fn (?float $score): bool => $score !== null)->map(fn (float $score): float => min(100, $score));
        $average = $scores->isEmpty() ? '-' : round($scores->avg()).'%';
        $filled = $rows->filter(fn (array $row): bool => $row['realisasi'] > 0)->count();
        $weak = $rows->filter(fn (array $row): bool => $row['score'] !== null && Chart3d::capaianStatus($row['score']) === 'kurang')
            ->sortBy('score')->map(fn (array $row): string => $row['deskripsi'].' ('.round((float) $row['score']).'%)')->implode(', ');

        return [
            'groups' => $groups,
            'average' => $average,
            'filled' => $filled,
            'total' => $no,
            'kesimpulan' => "{$filled} dari {$no} data CBM, PDM & Maturity Level {$period} sudah terisi, rata-rata capaian jadwal {$average}."
                .($weak === '' ? '' : " Perlu perhatian: {$weak}."),
        ];
    }

    /**
     * The charts of the Resume Statistik as PNG data URIs; one without data is null.
     *
     * @param  array{groups: list<array{roman: string, title: string, rows: list<ResumeRow>}>}  $resume
     * @param  array<string, array{title: string, planned: bool, rencana: list<int>, realisasi: list<int>}>  $visits
     * @param  Collection<int, UpKendariFormulirRecord>  $formulir
     * @param  list<int>  $months
     * @return array{gauge: string|null, capaian: string|null, komposisi: string|null, kunjungan: string|null, bulanan: string|null, cakupan: string|null}
     */
    public function resumeCharts(array $resume, array $visits, Collection $formulir, array $months): array
    {
        $measured = collect($resume['groups'])->flatMap(fn (array $group): array => $group['rows'])->filter(fn (array $row): bool => $row['target'] !== null)
            ->map(fn (array $row): array => ['label' => $row['deskripsi'], 'target' => $row['target'], 'realisasi' => $row['realisasi']])->values()->all();
        $labels = self::monthLabels($months);
        $sum = fn (string $status): array => array_map(fn (int $index): int => array_sum(array_map(fn (array $visit): int => $visit[$status][$index], $visits)), array_keys($months));
        [$planned, $done] = [$sum('rencana'), $sum('realisasi')];
        $perForm = collect(UpKendariFormulir::keys())->mapWithKeys(fn (string $key): array => [self::shortTitle($key) => $formulir->where('formulir', $key)]);

        return [
            'gauge' => $measured === [] ? null : $this->charts->capaianGauge('Rata-rata Capaian Jadwal', $measured),
            'capaian' => $measured === [] ? null : $this->charts->capaianBars('Capaian Setiap Jadwal Visit', $measured, period: 'semester ini'),
            'komposisi' => $formulir->isEmpty() ? null : $this->charts->donut(
                'Komposisi Pengukuran per Formulir (lembar)',
                $perForm->keys()->all(), $perForm->map->count()->values()->all(), height: 335,
            ),
            'kunjungan' => array_sum($planned) + array_sum($done) === 0 ? null : $this->charts->columns(
                'Kunjungan per Bulan: Rencana & Realisasi', $labels, ['Rencana' => $planned, 'Realisasi' => $done], height: 335,
            ),
            'bulanan' => $formulir->isEmpty() ? null : $this->charts->columns(
                'Pengukuran per Bulan', $labels,
                $perForm->map(fn (Collection $records): array => array_map(fn (int $month): int => $records->filter(fn (UpKendariFormulirRecord $r): bool => $r->measured_at->month === $month)->count(), $months))->all(),
                stacked: true, width: 720, height: 390,
            ),
            'cakupan' => $formulir->isEmpty() ? null : $this->charts->columns(
                'Pembangkit Terukur per Formulir',
                $perForm->keys()->all(), ['Pembangkit' => $perForm->map(fn (Collection $records): int => $records->pluck('site_unit_id')->unique()->count())->values()->all()],
                width: 720, height: 390,
            ),
        ];
    }

    /**
     * The Dashboard Statistik: per jadwal and per formulir its charts, drawn
     * from the last measurement of each pembangkit in the semester.
     *
     * @param  array<string, array{title: string, planned: bool, rencana: list<int>, realisasi: list<int>}>  $visits
     * @param  Collection<int, UpKendariFormulirRecord>  $formulir
     * @param  list<int>  $months
     * @return list<array{title: string, charts: list<string>}>
     */
    public function dashboard(array $visits, Collection $formulir, array $months): array
    {
        $labels = self::monthLabels($months);
        $sections = [[
            'title' => 'Realisasi Jadwal Visit CBM & PDM',
            'charts' => collect($visits)->filter(fn (array $visit): bool => array_sum($visit['rencana']) + array_sum($visit['realisasi']) > 0)
                ->map(fn (array $visit): string => $this->charts->columns($visit['title'], $labels, ['Rencana' => $visit['rencana'], 'Realisasi' => $visit['realisasi']], height: self::CHART_HEIGHT))
                ->values()->all(),
        ]];

        foreach (UpKendariFormulir::keys() as $key) {
            $latest = $formulir->where('formulir', $key)->sortBy(fn (UpKendariFormulirRecord $r): array => [$r->measured_at->timestamp, $r->id])
                ->keyBy('site_unit_id')->sortBy(fn (UpKendariFormulirRecord $r): string => $r->site->name)->values();
            $sections[] = ['title' => self::shortTitle($key), 'charts' => $latest->isEmpty() ? [] : $this->measurementCharts($key, $latest)];
        }

        return $sections;
    }

    public static function shortTitle(string $formulir): string
    {
        return str_replace('Formulir Pengukuran ', '', UpKendariFormulir::FORMS[$formulir]['title']);
    }

    /**
     * @param  Collection<int, UpKendariFormulirRecord>  $records  one per pembangkit
     * @return list<string>
     */
    private function measurementCharts(string $key, Collection $records): array
    {
        $definition = UpKendariFormulir::FORMS[$key];
        $measured = UpKendariFormulir::measuredRows($key);
        $rowLabels = array_column($definition['rows'], 'label', 'key');
        $numbers = $records->map(fn (UpKendariFormulirRecord $record): array => array_map(
            fn (array $row): array => array_map(UpKendariDashboard::number(...), $row),
            UpKendariFormulir::values($key, $record->values),
        ));

        // One unit over every cell (bar, mm/s, dB): the points side by side, over all pembangkit.
        if (count($measured) > 2 || count($definition['columns']) > 2 && $definition['column_group'] !== null) {
            $points = [];
            foreach ($measured as $row) {
                foreach ($definition['columns'] as $column) {
                    $values = $numbers->map(fn (array $n): ?float => $n[$row][$column['key']])->filter(fn (?float $v): bool => $v !== null);
                    if ($values->isNotEmpty()) {
                        $points[count($measured) > 1 ? $rowLabels[$row] : $column['label']] = ['Rata-rata' => round($values->avg(), 2), 'Tertinggi' => $values->max(), 'Terendah' => $values->min()];
                    }
                }
            }
            $unit = $definition['column_group'] ?? $definition['columns'][0]['label'];

            return $points === [] ? [] : [$this->charts->columns(
                self::shortTitle($key).(str_contains($unit, '(') ? ", {$unit}" : " ({$unit})").", {$records->count()} pembangkit",
                array_keys($points),
                collect(['Rata-rata', 'Tertinggi', 'Terendah'])->mapWithKeys(fn (string $name): array => [$name => array_column($points, $name)])->all(),
                height: self::CHART_HEIGHT,
            )];
        }

        $charts = [];
        foreach ($definition['columns'] as $column) {
            $series = [];
            foreach ([...$measured, 'standard'] as $row) {
                $values = $numbers->map(fn (array $n): ?float => $n[$row][$column['key']]);
                if ($values->contains(fn (?float $v): bool => $v !== null)) {
                    $series[$row === 'standard' ? 'Standard' : (count($measured) > 1 ? $rowLabels[$row] : 'Hasil ukur')] = $values->all();
                }
            }
            if (array_diff(array_keys($series), ['Standard']) === []) {
                continue;
            }

            $unit = $column['unit'] ?? $definition['column_group'];
            $title = $column['label'].match (true) {
                (string) $unit === '' => '',
                str_contains($unit, '(') => ", {$unit}",
                default => " ({$unit})",
            };
            $names = $records->map(fn (UpKendariFormulirRecord $r): string => $r->site->name)->all();
            if ($records->count() <= self::MAX_COLUMNS) {
                $charts[] = $this->charts->columns($title, $names, array_map(fn (array $values): array => array_map(fn (?float $v): float => $v ?? 0.0, $values), $series), height: self::CHART_HEIGHT);

                continue;
            }

            foreach (array_diff_key($series, ['Standard' => true]) as $name => $values) {
                $charts[] = $this->charts->hbars(
                    $title.(count($measured) > 1 ? " {$name}" : ''),
                    array_values(array_filter(array_map(fn (string $site, ?float $value): ?array => $value === null ? null : ['label' => $site, 'value' => $value], $names, $values))),
                );
            }
        }

        return $charts;
    }

    /**
     * @param  list<int>  $months
     * @return list<string>
     */
    private static function monthLabels(array $months): array
    {
        return array_map(Indonesian::monthName(...), $months);
    }
}
