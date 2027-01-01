<?php

namespace App\Services\Operasi;

use App\Enums\ReportModule;
use App\Http\Controllers\Operasi\BlackstartController;
use App\Http\Controllers\Operasi\DataTeknisController;
use App\Http\Controllers\Operasi\FlmController;
use App\Http\Controllers\Operasi\FlmMonitoringController;
use App\Http\Controllers\Operasi\InputAplikasiController;
use App\Http\Controllers\Operasi\InstruksiKerjaController;
use App\Http\Controllers\Operasi\InventarisController;
use App\Http\Controllers\Operasi\JadwalCommissioningTestController;
use App\Http\Controllers\Operasi\JadwalCommissioningTestPeralatanController;
use App\Http\Controllers\Operasi\JadwalKegiatanController;
use App\Http\Controllers\Operasi\JadwalPerformanceTestController;
use App\Http\Controllers\Operasi\KondisiAbnormalController;
use App\Http\Controllers\Operasi\MaterialPeralatanController;
use App\Http\Controllers\Operasi\MeetingShiftController;
use App\Http\Controllers\Operasi\PatrolCheckMesinController;
use App\Http\Controllers\Operasi\PembuatanIkController;
use App\Http\Controllers\Operasi\PengusahaanResourcePembangkitController;
use App\Http\Controllers\Operasi\PermitToWorkController;
use App\Http\Controllers\Operasi\Program5s5rController;
use App\Http\Controllers\Operasi\Program5s5rInputController;
use App\Models\InputAplikasi;
use App\Models\OperasiInstruksiKerja;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperasiPerformanceTestMesin;
use App\Models\Unit;
use App\Services\Reports\Chart3d;
use App\Services\Reports\ReportWorkflowService;
use App\Services\Reports\ScopedHtmlFragment;
use App\Support\Indonesian;
use App\Support\SafeRegex;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * The jadwal & input tables of the Laporan Operasi Pembangkit — each the
 * jadwal/input PDF view itself (resources/views/operasi/{jadwal,input}),
 * rendered with exactly what that page shows and embedded as a scoped
 * fragment, so the report always prints the full table — plus the Resume
 * Statistik (computed from that same data, with 3D pie & bar charts) and the
 * Lembar Pengesahan & tanda tangan laporan from the report workflow.
 */
class OperasiReportTables
{
    /** Daftar Isi point => [controller, title]. */
    public const TABLES = [
        'kegiatan' => [JadwalKegiatanController::class, 'Jadwal Kegiatan Operasi'],
        'flm' => [FlmController::class, 'Jadwal FLM'],
        'flm_monitoring' => [FlmMonitoringController::class, 'Laporan Monitoring FLM'],
        'program_5s5r' => [Program5s5rController::class, 'Jadwal Program 5S 5R'],
        'meeting_shift' => [MeetingShiftController::class, 'Jadwal Meeting Shift'],
        'inventarisasi' => [InventarisController::class, 'Jadwal Inventarisasi Tools dan Material Operasi'],
        'pembuatan_ik' => [PembuatanIkController::class, 'Jadwal Pembuatan IK'],
        'data_teknis' => [DataTeknisController::class, 'Jadwal Pembuatan Data Teknis KIT'],
        'blackstart' => [BlackstartController::class, 'Jadwal Pemeriksaan Instalasi Blackstart'],
        'performance_test' => [JadwalPerformanceTestController::class, 'Jadwal Pelaksanaan Performance Test'],
        'commissioning' => [JadwalCommissioningTestController::class, 'Jadwal Commissioning Test Mesin Pembangkit'],
        'kondisi_abnormal' => [KondisiAbnormalController::class, 'Laporan Kondisi Abnormal & Gangguan'],
        'input_aplikasi' => [InputAplikasiController::class, 'Laporan Input Data Aplikasi Pembangkit'],
        'material_peralatan' => [MaterialPeralatanController::class, 'Laporan Material dan Peralatan'],
        'permit_to_work' => [PermitToWorkController::class, 'Laporan Permit to Work Pembangkit'],
        'resource_pembangkit' => [PengusahaanResourcePembangkitController::class, 'Laporan Resource Pembangkit'],
    ];

    /**
     * All unique PDF Blade views embedded by {@see self::TABLES} (plus the
     * performance-test fallback view), for fast CSS-only extraction when a
     * saved document already holds the HTML.
     *
     * @var list<string>
     */
    private const TABLE_VIEWS = [
        'reports.jadwal-kegiatan-pdf',
        'operasi.jadwal.flm-pdf',
        'operasi.input.flm-monitoring-pdf',
        'operasi.jadwal.program-5s-5r-pdf',
        'operasi.jadwal.meeting-shift-pdf',
        'operasi.jadwal.pembuatan-pdf',
        'operasi.jadwal.blackstart-pdf',
        'operasi.jadwal.performance-test-pdf',
        'operasi.jadwal.commissioning-test-peralatan-pdf',
        'operasi.jadwal.commissioning-test-pdf',
        'operasi.input.kondisi-abnormal-pdf',
        'reports.input-aplikasi-pdf',
        'operasi.input.material-peralatan-pdf',
        'operasi.input.permit-to-work-pdf',
        'operasi.input.resource-pembangkit-pdf',
    ];

    private static ?string $cachedStaticStyles = null;

    public function __construct(
        private readonly ScopedHtmlFragment $fragments,
        private readonly Chart3d $charts,
        private readonly ReportWorkflowService $workflows,
    ) {}

    /**
     * Scoped CSS of all embedded report tables extracted directly from their
     * Blade templates (no DB queries, no controller calls, no 3D charts).
     */
    public function staticStyles(): string
    {
        if (self::$cachedStaticStyles !== null) {
            return self::$cachedStaticStyles;
        }

        $finder = View::getFinder();
        $styles = [];

        foreach (self::TABLE_VIEWS as $view) {
            $path = $finder->find($view);
            $source = (string) file_get_contents($path);
            preg_match_all('#<style[^>]*>(.*?)</style>#is', $source, $matches);
            $scope = 'op-v-'.Str::slug(str_replace('.', '-', $view));
            $styles[$scope] = $this->fragments->scopeCss(implode("\n", $matches[1]), '.'.$scope);
        }

        return self::$cachedStaticStyles = implode("\n", $styles);
    }

    /**
     * @return array{tables: array<string, array{title: string, scope: string, body: string}>, styles: string, resume: array{rows: list<array{no: int, deskripsi: string, target: int, realisasi: int, analisa: string}>, summary: array{target: float, realisasi: float, analisa: string}, kesimpulan: string, charts: array{gauge: string, capaian: string}}}
     */
    public function build(Unit $unit, int $month, int $year): array
    {
        $tables = [];
        $styles = [];
        $payloads = [];

        foreach (self::TABLES as $key => [$controller, $title]) {
            [$view, $data] = app($controller)->pdfView($unit, $month, $year);
            if ($key === 'performance_test' && empty($data['has_saved'])) {
                [$fallbackView, $fallbackData] = app(JadwalCommissioningTestPeralatanController::class)->pdfView($unit, $month, $year);
                if (! empty($fallbackData['has_saved'])) {
                    [$view, $data] = [$fallbackView, $fallbackData];
                }
            }
            $payloads[$key] = $data;
            $scope = 'op-v-'.Str::slug(str_replace('.', '-', $view));
            $fragment = $this->fragments->extract(View::make($view, $data)->render(), $scope);
            $styles[$scope] = $fragment['css'];
            $tables[$key] = ['title' => $title, 'scope' => $scope, 'body' => $fragment['body']];
        }

        return [
            'tables' => $tables,
            'styles' => implode("\n", $styles),
            'resume' => $this->resume($unit, $payloads, $month, $year),
        ];
    }

    /**
     * VI. Lampiran of the downloaded PDF: the full daily sheets behind the
     * compact recaps of points 11 (Patrol Check Mesin) and 12 (Program 5S 5R
     * per shift per day, with eviden photos). They are rendered only for the
     * PDF — never in the editor — so the report page stays light. Empty html
     * when neither input was saved this month.
     *
     * Every sheet (one Patrol Check entry, one 5S5R day) is its own top-level
     * section, so the per-section PDF cache only renders the sheets added or
     * changed since the last PDF instead of the whole month again.
     *
     * @return array{html: string, css: string}
     */
    public function lampiran(Unit $unit, int $month, int $year): array
    {
        $kop = ['unitName' => $unit->name];
        $periodLabel = Indonesian::monthName($month).' '.$year;
        $sections = [];
        $styles = [];

        $parts = [
            'sec-lampiran-patrol' => ['DOKUMEN PATROL CHECK MESIN', 'Dokumen Patrol Check Mesin', $this->patrolChecks($unit, $month, $year)],
            'sec-lampiran-5s5r' => ['LEMBAR HARIAN PROGRAM 5S 5R', 'Lembar Harian Program 5S 5R Pengoperasian KIT', $this->program5s5rInput($unit, $month, $year)],
            // The IK made in the month, one portrait sheet per IK (user, 2026-12-11).
            'sec-lampiran-ik' => ['DOKUMEN INSTRUKSI KERJA (IK)', 'Dokumen Instruksi Kerja (IK) Operasi', $this->instruksiKerja($unit, $month, $year)],
        ];

        foreach ($parts as $id => [$kopTitle, $title, $part]) {
            if ($part['sheets'] === []) {
                continue;
            }
            $styles[$part['scope']] = $part['css'];
            foreach ($part['sheets'] as $index => $sheet) {
                $sections[] = View::make('operasi.laporan.partials.lampiran-section', [
                    'id' => $index === 0 ? $id : null,
                    'kop' => $index === 0 ? $kop + ['title' => 'LAMPIRAN — '.$kopTitle] : null,
                    'title' => $index === 0 ? 'Lampiran — '.$title.' — '.$periodLabel : null,
                    'part' => ['title' => $title, 'scope' => $part['scope'], 'body' => $sheet],
                    'portrait' => $part['portrait'] ?? false,
                ])->render();
            }
        }

        return [
            'html' => implode(PHP_EOL.'<div class="page-break"></div>'.PHP_EOL, $sections),
            'css' => implode(PHP_EOL, $styles),
        ];
    }

    /**
     * The IK made in the month (BaseInstruksiKerjaController::monthDocs), one sheet per IK.
     *
     * @return array{scope: string, css: string, sheets: list<string>, portrait: bool}
     */
    private function instruksiKerja(Unit $unit, int $month, int $year): array
    {
        $scope = 'op-v-har-instruksi-kerja-pdf';
        $pdfView = app(InstruksiKerjaController::class)->monthPdfView($unit, $month, $year);
        if ($pdfView === null) {
            return ['scope' => $scope, 'css' => '', 'sheets' => [], 'portrait' => true];
        }

        [$view, $data] = $pdfView;
        $css = '';
        $sheets = [];
        foreach ($data['docs'] as $doc) {
            $fragment = $this->fragments->extract(View::make($view, [...$data, 'docs' => [$doc]])->render(), $scope);
            $css = $fragment['css'];
            $sheets[] = $fragment['body'];
        }

        return ['scope' => $scope, 'css' => $css, 'sheets' => $sheets, 'portrait' => true];
    }

    /**
     * The daily 5S5R sheets of the month: one sheet per day (its saved shifts).
     *
     * @return array{scope: string, css: string, sheets: list<string>}
     */
    private function program5s5rInput(Unit $unit, int $month, int $year): array
    {
        $scope = 'op-v-operasi-input-program-5s5r-pdf';
        [$view, $data] = app(Program5s5rInputController::class)->pdfView($unit, $month, $year);
        if (empty($data['has_saved'])) {
            return ['scope' => $scope, 'css' => '', 'sheets' => []];
        }

        $css = '';
        $sheets = [];
        foreach (collect($data['slots'])->groupBy('day') as $slots) {
            $fragment = $this->fragments->extract(View::make($view, [...$data, 'slots' => $slots->values()->all()])->render(), $scope);
            $css = $fragment['css'];
            $sheets[] = $fragment['body'];
        }

        return ['scope' => $scope, 'css' => $css, 'sheets' => $sheets];
    }

    /**
     * The saved Patrol Check Mesin sheets of the month (machines by name),
     * each rendered from the input's own PDF view: a checklist machine gives
     * one sheet per patrol entry, a monthly-matrix machine one sheet.
     *
     * @return array{scope: string, css: string, sheets: list<string>}
     */
    private function patrolChecks(Unit $unit, int $month, int $year): array
    {
        $scope = 'op-v-operasi-input-patrol-check-mesin-pdf';
        $css = '';
        $sheets = [];

        $machines = OperasiPatrolCheckMesin::query()
            ->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)
            ->orderBy('nama_mesin')->orderBy('id')
            ->pluck('nama_mesin')->filter(fn (?string $name): bool => trim((string) $name) !== '')->unique()->values();

        foreach ($machines as $name) {
            [$view, $data] = app(PatrolCheckMesinController::class)->pdfView($unit, $year, $month, null, (string) $name);
            // "Hal. n" without the month's total: a new entry must not change the sheets already printed.
            $variants = ($data['patrolFormat'] ?? '') === OperasiPatrolCheckMesin::FORMAT_CHECKLIST && count($data['entries']) > 1
                ? array_map(fn (array $entry, int $i): array => [...$data, 'entries' => [$entry], 'pageOffset' => $i, 'showPageTotal' => false], $data['entries'], array_keys($data['entries']))
                : [$data];

            foreach ($variants as $variant) {
                $fragment = $this->fragments->extract(View::make($view, $variant)->render(), $scope);
                $css = $fragment['css'];
                // Half of a sheet is the indentation of the view, hundreds of times in the report.
                $sheets[] = SafeRegex::replace('/\s{2,}/', ' ', $fragment['body']);
            }
        }

        return ['scope' => $scope, 'css' => $css, 'sheets' => $sheets];
    }

    /**
     * Resume Statistik Operasi: target & realisasi of every jadwal this month,
     * computed from the data its PDF shows, the averaged "I. Operasi
     * Pembangkit" row and the 3D charts.
     *
     * @param  array<string, array<string, mixed>>  $payloads  table key => pdfView data
     * @return array{rows: list<array{no: int, deskripsi: string, target: int, realisasi: int, analisa: string}>, summary: array{target: float, realisasi: float, analisa: string}, kesimpulan: string, charts: array{gauge: string, capaian: string}}
     */
    private function resume(Unit $unit, array $payloads, int $month, int $year): array
    {
        $rows = fn (string $key): array => array_values((array) ($payloads[$key]['rows'] ?? []));
        $hasSaved = fn (string $key): bool => (bool) ($payloads[$key]['has_saved'] ?? true);
        $sum = fn (array $list, callable $value): int => (int) array_sum(array_map($value, $list));
        $flm = fn (string $section): array => $hasSaved('flm')
            ? array_filter($rows('flm'), fn (array $r): bool => ($r['section'] ?? '') === $section && ($r['row_type'] ?? '') === 'mark')
            : [];
        $dayPlan = fn (string $key): array => [
            $sum($hasSaved($key) ? $rows($key) : [], fn (array $r): int => (int) (($r['target'] ?? 0) > 0 ? $r['target'] : ($r['rencana_count'] ?? 0))),
            $sum($hasSaved($key) ? $rows($key) : [], fn (array $r): int => (int) ($r['realisasi_count'] ?? 0)),
        ];
        $thisMonth = fn (string $key, string $field = 'months'): int => count(array_filter(
            $hasSaved($key) ? $rows($key) : [],
            fn (array $r): bool => trim((string) (($r[$field] ?? [])[(string) $month] ?? '')) !== '',
        ));
        $weeks = fn (array $keys): int => count(array_filter((array) $keys, fn ($k): bool => str_starts_with((string) $k, $month.'-')));
        // The default rows printed for a jadwal not saved yet do not count in the resume.
        $savedRows = fn (string $key): array => $hasSaved($key) ? $rows($key) : [];
        $meeting = array_filter($savedRows('meeting_shift'), fn (array $r): bool => ($r['row_type'] ?? '') !== 'shift');
        $performanceRows = $hasSaved('performance_test') ? $rows('performance_test') : [];
        // Keys are month numbers since 2026-12-05; a machine tested at 50, 75 and 100% in a month is one target.
        $inMonth = fn (array $keys): bool => in_array((string) $month, OperasiPerformanceTestMesin::monthKeys($keys), true);
        $performanceTarget = $sum($performanceRows, fn (array $r): int => $inMonth([...($r['beban_50'] ?? []), ...($r['beban_75'] ?? []), ...($r['beban_100'] ?? [])]) ? 1 : 0);
        $performanceRealisasi = $sum($performanceRows, fn (array $r): int => $inMonth($r['realisasi'] ?? []) ? 1 : 0);
        $ikRealisasi = OperasiInstruksiKerja::query()
            ->where('unit_id', $unit->id)
            ->where(function ($q) use ($year, $month): void {
                $q->where(function ($sub) use ($year, $month): void {
                    $sub->whereNotNull('tanggal')
                        ->whereYear('tanggal', $year)
                        ->whereMonth('tanggal', $month);
                })->orWhere(function ($sub) use ($year, $month): void {
                    $sub->whereNull('tanggal')
                        ->whereYear('created_at', $year)
                        ->whereMonth('created_at', $month);
                });
            })
            ->count();

        $aplikasi = InputAplikasi::totals('operasi', $unit->id, $year, $month);

        $kegiatan = $hasSaved('kegiatan') ? $rows('kegiatan') : [];
        $activities = [
            'Jadwal Kegiatan Operasi (Harian, Mingguan, Bulanan & Non Rutin)' => [
                $sum($kegiatan, fn (array $r): int => (int) ($r['target'] ?? 0)),
                $sum($kegiatan, fn (array $r): int => (int) ($r['realisasi_count'] ?? 0)),
            ],
            'Jadwal First Line Maintenance (Rutin)' => [$sum($flm('rutin'), fn (array $r): int => (int) ($r['target'] ?? 0)), $sum($flm('rutin'), fn (array $r): int => (int) ($r['realisasi'] ?? 0))],
            'Jadwal First Line Maintenance (Non Rutin)' => [$sum($flm('non_rutin'), fn (array $r): int => (int) ($r['target'] ?? 0)), $sum($flm('non_rutin'), fn (array $r): int => (int) ($r['realisasi'] ?? 0))],
            'Jadwal 5S5R' => $dayPlan('program_5s5r'),
            'Jadwal Meeting Shift Operator' => [$sum($meeting, fn (array $r): int => (int) ($r['target'] ?? 0)), $sum($meeting, fn (array $r): int => (int) ($r['realisasi'] ?? 0))],
            'Jadwal Inventarisasi Tools & Material Operasi' => $dayPlan('inventarisasi'),
            'Jadwal Instruksi Kerja (IK)' => [$thisMonth('pembuatan_ik'), $ikRealisasi],
            'Jadwal Pembuatan Data Teknis' => [$thisMonth('data_teknis'), $thisMonth('data_teknis', 'realisasi')],
            'Jadwal Pemeriksaan Instalasi Blackstart' => [
                $sum($rows('blackstart'), fn (array $r): int => $weeks($r['rencana'] ?? [])),
                $sum($rows('blackstart'), fn (array $r): int => $weeks($r['realisasi'] ?? [])),
            ],
            'Jadwal Pelaksanaan Performance Test Mesin Pembangkit' => [$performanceTarget, $performanceRealisasi],
            // Only the named aplikasi: the empty lines of the sheet print a target too.
            'Input Data Aplikasi Pembangkit' => [$aplikasi['target'] ?? 0, $aplikasi['realisasi'] ?? 0],
        ];

        $list = [];
        $percentages = [];
        foreach ($activities as $deskripsi => [$target, $realisasi]) {
            $list[] = [
                'no' => count($list) + 1,
                'deskripsi' => $deskripsi,
                'target' => $target,
                'realisasi' => $realisasi,
                'analisa' => $target > 0 ? round($realisasi / $target * 100).'%' : '-',
            ];
            if ($target > 0) {
                $percentages[] = $realisasi / $target * 100;
            }
        }

        $count = max(1, count($list));
        $bars = array_map(fn (array $r): array => [
            'label' => str_replace(['Jadwal ', 'Pelaksanaan ', ' (Harian, Mingguan, Bulanan & Non Rutin)'], '', $r['deskripsi']),
            'target' => $r['target'],
            'realisasi' => $r['realisasi'],
        ], $list);

        return [
            'rows' => $list,
            'summary' => [
                'target' => round(array_sum(array_column($list, 'target')) / $count, 1),
                'realisasi' => round(array_sum(array_column($list, 'realisasi')) / $count, 1),
                'analisa' => $percentages !== [] ? round(array_sum($percentages) / count($percentages)).'%' : '-',
            ],
            'kesimpulan' => self::kesimpulan($bars),
            'charts' => [
                'gauge' => $this->charts->capaianGauge('Rata-rata Capaian', $bars),
                'capaian' => $this->charts->capaianBars('Capaian Setiap Kegiatan', $bars),
            ],
        ];
    }

    /**
     * The resume in one or two sentences: best and weakest kegiatan this month.
     *
     * @param  list<array{label: string, target: int, realisasi: int}>  $rows
     */
    private static function kesimpulan(array $rows): string
    {
        $scheduled = array_values(array_filter($rows, fn (array $r): bool => $r['target'] > 0));
        if ($scheduled === []) {
            return 'Belum ada kegiatan operasi yang dijadwalkan bulan ini.';
        }

        $percent = fn (array $r): int => (int) round($r['realisasi'] / $r['target'] * 100);
        usort($scheduled, fn (array $a, array $b): int => $b['realisasi'] / $b['target'] <=> $a['realisasi'] / $a['target']);
        [$best, $worst] = [$scheduled[0], $scheduled[count($scheduled) - 1]];
        $none = array_column(array_filter($scheduled, fn (array $r): bool => $r['realisasi'] <= 0), 'label');
        if ($none !== [] && count($none) < count($scheduled)) {
            return "Capaian tertinggi: {$best['label']} ({$percent($best)}%). Belum ada realisasi: ".(count($none) > 3 ? count($none).' kegiatan' : implode(', ', $none)).'.';
        }

        return $percent($best) === $percent($worst)
            ? 'Capaian setiap kegiatan '.$percent($best).'%.'
            : "Capaian tertinggi: {$best['label']} ({$percent($best)}%). Terendah: {$worst['label']} ({$percent($worst)}%).";
    }

    /**
     * Lembar Pengesahan (Memeriksa Koordinator Operasi · Menyetujui TL
     * Pemeliharaan · Mengesahkan Manager UL) and the in-report block (Project
     * Leader · Office Operasi) of the unit, from the report workflow.
     *
     * @return array{tempat_tanggal: string, blocks: array{pengesahan: string, laporan: string}}
     */
    public function pengesahan(Unit $unit, int $month, int $year): array
    {
        return [
            'tempat_tanggal' => 'Kendari, '.Indonesian::longDate(Carbon::create($year, $month, 1)->addMonth()),
            'blocks' => $this->workflows->signatureBlocks(ReportModule::Operasi, $unit, $month, $year),
        ];
    }
}
