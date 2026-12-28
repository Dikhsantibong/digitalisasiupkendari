<?php

namespace App\Services\UpKendari;

use App\Http\Controllers\PublicMediaController;
use App\Http\Controllers\UpKendari\FormulirController;
use App\Http\Controllers\UpKendari\JadwalController;
use App\Http\Controllers\UpKendari\ProjectController;
use App\Models\UpKendariFormulirRecord;
use App\Models\UpKendariProjectRecord;
use App\Services\Operator\PresenceRecorder;
use App\Services\Reports\ScopedHtmlFragment;
use App\Support\Indonesian;
use App\Support\PdfPhoto;
use App\Support\SafeRegex;
use App\Support\UpKendariFormulir;
use App\Support\UpKendariJadwal;
use App\Support\UpKendariProject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * The Laporan CBM, PDM & Maturity Level UPDK Kendari of a semester (user,
 * 2026-12-24): Sampul, Daftar Isi (with the Lampiran), Resume Statistik, then
 * one section per item of the Daftar Isi. Each table is the PDF view of its own
 * page, embedded as a scoped fragment like in the Laporan PdM. An item whose
 * format the user has not given yet (`format` = false) says it has no data.
 *
 * @phpstan-type Item array{no: string, title: string, level: int, key: string|null, orientation: string, saved: bool, format: bool, empty: string, views: (\Closure(): list<array{0: string, 1: array<string, mixed>}>)|null}
 */
class LaporanBuilder
{
    public const TITLE = 'LAPORAN CBM, PDM & MATURITY LEVEL UPDK KENDARI';

    public function __construct(
        private readonly ScopedHtmlFragment $fragments,
        private readonly ProjectSheets $project,
        private readonly LaporanStatistics $statistics,
    ) {}

    public static function periodLabel(int $semester, int $year): string
    {
        return 'Semester '.($semester === 1 ? 'I' : 'II').' Tahun '.$year;
    }

    /**
     * @return list<int>
     */
    public static function months(int $semester): array
    {
        return $semester === 1 ? range(1, 6) : range(7, 12);
    }

    /**
     * The Daftar Isi with whether each item has data, without rendering anything.
     *
     * @return list<array{no: string, title: string, level: int, key: string|null, saved: bool, format: bool}>
     */
    public function contents(int $semester, int $year): array
    {
        return array_map(
            fn (array $item): array => collect($item)->only(['no', 'title', 'level', 'key', 'saved', 'format'])->all(),
            $this->outline($this->source($semester, $year)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function build(int $semester, int $year): array
    {
        $source = $this->source($semester, $year);
        $outline = $this->outline($source);
        $parts = [];
        $styles = [];

        foreach ($outline as $item) {
            if ($item['key'] === null) {
                continue;
            }

            $views = $item['saved'] && $item['views'] !== null ? ($item['views'])() : [];
            if ($views === []) {
                $parts[] = [...$this->part($item, 0), 'scope' => null, 'body' => null];
            }
            foreach ($views as $index => [$view, $data]) {
                // A sheet sizes its rows by its own content: every item has its own styles.
                $scope = 'upk-v-'.$item['key'].'-'.Str::slug(str_replace('.', '-', $view));
                // The logos by path: the PDF puts them in once, the document stays small.
                $html = View::make($view, [...$data, 'inReport' => true, 'logoLeft' => '/logo/sidebar-logo.png', 'logoRight' => '/logo/mkp.jpg'])->render();
                $fragment = $this->fragments->extract($html, $scope);
                $styles[$scope] = $fragment['css'];
                $parts[] = [...$this->part($item, $index), 'scope' => $scope, 'body' => $fragment['body']];
            }
        }

        $resume = $this->statistics->resume($source['visits'], $source['formulir'], $source['project'], lcfirst(self::periodLabel($semester, $year)), $source['valid_on']);

        return [
            'document' => [
                'number' => sprintf('LAP-CBM-PDM/UP-KENDARI/SMT-%s/%d', $semester === 1 ? 'I' : 'II', $year),
                'title' => self::TITLE,
                'grid_name' => 'Laporan CBM PDM',
            ],
            'report' => [
                'unit' => ['name' => 'UP Kendari'],
                'period' => ['semester' => $semester, 'year' => $year, 'label' => self::periodLabel($semester, $year)],
                'team' => $source['project']['tim-maturity-level']->map(fn (UpKendariProjectRecord $r): string => (string) ($r->data['nama'] ?? ''))->filter()->values()->all(),
                'resume' => $resume,
                'resume_charts' => $this->statistics->resumeCharts($resume, $source['visits'], $source['formulir'], $source['months']),
            ],
            'outline' => array_map(fn (array $item): array => collect($item)->only(['no', 'title', 'level', 'key', 'saved', 'format'])->all(), $outline),
            'parts' => $parts,
            'styles' => implode("\n", $styles),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function bodyHtml(array $data): string
    {
        return View::make('up-kendari.laporan.document-body', ['data' => $data])->render();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function letterhead(array $data): string
    {
        return View::make('up-kendari.laporan.letterhead', ['data' => $data])->render();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function contentStyles(array $data): string
    {
        return View::make('up-kendari.laporan.styles')->render()."\n".$data['styles'];
    }

    /**
     * The photos of the document, which it shows by URL, as data URIs for dompdf.
     */
    public function embedPhotos(string $html): string
    {
        $prefixes = [
            '/media/public/' => 'public',
            '/up-kendari/berkas/' => ProjectSheets::DISK,
        ];

        return SafeRegex::replaceCallback(
            '#src=(["\'])(?!data:)(?:https?://[^/"\']+)?(/media/public/|/up-kendari/berkas/)([^"\'?]+)[^"\']*\1#i',
            function (array $match) use ($prefixes): string {
                $prefix = strtolower($match[2]);
                $path = rawurldecode($match[3]);
                // Only the folders this report prints from.
                $path = $prefix === '/up-kendari/berkas/' ? 'up-kendari/'.$path : $path;
                if (str_contains($path, '..') || ! str_starts_with($path, 'up-kendari/')) {
                    return 'src=""';
                }

                return 'src="'.(PdfPhoto::dataUri($path, $prefixes[$prefix]) ?? '').'"';
            },
            $html,
        );
    }

    /**
     * The PDF files of the Lampiran, in the order of the Daftar Isi: they
     * follow the last page of the report.
     *
     * @return list<array{path: string, title: string, name: string}>
     */
    public function attachments(int $semester, int $year): array
    {
        $source = $this->source($semester, $year);
        $records = $source['project']['daftar-ik'];
        foreach (UpKendariProject::LAMPIRAN as $kind) {
            $records = $records->concat($this->lampiranOf($source, $kind));
        }

        return $records->flatMap(fn (UpKendariProjectRecord $record): array => collect($record->files ?? [])
            ->filter(fn (array $file): bool => ProjectSheets::isPdf($file['path']))
            ->map(fn (array $file): array => ['path' => $file['path'], 'name' => $file['name'], 'title' => (string) ($record->data['judul'] ?? '')])
            ->all())->values()->all();
    }

    /**
     * Changes whenever an attached PDF does.
     *
     * @param  list<array{path: string, title: string, name: string}>  $attachments
     */
    public function attachmentsSignature(array $attachments): string
    {
        $disk = Storage::disk(ProjectSheets::DISK);

        return sha1((string) json_encode(array_map(fn (array $file): array => [
            ...$file, $disk->exists($file['path']) ? [$disk->size($file['path']), $disk->lastModified($file['path'])] : null,
        ], $attachments)));
    }

    /**
     * Everything the report reads, once.
     *
     * @return array{semester: int, year: int, months: list<int>, valid_on: Carbon, visits: array<string, array{title: string, planned: bool, rencana: list<int>, realisasi: list<int>}>, formulir: Collection<int, UpKendariFormulirRecord>, project: array<string, Collection<int, UpKendariProjectRecord>>}
     */
    private function source(int $semester, int $year): array
    {
        $months = self::months($semester);
        $from = Carbon::create($year, $months[0], 1)->startOfDay();
        $to = $from->copy()->addMonths(5)->endOfMonth()->startOfDay();
        $today = Carbon::now(PresenceRecorder::TIMEZONE)->startOfDay();

        return [
            'semester' => $semester,
            'year' => $year,
            'months' => $months,
            // A certificate is judged on the last day of the semester, or today while it runs.
            'valid_on' => $today->toDateString() < $to->toDateString() ? $today : $to,
            'visits' => $this->statistics->visits($year, $months),
            'formulir' => UpKendariFormulirRecord::query()->ofOpenSites()->with('site:id,name')
                ->whereDate('measured_at', '>=', $from)->whereDate('measured_at', '<=', $to)
                ->orderBy('measured_at')->orderBy('id')->get(),
            'project' => collect(UpKendariProject::keys())
                ->mapWithKeys(fn (string $input): array => [$input => $this->project->records($input, $from, $to)])->all(),
        ];
    }

    /**
     * The Daftar Isi of the user, with the Daftar Lampiran as its last chapter.
     *
     * @param  array<string, mixed>  $source  {@see source()}
     * @return list<array<string, mixed>>
     */
    private function outline(array $source): array
    {
        $year = $source['year'];
        $project = $source['project'];
        $heading = fn (string $no, string $title, int $level = 0): array => $this->item($no, $title, $level);
        $table = fn (string $no, string $title, int $level, string $input): array => $this->item(
            $no, $title, $level, $input, $project[$input]->isNotEmpty(),
            fn (): array => [$this->withPhotoUrls($this->project->pdfView($input, $project[$input]), $project[$input])],
            empty: "Belum ada data {$title}. Isi di menu Input Project.",
        );
        $jadwal = fn (string $no, string $title, string $key): array => $this->item(
            $no, $title, 2, 'jadwal-'.$key, $source['visits'][$key]['planned'],
            fn (): array => [app(JadwalController::class)->pdfView($key, $year)],
            empty: UpKendariJadwal::SHEETS[$key]['title']." tahun {$year} belum diisi.",
        );
        $waiting = fn (string $no, string $title, int $level, string $key): array => $this->item(
            $no, $title, $level, $key, format: false, empty: "{$title}: belum ada data.",
        );
        $recap = fn (string $no, string $title, string $formulir): array => $this->item(
            $no, $title, 2, 'ukur-'.$formulir, $source['formulir']->where('formulir', $formulir)->isNotEmpty(),
            fn (): array => [$this->recapView($formulir, $title, $source)],
            empty: 'Belum ada '.UpKendariFormulir::FORMS[$formulir]['title'].' di semester ini.',
        );

        return [
            $heading('1.', 'IK DAN SERTIFIKAT'),
            $table('1.1', 'Daftar IK', 1, 'daftar-ik'),
            $heading('1.2', 'Daftar Sertifikat', 1),
            $table('1.2.1', 'Sertifikat Kompetensi', 2, 'sertifikat-kompetensi'),
            $table('1.2.2', 'Sertifikat Peralatan', 2, 'sertifikat-peralatan'),
            $table('1.3', 'Daftar Data Teknis', 1, 'data-teknis'),

            $heading('2.', 'LAPORAN CBM & PDM'),
            $heading('2.1', 'Data Peralatan', 1),
            $this->item('2.1.1', 'Data Peralatan', 2, 'data-peralatan', $project['data-teknis']->isNotEmpty(),
                fn (): array => [$this->project->equipmentView($project['data-teknis'])], empty: 'Belum ada data peralatan. Isi di menu Input Project.'),
            $waiting('2.1.2', 'Jadwal Inventarisasi Peralatan', 2, 'jadwal-inventarisasi'),
            $waiting('2.2', 'Jadwal Pembuatan Instruksi Kerja (IK)', 1, 'jadwal-pembuatan-ik'),
            $heading('2.3', 'Jadwal Visit CBM & PDM', 1),
            $jadwal('2.3.1', 'Jadwal Visit Tim CBM UP', 'tim-cbm-pdm'),
            $jadwal('2.3.2', 'Jadwal Visit Tim CBM Internal', 'cbm-quarterly'),
            $waiting('2.3.3', 'Jadwal Pengukuran Oli', 2, 'jadwal-pengukuran-oli'),
            $jadwal('2.3.4', 'Jadwal Pengukuran Air Pendingin', 'air-pendingin'),
            $heading('2.4', 'Data Pengukuran', 1),
            $recap('2.4.1', 'Formulir Ukur Oli', 'kualitas-oli'),
            $recap('2.4.2', 'Formulir Ukur Air Pendingin', 'kualitas-air'),
            $recap('2.4.3', 'Formulir Ukur Pembakaran', 'tekanan-pembakaran'),
            $recap('2.4.4', 'Formulir Ukur Vibrasi', 'vibrasi-rotation'),
            $waiting('2.4.5', 'Formulir Ukur Flashover', 2, 'ukur-flashover'),
            $recap('2.4.6', 'Formulir Ukur Kebisingan', 'kebisingan'),
            $this->item('2.5', 'Dashboard Statistik', 1, 'dashboard-statistik',
                $source['formulir']->isNotEmpty() || collect($source['visits'])->contains(fn (array $visit): bool => array_sum($visit['rencana']) + array_sum($visit['realisasi']) > 0),
                fn (): array => [['up-kendari.laporan.dashboard-pdf', [
                    ...$this->project->letterhead('DASHBOARD STATISTIK'),
                    'period' => self::periodLabel($source['semester'], $year),
                    'sections' => $this->statistics->dashboard($source['visits'], $source['formulir'], $source['months']),
                ]]],
                empty: 'Belum ada jadwal maupun hasil ukur di semester ini.'),

            $heading('3.', 'LAMPIRAN'),
            $this->lampiran($source, '3.1', 'Dokumentasi Kegiatan', 'Dokumentasi Kegiatan'),
            $this->item('3.2', 'Dokumen IK', 1, 'lampiran-ik', $project['daftar-ik']->contains(fn (UpKendariProjectRecord $r): bool => ($r->files ?? []) !== []),
                fn (): array => [$this->lampiranView('DOKUMEN IK', $project['daftar-ik']->filter(fn (UpKendariProjectRecord $r): bool => ($r->files ?? []) !== []))],
                orientation: 'portrait', empty: 'Belum ada berkas IK. Unggah di menu Input Project, Daftar IK.'),
            $this->lampiran($source, '3.3', 'Hasil Pengukuran Oli', 'Hasil Pengukuran Oli', 'kualitas-oli'),
            $this->lampiran($source, '3.4', 'Hasil Pengukuran Air Pendingin', 'Hasil Pengukuran Air Pendingin', 'kualitas-air'),
            $this->lampiran($source, '3.5', 'Hasil Pengukuran BBM', 'Hasil Pengukuran BBM'),
            $this->lampiran($source, '3.6', 'Hasil Pengukuran Tekanan Bahan Bakar', 'Hasil Pengukuran Tekanan Bahan Bakar', 'tekanan-pembakaran'),
            $this->lampiran($source, '3.7', 'Hasil Pengukuran Vibrasi', 'Hasil Pengukuran Vibrasi', 'vibrasi-rotation'),
            $this->lampiran($source, '3.8', 'Hasil Pengukuran Ultrasound', 'Hasil Pengukuran Ultrasound'),
            $this->lampiran($source, '3.9', 'Hasil Pengukuran Kebisingan', null, 'kebisingan'),
        ];
    }

    /**
     * An attachment: the formulir of the semester sheet by sheet, then the
     * photos and files of Dokumentasi & Lampiran.
     *
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    private function lampiran(array $source, string $no, string $title, ?string $kind, ?string $formulir = null): array
    {
        $sheets = $formulir === null ? collect() : $source['formulir']->where('formulir', $formulir)->sortBy(fn (UpKendariFormulirRecord $r): array => [$r->site->name, $r->measured_at->timestamp, $r->id])->values();
        $files = $kind === null ? collect() : $this->lampiranOf($source, $kind);

        return $this->item(
            $no, $title, 1, 'lampiran-'.Str::slug($title), $sheets->isNotEmpty() || $files->isNotEmpty(),
            fn (): array => [
                ...$sheets->map(fn (UpKendariFormulirRecord $record): array => $this->formulirView($record))->all(),
                ...$files->isEmpty() ? [] : [$this->lampiranView($title, $files)],
            ],
            orientation: $sheets->isEmpty() && $files->isNotEmpty() ? 'portrait' : 'landscape',
            empty: "{$title}: belum ada data di semester ini.",
        );
    }

    /**
     * @param  array<string, mixed>  $source
     * @return Collection<int, UpKendariProjectRecord>
     */
    private function lampiranOf(array $source, string $kind): Collection
    {
        return $source['project']['lampiran']->filter(fn (UpKendariProjectRecord $record): bool => ($record->data['jenis'] ?? '') === $kind)->values();
    }

    /**
     * @param  Collection<int, UpKendariProjectRecord>  $records
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function lampiranView(string $title, Collection $records): array
    {
        return ['up-kendari.laporan.lampiran-pdf', [
            ...$this->project->letterhead(mb_strtoupper($title)),
            'items' => $records->map(fn (UpKendariProjectRecord $record): array => [
                'title' => (string) ($record->data['judul'] ?? ''),
                'details' => array_filter([
                    'Nomor' => $record->data['nomor'] ?? '',
                    'Tanggal' => $record->dated_at === null ? '' : Indonesian::longDate(Carbon::instance($record->dated_at)),
                    'Lokasi' => $record->data['lokasi'] ?? '',
                    'Keterangan' => $record->data['keterangan'] ?? '',
                ], fn (string $value): bool => trim($value) !== ''),
                'photos' => $this->photoUrls($record),
                'files' => collect($record->files ?? [])->filter(fn (array $file): bool => ProjectSheets::isPdf($file['path']))->pluck('name')->values()->all(),
            ])->values()->all(),
        ]];
    }

    /**
     * The sheet of one measurement, with its photos by URL: a semester of
     * inlined photos would make the document too heavy to open and to save.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function formulirView(UpKendariFormulirRecord $record): array
    {
        [$view, $data] = app(FormulirController::class)->pdfView($record, embedPhotos: false);

        return [$view, [...$data, 'photos' => collect($record->photos ?? [])
            ->filter(fn (string $path): bool => Storage::disk('public')->exists($path))
            ->map(fn (string $path): string => PublicMediaController::url($path))->values()->all()]];
    }

    /**
     * @param  array{0: string, 1: array<string, mixed>}  $view
     * @param  Collection<int, UpKendariProjectRecord>  $records
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function withPhotoUrls(array $view, Collection $records): array
    {
        [$name, $data] = $view;
        if (isset($data['tools'])) {
            $photos = $records->values()->map(fn (UpKendariProjectRecord $record): array => $this->photoUrls($record));
            $data['tools'] = array_map(fn (array $tool, int $index): array => [...$tool, 'photos' => $photos[$index]], $data['tools'], array_keys($data['tools']));
        }

        return [$name, $data];
    }

    /**
     * @return list<string>
     */
    private function photoUrls(UpKendariProjectRecord $record): array
    {
        return collect($record->files ?? [])
            ->filter(fn (array $file): bool => ! ProjectSheets::isPdf($file['path']) && Storage::disk(ProjectSheets::DISK)->exists($file['path']))
            ->map(fn (array $file): string => ProjectController::fileUrl($file['path']))->values()->all();
    }

    /**
     * One line per measurement of the semester: what was measured, and its
     * status. The full sheets are in the Lampiran.
     *
     * @param  array<string, mixed>  $source
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function recapView(string $formulir, string $title, array $source): array
    {
        $definition = UpKendariFormulir::FORMS[$formulir];
        $measured = UpKendariFormulir::measuredRows($formulir);
        $rowLabels = array_column($definition['rows'], 'label', 'key');
        $wide = count($definition['columns']) === 1;

        return ['up-kendari.laporan.rekap-pdf', [
            ...$this->project->letterhead(mb_strtoupper($title)),
            'period' => self::periodLabel($source['semester'], $source['year']),
            // A single column (dB) with many points turns round: one column per point.
            'columns' => $wide
                ? array_map(fn (string $row): array => ['label' => $rowLabels[$row], 'unit' => $definition['columns'][0]['label']], $measured)
                : array_map(fn (array $column): array => ['label' => $column['label'], 'unit' => $column['unit'] ?? $definition['column_group']], $definition['columns']),
            'points' => ! $wide && count($measured) > 1,
            'records' => $source['formulir']->where('formulir', $formulir)->map(function (UpKendariFormulirRecord $record) use ($formulir, $measured, $rowLabels, $wide): array {
                $values = UpKendariFormulir::values($formulir, $record->values);

                return [
                    'date' => Indonesian::longDate(Carbon::instance($record->measured_at)),
                    'site' => $record->site->name,
                    'engine' => trim(($record->engine ?? '').($record->titik_ambil_data ? " / {$record->titik_ambil_data}" : ''), ' /'),
                    'lines' => $wide
                        ? [['label' => '', 'values' => array_map(fn (string $row): string => (string) reset($values[$row]), $measured)]]
                        : array_map(fn (string $row): array => ['label' => $rowLabels[$row], 'values' => array_values($values[$row])], $measured),
                    'status' => UpKendariDashboard::statusText($formulir, $values),
                    'keterangan' => (string) $record->keterangan,
                ];
            })->values()->all(),
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    private function item(string $no, string $title, int $level, ?string $key = null, bool $saved = false, ?\Closure $views = null, string $orientation = 'landscape', bool $format = true, string $empty = ''): array
    {
        return compact('no', 'title', 'level', 'key', 'saved', 'views', 'orientation', 'format', 'empty');
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{key: string, title: string, no: string, orientation: string, saved: bool, empty: string}
     */
    private function part(array $item, int $index): array
    {
        return [
            'key' => $item['key'].($index === 0 ? '' : '-'.($index + 1)),
            'title' => $item['title'],
            'no' => $item['no'],
            // A missing item is one line under its kop.
            'orientation' => $item['saved'] ? $item['orientation'] : 'portrait',
            'saved' => $item['saved'],
            'empty' => $item['empty'],
        ];
    }
}
