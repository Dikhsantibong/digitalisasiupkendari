<?php

namespace App\Services\Har;

use App\Enums\ReportModule;
use App\Http\Controllers\Har\AbnormalGangguanController;
use App\Http\Controllers\Har\DailyMeetingController;
use App\Http\Controllers\Har\InputAplikasiController;
use App\Http\Controllers\Har\InspeksiP0P5Controller;
use App\Http\Controllers\Har\InstruksiKerjaController;
use App\Http\Controllers\Har\LaporanGangguanController;
use App\Http\Controllers\Har\LembarController;
use App\Http\Controllers\Har\LogbookMutasiController;
use App\Http\Controllers\Har\MaterialPeralatanController;
use App\Http\Controllers\Har\Program5s5rController;
use App\Http\Controllers\Har\TabelController;
use App\Models\HarInspeksiP0P5;
use App\Models\HarLaporanGangguan;
use App\Models\HarLembarRow;
use App\Models\HarMaterialPeralatan;
use App\Models\HarTabelRow;
use App\Models\InputAplikasi;
use App\Models\KondisiAbnormal;
use App\Models\Machine;
use App\Models\Unit;
use App\Services\Reports\FormulirSignatureService;
use App\Services\Reports\ReportWorkflowService;
use App\Services\Reports\ScopedHtmlFragment;
use App\Support\HarLembar\HarLembar;
use App\Support\HarLembar\HarLembars;
use App\Support\HarTabel\HarTabels;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * Assembles the editable HAR monthly-report document: the letterhead metadata
 * (kop + ISO document number), the computed report payload, and the initial
 * rich-text body. The ISO numbers default from config/har.php and stay editable
 * inside the document itself (they are saved with the edited content).
 *
 * After the built-in jadwal sections, every HAR jadwal lembar, formulir
 * (Daily Meeting, Logbook Mutasi Harian, Laporan Gangguan LH-05) and input
 * table (Rekap Laporan Gangguan, Abnormal & Gangguan, Patrol Check, Patrol
 * Check Parameter Mesin, 5S5R) is
 * embedded from its own PDF view as a scoped fragment ("parts"), so the report
 * carries exactly the saved data in the same layout as the standalone PDF.
 */
class HarDocumentBuilder
{
    public function __construct(
        private readonly HarReportBuilder $reports,
        private readonly ReportWorkflowService $workflows,
        private readonly ScopedHtmlFragment $fragments,
        private readonly HarResumeStatistik $resume,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Unit $unit, int $month, int $year): array
    {
        $report = $this->reports->monthly($unit, $month, $year, includeFormulir: false);
        $numbers = (array) config('har.document.numbers', []);
        $signatories = $report['signatories'] ?? $this->reports->resolveSignatories($unit);
        $parts = $this->parts($unit, $month, $year);
        $report['resume_statistik'] = $this->resume->build($unit, $report, $parts['parts']);

        return [
            'document' => [
                'number' => (string) ($numbers['report'] ?? ''),
                'title' => (string) config('har.document.title', 'LAPORAN PEMELIHARAAN (HAR)'),
                'revision' => (string) config('har.document.revision', '00'),
                'numbers' => $numbers,
                'signatories' => $signatories,
                'signature_blocks' => $this->workflows->signatureBlocks(ReportModule::Har, $unit, $month, $year),
            ],
            'report' => $report,
            ...$parts,
        ];
    }

    /**
     * Payload for Laporan Pemeliharaan (Akses 2 / Pengusahaan) without Laporan
     * Project parts (HAR Formulir Project or PdM Jadwal & Input): monthly
     * metrics, WO/SR summaries, Rencana vs Realisasi, Log Kegiatan HARMES,
     * 13 technical formulir sheets, and photo attachments.
     *
     * @return array<string, mixed>
     */
    public function buildPengusahaan(Unit $unit, int $month, int $year): array
    {
        $report = $this->reports->monthly($unit, $month, $year, includeJadwal: false);
        $numbers = (array) config('har.document.numbers', []);
        $signatories = $report['signatories'] ?? $this->reports->resolveSignatories($unit);

        return [
            'document' => [
                'number' => (string) ($numbers['report'] ?? ''),
                'title' => (string) config('har.document.title', 'LAPORAN PEMELIHARAAN (HAR)'),
                'revision' => (string) config('har.document.revision', '00'),
                'numbers' => $numbers,
                'signatories' => $signatories,
                'signature_blocks' => $this->workflows->signatureBlocks(ReportModule::HarPengusahaan, $unit, $month, $year),
            ],
            'report' => $report,
            'parts' => [],
            'styles' => '',
        ];
    }

    /**
     * The initial rich-text body (letterhead + all report sections) shown in the
     * text editor and used for the text-mode PDF.
     *
     * @param  array<string, mixed>  $data
     */
    public function bodyHtml(array $data): string
    {
        return View::make('har.laporan.document-body', [
            'data' => $data,
            'resumeCharts' => $this->resume->charts($data['report']),
        ])->render();
    }

    public function pengusahaanBodyHtml(array $data): string
    {
        return View::make('har.laporan.pengusahaan-body', ['data' => $data])->render();
    }

    /**
     * The letterhead banner shown above the spreadsheet editor and prepended to
     * the grid-mode PDF.
     *
     * @param  array<string, mixed>  $data
     */
    public function letterhead(array $data): string
    {
        return View::make('har.laporan.letterhead', ['data' => $data])->render();
    }

    /**
     * The report styles plus every embedded part's scoped styles.
     *
     * @param  array<string, mixed>|null  $data
     */
    public function contentStyles(?array $data = null): string
    {
        return trim(View::make('har.laporan.styles')->render()."\n".($data['styles'] ?? ''));
    }

    /**
     * @return array{parts: list<array{group: string, key: string, title: string, orientation: string, saved: bool, toc: bool, scope: string, body: string}>, styles: string}
     */
    private function parts(Unit $unit, int $month, int $year): array
    {
        return $this->renderSources($this->sources($unit, $month, $year));
    }

    /**
     * @param  list<array{group: string, key: string, title: string, orientation: string, saved: bool, toc?: bool, view: \Closure(): array{0: string, 1: array<string, mixed>}}>  $sources
     * @return array{parts: list<array{group: string, key: string, title: string, orientation: string, saved: bool, toc: bool, scope: string, body: string}>, styles: string}
     */
    private function renderSources(array $sources): array
    {
        return FormulirSignatureService::withUrlQr(function () use ($sources): array {
            $parts = [];
            $styles = [];

            foreach ($sources as $source) {
                [$view, $data] = ($source['view'])();
                $scope = 'har-v-'.Str::slug(str_replace('.', '-', $view));
                $fragment = $this->fragments->extract(View::make($view, $data)->render(), $scope);
                $styles[$scope] = $fragment['css'];

                $parts[] = [
                    'group' => $source['group'],
                    'key' => $source['key'],
                    'title' => $source['title'],
                    'orientation' => $source['orientation'],
                    'saved' => $source['saved'],
                    'toc' => (bool) ($source['toc'] ?? true),
                    'scope' => $scope,
                    'body' => $fragment['body'],
                ];
            }

            return ['parts' => $parts, 'styles' => implode("\n", $styles)];
        });
    }

    /**
     * Every embedded table of the report in Daftar Isi order. Per-machine
     * lembar print one table per machine with saved data, or the blank sheet
     * of the first machine when nothing is saved yet.
     *
     * @return list<array{group: string, key: string, title: string, orientation: string, saved: bool, view: \Closure(): array{0: string, 1: array<string, mixed>}}>
     */
    private function sources(Unit $unit, int $month, int $year): array
    {
        $sources = [];

        foreach (HarLembars::all() as $lembar) {
            if ($lembar->menu() === 'jadwal') {
                array_push($sources, ...$this->lembarSources($lembar, 'jadwal', $unit, $month, $year));
            }
        }

        array_push($sources, ...$this->formulirSources($unit, $month, $year));

        $tabels = app(TabelController::class);
        foreach (HarTabels::all() as $tabel) {
            $sources[] = [
                'group' => 'input',
                'key' => 'tabel-'.$tabel->key(),
                'title' => $tabel->title(),
                'orientation' => $tabel->orientation(),
                'saved' => HarTabelRow::query()->where(['unit_id' => $unit->id, 'tabel' => $tabel->key(), 'year' => $year, 'month' => $month])->exists()
                    || $tabel->linkedRows($unit, $month, $year) !== [],
                'view' => fn (): array => $tabels->pdfView($tabel, $unit, $month, $year),
            ];
        }

        $sources[] = [
            'group' => 'input',
            'key' => 'tabel-abnormal-gangguan',
            'title' => 'Laporan Kondisi Abnormal dan Gangguan Pembangkit',
            'orientation' => 'landscape',
            'saved' => KondisiAbnormal::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->exists(),
            'view' => fn (): array => app(AbnormalGangguanController::class)->pdfView($unit, $month, $year),
        ];

        foreach (HarLembars::all() as $lembar) {
            if ($lembar->menu() === 'input') {
                array_push($sources, ...$this->lembarSources($lembar, 'input', $unit, $month, $year));
            }
        }

        // Patrol Check Parameter Mesin is no longer a Pemeliharaan input (user,
        // 2026-11-24): the machine readings live in the Logsheet Operator.

        // Job Card Pemeliharaan P0 - P5 (user 2026-12-02): one per machine checked in the month.
        $p0p5Machines = HarInspeksiP0P5::query()->where('unit_id', $unit->id)
            ->whereYear('inspection_date', $year)->whereMonth('inspection_date', $month)
            ->distinct()->pluck('machine_id');
        foreach (Machine::query()->whereIn('id', $p0p5Machines)->orderBy('name')->get() as $p0p5Machine) {
            $sources[] = [
                'group' => 'input',
                'key' => 'job-card-p0-p5-'.$p0p5Machine->id,
                'title' => 'Job Card Pemeliharaan P0 - P5 — '.$p0p5Machine->name,
                'orientation' => 'landscape',
                'saved' => true,
                'view' => fn (): array => app(InspeksiP0P5Controller::class)->pdfView($unit, $p0p5Machine, $month, $year, inlineQr: false),
            ];
        }

        array_push($sources, ...$this->program5s5rSources($unit, $month, $year));

        $sources[] = [
            'group' => 'input',
            'key' => 'material-peralatan',
            'title' => 'Laporan Material dan Peralatan',
            'orientation' => 'landscape',
            'saved' => HarMaterialPeralatan::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->exists(),
            'view' => fn (): array => app(MaterialPeralatanController::class)->pdfView($unit, $month, $year),
        ];

        $sources[] = [
            'group' => 'input',
            'key' => 'input-aplikasi',
            'title' => 'Laporan Input Data Aplikasi Online Pemeliharaan',
            'orientation' => 'landscape',
            'saved' => InputAplikasi::period('har', $unit->id, $year, $month)->exists(),
            'view' => fn (): array => app(InputAplikasiController::class)->pdfView($unit, $month, $year),
        ];

        array_push($sources, ...$this->instruksiKerjaSources($unit, $month, $year));

        return $sources;
    }

    /**
     * Program 5S5R Pemeliharaan split per day so parallel workers render and
     * cache each day independently instead of one giant multi-photo table.
     *
     * @return list<array{group: string, key: string, title: string, orientation: string, saved: bool, toc?: bool, view: \Closure(): array{0: string, 1: array<string, mixed>}}>
     */
    private function program5s5rSources(Unit $unit, int $month, int $year): array
    {
        [$view, $data] = app(Program5s5rController::class)->pdfView($unit, $month, $year);
        $hasSaved = (bool) ($data['has_saved'] ?? false);
        $byDay = collect($data['slots'] ?? [])->groupBy('day');

        if (! $hasSaved || $byDay->count() <= 1) {
            return [[
                'group' => 'input',
                'key' => 'program-5s5r',
                'title' => 'Program Kegiatan 5S5R Pemeliharaan',
                'orientation' => 'landscape',
                'saved' => $hasSaved,
                'toc' => true,
                'view' => fn (): array => [$view, $data],
            ]];
        }

        $sources = [];
        $index = 0;
        foreach ($byDay as $day => $daySlots) {
            $sources[] = [
                'group' => 'input',
                'key' => $index === 0 ? 'program-5s5r' : "program-5s5r-d{$day}",
                'title' => $index === 0 ? 'Program Kegiatan 5S5R Pemeliharaan' : "Program Kegiatan 5S5R Pemeliharaan — Tgl {$day}",
                'orientation' => 'landscape',
                'saved' => true,
                'toc' => $index === 0,
                'view' => fn (): array => [$view, [...$data, 'slots' => $daySlots->values()->all()]],
            ];
            $index++;
        }

        return $sources;
    }

    /**
     * The Instruksi Kerja (IK) made in the month, one section per IK so large
     * months render in parallel; none when no IK was made that month.
     *
     * @return list<array{group: string, key: string, title: string, orientation: string, saved: bool, toc?: bool, view: \Closure(): array{0: string, 1: array<string, mixed>}}>
     */
    private function instruksiKerjaSources(Unit $unit, int $month, int $year): array
    {
        $pdfView = app(InstruksiKerjaController::class)->monthPdfView($unit, $month, $year);
        if ($pdfView === null) {
            return [];
        }

        [$view, $data] = $pdfView;
        $sources = [];
        foreach (array_values($data['docs'] ?? []) as $index => $doc) {
            $sources[] = [
                'group' => 'input',
                'key' => $index === 0 ? 'instruksi-kerja' : 'instruksi-kerja-'.($doc['id'] ?? $index),
                'title' => $index === 0 ? 'Instruksi Kerja (IK) Pemeliharaan' : 'Instruksi Kerja (IK) Pemeliharaan #'.($index + 1),
                'orientation' => 'portrait',
                'saved' => true,
                'toc' => $index === 0,
                'view' => fn (): array => [$view, [...$data, 'docs' => [$doc]]],
            ];
        }

        return $sources;
    }

    /**
     * HAR formulir parts (Daily Meeting, Logbook Mutasi Harian, Laporan Gangguan LH-05).
     * Daily Meeting and Logbook Mutasi split one section per meeting/day so parallel
     * workers render and cache each sheet independently.
     *
     * @return list<array{group: string, key: string, title: string, orientation: string, saved: bool, toc?: bool, view: \Closure(): array{0: string, 1: array<string, mixed>}}>
     */
    private function formulirSources(Unit $unit, int $month, int $year): array
    {
        $sources = [];

        $meetings = app(DailyMeetingController::class);
        $meetingRows = $meetings->meetings($unit, $month, $year);
        if ($meetingRows->isEmpty()) {
            $sources[] = [
                'group' => 'formulir',
                'key' => 'daily-meeting',
                'title' => 'Formulir Daily Meeting Pemeliharaan',
                'orientation' => 'portrait',
                'saved' => false,
                'toc' => true,
                'view' => fn (): array => $meetings->pdfView($unit, collect(), inlineQr: false),
            ];
        } else {
            foreach ($meetingRows->values() as $index => $meeting) {
                $sources[] = [
                    'group' => 'formulir',
                    'key' => $index === 0 ? 'daily-meeting' : 'daily-meeting-'.$meeting->id,
                    'title' => $index === 0 ? 'Formulir Daily Meeting Pemeliharaan' : 'Formulir Daily Meeting Pemeliharaan — '.$meeting->tanggal->format('d/m/Y'),
                    'orientation' => 'portrait',
                    'saved' => true,
                    'toc' => $index === 0,
                    'view' => fn (): array => $meetings->pdfView($unit, collect([$meeting]), inlineQr: false),
                ];
            }
        }

        $logbook = app(LogbookMutasiController::class);
        $logbookRows = $logbook->logbooks($unit, $month, $year);
        if ($logbookRows->isEmpty()) {
            $sources[] = [
                'group' => 'formulir',
                'key' => 'logbook-mutasi',
                'title' => 'Logbook Mutasi Harian Tim Pemeliharaan',
                'orientation' => 'portrait',
                'saved' => false,
                'toc' => true,
                'view' => fn (): array => $logbook->pdfView($unit, collect()),
            ];
        } else {
            foreach ($logbookRows->values() as $index => $row) {
                $sources[] = [
                    'group' => 'formulir',
                    'key' => $index === 0 ? 'logbook-mutasi' : 'logbook-mutasi-'.$row->id,
                    'title' => $index === 0 ? 'Logbook Mutasi Harian Tim Pemeliharaan' : 'Logbook Mutasi Harian Tim Pemeliharaan — '.$row->tanggal->format('d/m/Y'),
                    'orientation' => 'portrait',
                    'saved' => true,
                    'toc' => $index === 0,
                    'view' => fn (): array => $logbook->pdfView($unit, collect([$row])),
                ];
            }
        }

        $gangguan = app(LaporanGangguanController::class);
        $reports = $gangguan->reports($unit, $month, $year);
        $lh05 = $reports->isNotEmpty() ? $reports->all() : [new HarLaporanGangguan(['unit_id' => $unit->id, 'year' => $year])];
        foreach ($lh05 as $index => $report) {
            $sources[] = [
                'group' => 'formulir',
                'key' => 'laporan-gangguan-lh05'.($report->exists ? '-'.$report->id : ''),
                'title' => 'Formulir Laporan Gangguan (LH-05)'.(count($lh05) > 1 ? ' #'.($index + 1) : ''),
                'orientation' => 'portrait',
                'saved' => $report->exists,
                'view' => fn (): array => $gangguan->pdfView($unit, $report),
            ];
        }

        return $sources;
    }

    /**
     * @return list<array{group: string, key: string, title: string, orientation: string, saved: bool, view: \Closure(): array{0: string, 1: array<string, mixed>}}>
     */
    private function lembarSources(HarLembar $lembar, string $group, Unit $unit, int $month, int $year): array
    {
        $saved = fn () => HarLembarRow::query()->where('unit_id', $unit->id)->where('lembar', $lembar->key())
            ->where('year', $year)->where('month', $lembar->yearly() ? 0 : $month);
        $controller = app(LembarController::class);

        $machines = [null];
        if ($lembar->perMachine()) {
            $subjects = $saved()->distinct()->pluck('subject')->map(fn (string $id): int => (int) $id)->all();
            $machines = $subjects !== []
                ? Machine::query()->whereIn('id', $subjects)->orderBy('name')->get()->all()
                : [Machine::query()->where('unit_id', $unit->id)->orderBy('name')->first()];
        }

        return array_map(fn (?Machine $machine): array => [
            'group' => $group,
            'key' => 'lembar-'.$lembar->key().($machine ? '-'.$machine->id : ''),
            'title' => $lembar->title().($lembar->perMachine() && $machine ? ' — '.$machine->name : ''),
            'orientation' => $lembar->orientation(),
            'saved' => $machine === null ? $saved()->exists() : $saved()->where('subject', (string) $machine->id)->exists(),
            'view' => fn (): array => $controller->pdfView($lembar, $unit, $month, $year, $machine),
        ], $machines);
    }
}
