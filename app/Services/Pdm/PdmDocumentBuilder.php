<?php

namespace App\Services\Pdm;

use App\Enums\ReportModule;
use App\Http\Controllers\Pdm\FormInputController;
use App\Http\Controllers\Pdm\InputAplikasiController;
use App\Http\Controllers\Pdm\InstruksiKerjaController;
use App\Http\Controllers\Pdm\JadwalHarianController;
use App\Http\Controllers\Pdm\JadwalMeetingController;
use App\Http\Controllers\Pdm\JadwalPatrolCheckController;
use App\Http\Controllers\Pdm\JadwalPembuatanIkController;
use App\Http\Controllers\Pdm\JadwalPiketOnCallController;
use App\Http\Controllers\Pdm\KesiapanApdController;
use App\Http\Controllers\Pdm\PermitToWorkController;
use App\Http\Controllers\Pdm\Program5s5rController;
use App\Http\Controllers\Pdm\RealisasiPrediktifController;
use App\Http\Controllers\Pdm\SampleMonitoringController;
use App\Models\HarCombustionPressure;
use App\Models\HarLubeQuality;
use App\Models\HarVibration;
use App\Models\InputAplikasi;
use App\Models\Machine;
use App\Models\PdmFormDocument;
use App\Models\PdmJadwal5s5r;
use App\Models\PdmJadwalHarian;
use App\Models\PdmJadwalMeeting;
use App\Models\PdmJadwalPatrolCheck;
use App\Models\PdmJadwalPembuatanIk;
use App\Models\PdmJadwalPiketOnCall;
use App\Models\PdmKesiapanApd;
use App\Models\PdmRealisasiPrediktif;
use App\Models\PdmSampleMonitoring;
use App\Models\Unit;
use App\Services\Har\HarCombustionPressurePdfBuilder;
use App\Services\Har\HarLubeQualityPdfBuilder;
use App\Services\Har\HarVibrationPdfBuilder;
use App\Services\K3\K3DocumentBuilder;
use App\Services\Reports\FormulirSignatureService;
use App\Services\Reports\ReportWorkflowService;
use App\Services\Reports\ScopedHtmlFragment;
use App\Support\Indonesian;
use App\Support\PdmForms\PdmForm;
use App\Support\PdmForms\PdmForms;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * Assembles the editable Laporan PdM & Maturity Level Pembangkit: Sampul,
 * Daftar Isi, Lembar Pengesahan, then every jadwal (resources/views/pdm/jadwal)
 * and every input table (resources/views/pdm/input). Each table is its own PDF
 * view rendered with exactly the data its page shows — saved rows, or the
 * page's default rows before anything is saved — and embedded as a scoped
 * fragment, so the report always carries the full table and stays editable.
 * Mirrors {@see K3DocumentBuilder}.
 */
class PdmDocumentBuilder
{
    public const TITLE = 'LAPORAN PREDICTIVE DAN MATURITY LEVEL PEMBANGKIT';

    /**
     * Generic forms listed after Realisasi Pemeliharaan Prediktif in the Input menu.
     */
    private const FORMS_AFTER_REALISASI = ['patrol-check-pdm', 'checklist-patrol-check'];

    public function __construct(
        private readonly ScopedHtmlFragment $fragments,
        private readonly ReportWorkflowService $workflows,
    ) {}

    /**
     * @return array{document: array{number: string, title: string, grid_name: string}, report: array<string, mixed>, parts: list<array{group: string, key: string, title: string, orientation: string, saved: bool, scope: string, body: string}>, styles: string}
     */
    public function build(Unit $unit, int $month, int $year): array
    {
        $rendered = $this->renderSources([
            ...$this->sources($unit, $month, $year),
            ...$this->instruksiKerjaSources($unit, $month, $year),
            ...$this->formulirSources($unit, $month, $year),
        ]);

        return [
            'document' => [
                'number' => sprintf('LAP-PDM/%s/%02d/%d', Str::upper(Str::slug($unit->name)), $month, $year),
                'title' => self::TITLE,
                'grid_name' => 'Laporan PdM',
            ],
            'report' => [
                'unit' => ['id' => $unit->id, 'name' => $unit->name],
                'period' => ['month' => $month, 'year' => $year, 'label' => Indonesian::monthName($month).' '.$year],
                'pengesahan' => $this->pengesahan($unit, $month, $year),
            ],
            'parts' => $rendered['parts'],
            'styles' => $rendered['styles'],
        ];
    }

    /**
     * All PdM schedules, input forms, and saved Instruksi Kerja (IK) PdM ready
     * to be embedded into external reports (e.g. Laporan Pemeliharaan).
     *
     * @return array{parts: list<array{group: string, key: string, title: string, orientation: string, saved: bool, scope: string, body: string}>, styles: string}
     */
    public function embeddableParts(Unit $unit, int $month, int $year): array
    {
        $sources = $this->sources($unit, $month, $year);
        $ikView = app(InstruksiKerjaController::class)->pdfView($unit);
        if ($ikView !== null) {
            $sources[] = [
                'group' => 'input',
                'key' => 'instruksi-kerja',
                'title' => 'Instruksi Kerja (IK) PdM',
                'orientation' => 'portrait',
                'saved' => true,
                'view' => fn (): array => $ikView,
            ];
        }

        return $this->renderSources($sources);
    }

    /**
     * @param  list<array{group: string, key: string, title: string, orientation: string, saved: bool, view: \Closure(): array{0: string, 1: array<string, mixed>}}>  $sources
     * @return array{parts: list<array{group: string, key: string, title: string, orientation: string, saved: bool, scope: string, body: string}>, styles: string}
     */
    private function renderSources(array $sources): array
    {
        return FormulirSignatureService::withUrlQr(function () use ($sources): array {
            $parts = [];
            $styles = [];

            foreach ($sources as $source) {
                [$view, $data] = ($source['view'])();
                $scope = 'pdm-v-'.Str::slug(str_replace('.', '-', $view));
                $fragment = $this->fragments->extract(View::make($view, $data)->render(), $scope);
                $styles[$scope] = $fragment['css'];

                $parts[] = [
                    'group' => $source['group'],
                    'key' => $source['key'],
                    'title' => $source['title'],
                    'orientation' => $source['orientation'],
                    'saved' => $source['saved'],
                    'scope' => $scope,
                    'body' => $fragment['body'],
                ];
            }

            return ['parts' => $parts, 'styles' => implode("\n", $styles)];
        });
    }

    /**
     * The Instruksi Kerja (IK) made in the month, as the last table of the
     * report (user, 2026-12-11); none when no IK was made that month.
     *
     * @return list<array{group: string, key: string, title: string, orientation: string, saved: bool, view: \Closure(): array{0: string, 1: array<string, mixed>}}>
     */
    private function instruksiKerjaSources(Unit $unit, int $month, int $year): array
    {
        $view = app(InstruksiKerjaController::class)->monthPdfView($unit, $month, $year);

        return $view === null ? [] : [[
            'group' => 'input',
            'key' => 'instruksi-kerja',
            'title' => 'Instruksi Kerja (IK) PdM',
            'orientation' => 'portrait',
            'saved' => true,
            'view' => fn (): array => $view,
        ]];
    }

    /**
     * Saved Formulir PdM sheets (Tekanan Pembakaran, Tekanan Vibrasi,
     * Kualitas Pelumas) inputted for the unit in the month. Appended as
     * Section VI only when saved records exist, keeping empty reports and
     * existing Section IV/V tables unchanged.
     *
     * @return list<array{group: string, key: string, title: string, orientation: string, saved: bool, view: \Closure(): array{0: string, 1: array<string, mixed>}}>
     */
    private function formulirSources(Unit $unit, int $month, int $year): array
    {
        $unit->loadMissing('serviceUnit');
        $from = Carbon::create($year, $month, 1)->toDateString();
        $to = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $formulirSignatures = app(FormulirSignatureService::class);

        $specs = [
            [
                'slug' => 'combustion-pressure',
                'title' => 'Formulir Pengukuran Tekanan Pembakaran',
                'model' => HarCombustionPressure::class,
                'builder' => HarCombustionPressurePdfBuilder::class,
                'view' => 'har.formulir.combustion-pressure-pdf',
            ],
            [
                'slug' => 'vibration',
                'title' => 'Formulir Pengukuran Tekanan Vibrasi',
                'model' => HarVibration::class,
                'builder' => HarVibrationPdfBuilder::class,
                'view' => 'har.formulir.vibration-pdf',
            ],
            [
                'slug' => 'lube-quality',
                'title' => 'Formulir Pengukuran Kualitas Pelumas',
                'model' => HarLubeQuality::class,
                'builder' => HarLubeQualityPdfBuilder::class,
                'view' => 'har.formulir.lube-quality-pdf',
            ],
        ];

        $sources = [];
        foreach ($specs as $spec) {
            $records = $spec['model']::query()
                ->with(['machine', 'creator.employee', 'staffHar'])
                ->where('unit_id', $unit->id)
                ->whereDate('test_date', '>=', $from)
                ->whereDate('test_date', '<=', $to)
                ->orderBy('machine_id')
                ->orderBy('test_date')
                ->orderBy('id')
                ->get();

            if ($records->isEmpty()) {
                continue;
            }

            $builder = app($spec['builder']);
            foreach ($records as $record) {
                $machineLabel = $record->machine?->name ?: ($record->getAttribute('machine_name') ?: ('Mesin #'.($record->getAttribute('machine_number') ?: '-')));
                $dateLabel = $record->test_date ? Carbon::parse($record->test_date)->format('d/m/Y') : '';
                $title = $spec['title'].' — '.$machineLabel.($dateLabel !== '' ? " ({$dateLabel})" : '');
                $storedPhoto = $spec['slug'] === 'lube-quality' ? (string) ($record->getAttribute('photo_path') ?? '') : '';

                $sources[] = [
                    'group' => 'formulir',
                    'key' => "formulir-{$spec['slug']}-{$record->getKey()}",
                    'title' => $title,
                    'orientation' => 'portrait',
                    'saved' => true,
                    'view' => static function () use ($builder, $spec, $unit, $record, $storedPhoto, $formulirSignatures, $month, $year): array {
                        $input = $record->toArray();
                        $input['format'] = 'form';
                        $input['content_html'] = null;
                        if ($spec['slug'] === 'lube-quality') {
                            // Never fall back to the dummy sample PNG or inline base64 into content_html.
                            $input['photo_path'] = 'none';
                        }

                        $viewData = $builder->buildData($unit, $record->machine, $input);
                        $viewData['logo_pln'] = '/logo/sidebar-logo.png';
                        if (array_key_exists('logo_k3', $viewData)) {
                            $viewData['logo_k3'] = '/logo/k3.png';
                        }
                        if (array_key_exists('diagram_image', $viewData)) {
                            $viewData['diagram_image'] = is_file(public_path('images/har/vibration-diagram.png'))
                                ? '/images/har/vibration-diagram.png'
                                : null;
                        }
                        if (
                            $spec['slug'] === 'lube-quality'
                            && $storedPhoto !== ''
                            && $storedPhoto !== 'none'
                            && $storedPhoto !== 'sample'
                            && ! str_starts_with($storedPhoto, 'data:')
                            && Storage::disk('public')->exists($storedPhoto)
                        ) {
                            $viewData['photo_base64'] = '/storage/'.ltrim($storedPhoto, '/');
                        }
                        $sig = $formulirSignatures->forTechnicalFormulir(
                            $spec['slug'],
                            $record,
                            $unit,
                            $month,
                            $year,
                            module: ReportModule::Pdm,
                            workflowUnit: $unit,
                            inlineQr: false,
                        );
                        $viewData['manager_ul_signature'] = null;
                        $viewData['tl_har_signature'] = null;
                        $viewData['staff_har_signature'] = null;
                        $viewData['signature_marks'] = $sig['marks'];
                        if ($sig['tl_name'] !== null) {
                            $viewData['tl_har_name'] = $sig['tl_name'];
                        }
                        if ($sig['manager_name'] !== null) {
                            $viewData['manager_ul_name'] = $sig['manager_name'];
                        }
                        if ($sig['creator_name'] !== null) {
                            $viewData['staff_har_name'] = $sig['creator_name'];
                        }

                        return [$spec['view'], ['data' => $viewData]];
                    },
                ];
            }
        }

        return $sources;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function bodyHtml(array $data): string
    {
        return View::make('pdm.laporan.document-body', ['data' => $data])->render();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function letterhead(array $data): string
    {
        return View::make('pdm.laporan.letterhead', ['data' => $data])->render();
    }

    /**
     * The report styles plus every embedded table's scoped styles.
     *
     * @param  array<string, mixed>  $data
     */
    public function contentStyles(array $data): string
    {
        return View::make('pdm.laporan.styles')->render()."\n".$data['styles'];
    }

    /**
     * Lembar Pengesahan (Memeriksa Koordinator PDM · Menyetujui TL
     * Pemeliharaan · Mengesahkan Manager UL) and the in-report block
     * (Koordinator Pemeliharaan · PIC PDM) of the unit, from the report workflow.
     *
     * @return array{tempat_tanggal: string, blocks: array{pengesahan: string, laporan: string}}
     */
    public function pengesahan(Unit $unit, int $month, int $year): array
    {
        return [
            'tempat_tanggal' => (trim((string) $unit->location) ?: 'Kendari').', '.Indonesian::longDate(Carbon::create($year, $month, 1)->addMonth()),
            'blocks' => $this->workflows->signatureBlocks(ReportModule::Pdm, $unit, $month, $year),
        ];
    }

    /**
     * Every table of the report in Daftar Isi order. Per-machine forms print
     * one table per machine with saved data, or the blank form for the first
     * machine when none is saved yet.
     *
     * @return list<array{group: string, key: string, title: string, orientation: string, saved: bool, view: \Closure(): array{0: string, 1: array<string, mixed>}}>
     */
    private function sources(Unit $unit, int $month, int $year): array
    {
        $saved = fn (string $model): bool => $model::query()->where('unit_id', $unit->id)->where('year', $year)->where('month', $month)->exists();
        $view = fn (string $controller): \Closure => fn (): array => app($controller)->pdfView($unit, $month, $year);

        $sources = [
            ['group' => 'jadwal', 'key' => 'jadwal-harian', 'title' => 'Jadwal Kegiatan Harian PdM Pembangkit', 'orientation' => 'landscape', 'saved' => $saved(PdmJadwalHarian::class), 'view' => $view(JadwalHarianController::class)],
            ['group' => 'jadwal', 'key' => 'jadwal-patrol-check', 'title' => 'Jadwal Piket Patrol Check PdM', 'orientation' => 'landscape', 'saved' => $saved(PdmJadwalPatrolCheck::class), 'view' => $view(JadwalPatrolCheckController::class)],
            ['group' => 'jadwal', 'key' => 'jadwal-5s5r', 'title' => 'Jadwal Program 5S 5R PdM', 'orientation' => 'landscape', 'saved' => $saved(PdmJadwal5s5r::class), 'view' => $view(Program5s5rController::class)],
            ['group' => 'jadwal', 'key' => 'jadwal-meeting', 'title' => 'Jadwal Meeting PdM KIT', 'orientation' => 'landscape', 'saved' => $saved(PdmJadwalMeeting::class), 'view' => $view(JadwalMeetingController::class)],
            // Added 2026-12-11 (user): the same jadwal as the other bagian.
            ['group' => 'jadwal', 'key' => 'jadwal-piket-on-call', 'title' => 'Jadwal Piket On Call PdM', 'orientation' => 'landscape', 'saved' => $saved(PdmJadwalPiketOnCall::class), 'view' => $view(JadwalPiketOnCallController::class)],
            ['group' => 'jadwal', 'key' => 'jadwal-pembuatan-ik', 'title' => 'Jadwal Pembuatan IK PdM', 'orientation' => 'landscape', 'saved' => PdmJadwalPembuatanIk::query()->where('unit_id', $unit->id)->where('year', $year)->exists(), 'view' => $view(JadwalPembuatanIkController::class)],
            ['group' => 'input', 'key' => 'kesiapan-apd', 'title' => 'Kesiapan APD Bagian PdM Pembangkit', 'orientation' => 'landscape', 'saved' => $saved(PdmKesiapanApd::class), 'view' => $view(KesiapanApdController::class)],
            ['group' => 'input', 'key' => 'sample-monitoring', 'title' => 'Form Monitoring Pemeriksaan & Pengiriman Sample PdM', 'orientation' => 'landscape', 'saved' => $saved(PdmSampleMonitoring::class), 'view' => $view(SampleMonitoringController::class)],
            ['group' => 'input', 'key' => 'permit-to-work', 'title' => 'Laporan Permit to Work (PTW) Pembangkit', 'orientation' => 'portrait', 'saved' => app(PermitToWorkController::class)->permits($unit, $month, $year)->isNotEmpty(), 'view' => fn (): array => app(PermitToWorkController::class)->pdfView($unit, $month, $year, embedImages: false)],
        ];

        $forms = app(FormInputController::class);
        $formSources = [];
        $recaps = app(PdmFormulirRecap::class);
        foreach (PdmForms::all() as $form) {
            // Pelumas & Vibrasi: one recap of every Formulir PdM of the month (user, 2026-12-11).
            if (($source = $form->recapOf()) !== null) {
                $formSources[$form->key()][] = [
                    'group' => 'input',
                    'key' => $form->key(),
                    'title' => $form->title(),
                    'orientation' => $form->orientation(),
                    'saved' => $recaps->exists($source, $unit, $month, $year),
                    'view' => fn (): array => $forms->pdfView($form, $unit, $month, $year, null),
                ];

                continue;
            }

            if ($form->perDay()) {
                $documents = PdmFormDocument::query()->where('unit_id', $unit->id)->where('form', $form->key())
                    ->where('year', $year)->where('month', $month)->get(['subject', 'header', 'updated_at'])
                    ->sortBy(fn (PdmFormDocument $doc): int => $form->dayOf($doc))
                    ->values();

                if ($documents->isEmpty()) {
                    $formSources[$form->key()][] = [
                        'group' => 'input',
                        'key' => $form->key(),
                        'title' => $form->title(),
                        'orientation' => $form->orientation(),
                        'saved' => false,
                        'view' => fn (): array => $forms->pdfView($form, $unit, $month, $year, null, embedImages: false, subject: PdmForm::dateSubject($year, $month, 1)),
                    ];
                } else {
                    foreach ($documents as $idx => $doc) {
                        $day = $form->dayOf($doc);
                        $dateLabel = Indonesian::longDate(Carbon::create($year, $month, $day));
                        $docSubject = $doc->subject !== '' ? $doc->subject : PdmForm::dateSubject($year, $month, $day);

                        $formSources[$form->key()][] = [
                            'group' => 'input',
                            'key' => $idx === 0 ? $form->key() : $form->key().'-'.$day,
                            'title' => $documents->count() > 1 ? "{$form->title()} — {$dateLabel}" : $form->title(),
                            'orientation' => $form->orientation(),
                            'saved' => true,
                            'view' => fn (): array => $forms->pdfView($form, $unit, $month, $year, null, embedImages: false, subject: $docSubject),
                        ];
                    }
                }

                continue;
            }

            $documents = PdmFormDocument::query()->where('unit_id', $unit->id)->where('form', $form->key())
                ->where('year', $year)->where('month', $month)->orderBy('subject')->get(['subject']);

            $machines = [null];
            if ($form->perMachine()) {
                $savedMachines = $documents->isNotEmpty()
                    ? Machine::query()->whereIn('id', $documents->pluck('subject')->map(fn (string $id): int => (int) $id))->orderBy('name')->get()->all()
                    : [];
                $machines = $savedMachines !== []
                    ? $savedMachines
                    : [Machine::query()->where('unit_id', $unit->id)->orderBy('name')->first()];
            }

            foreach ($machines as $machine) {
                $formSources[$form->key()][] = [
                    'group' => 'input',
                    'key' => $form->key().($machine ? '-'.$machine->id : ''),
                    'title' => $form->title().($form->perMachine() && $machine ? ' — '.$machine->name : ''),
                    'orientation' => $form->orientation(),
                    'saved' => $documents->isNotEmpty(),
                    'view' => fn (): array => $forms->pdfView($form, $unit, $month, $year, $machine, embedImages: false),
                ];
            }
        }

        // Same order as the Input PdM menu: Realisasi Prediktif sits between
        // the other generic forms and the patrol check forms.
        $afterRealisasi = array_intersect_key($formSources, array_flip(self::FORMS_AFTER_REALISASI));
        $beforeRealisasi = array_diff_key($formSources, $afterRealisasi);

        return [
            ...$sources,
            ...array_merge(...array_values($beforeRealisasi ?: [[]])),
            ['group' => 'input', 'key' => 'realisasi-prediktif', 'title' => 'Realisasi Pemeliharaan Prediktif Bulanan', 'orientation' => 'landscape', 'saved' => $saved(PdmRealisasiPrediktif::class), 'view' => $view(RealisasiPrediktifController::class)],
            ...array_merge(...array_values($afterRealisasi ?: [[]])),
            ['group' => 'input', 'key' => 'input-aplikasi', 'title' => 'Laporan Input Data Aplikasi PdM Pembangkit', 'orientation' => 'landscape', 'saved' => InputAplikasi::period('pdm', $unit->id, $year, $month)->exists(), 'view' => $view(InputAplikasiController::class)],
        ];
    }
}
