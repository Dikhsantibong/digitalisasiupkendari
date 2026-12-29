<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\BeritaAcaraType;
use App\Enums\EmployeePosition;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\DocumentRecord;
use App\Models\Employee;
use App\Models\ReportPeriod;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Operasi\BeritaAcaraBuilder;
use App\Services\Operasi\DocumentGridBuilder;
use App\Services\Reports\SignatureQrService;
use App\Services\Reports\UlReportScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akses 2 — Operasi (TL & Staf Operasi). Pages:
 * pengusahaan/operasi/berita-acara/{index,editor,preview}.
 *
 * Menu Berita Acara (modul OPERASI).
 */
class PengusahaanBeritaAcaraController extends Controller
{
    use EmbedsReportLogo;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly BeritaAcaraBuilder $builder,
        private readonly DocumentGridBuilder $gridBuilder,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiPengusahaanView), 403);

        [$induk, $units] = $this->resolveOperasiUl($request, $user);
        $now = Carbon::now();

        return Inertia::render('pengusahaan/operasi/berita-acara/index', [
            'filters' => [
                'unit_id' => $induk->id,
                'month' => (int) ($request->integer('month') ?: $now->month),
                'year' => (int) ($request->integer('year') ?: $now->year),
            ],
            'types' => collect(BeritaAcaraType::cases())
                ->map(fn (BeritaAcaraType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'title' => $type->documentTitle(),
                ])
                ->all(),
            'options' => [
                'units' => $units->all(),
                'years' => range($now->year - 3, $now->year + 1),
            ],
            'can_create' => $user->hasPermissionTo(PermissionName::OperasiPengusahaanWrite),
        ]);
    }

    public function show(Request $request, string $type): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiPengusahaanView), 403);

        $beritaAcaraType = BeritaAcaraType::tryFrom($type);
        abort_if($beritaAcaraType === null, 404);

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = [(int) $request->integer('month'), (int) $request->integer('year')];
        if ($month < 1 || $month > 12) {
            $month = (int) Carbon::now()->month;
        }
        if ($year < 2000 || $year > 2100) {
            $year = (int) Carbon::now()->year;
        }

        ['data' => $data, 'record' => $record] = UlReportScope::run(
            $induk,
            fn (): array => [
                'data' => $this->builder->build($induk, $beritaAcaraType, $month, $year),
                'record' => $this->existingRecord($induk->id, $beritaAcaraType, $month, $year),
            ],
        );

        $mergedData = $data;
        if ($record !== null && ! empty($record->snapshot)) {
            $mergedData = array_replace_recursive($data, $record->snapshot);
            if (isset($record->snapshot['pemakaian'])) {
                $mergedData['pemakaian'] = $record->snapshot['pemakaian'];
            }
            if (isset($record->snapshot['fisik'])) {
                $mergedData['fisik'] = $record->snapshot['fisik'];
            }
            if (isset($record->snapshot['rows'])) {
                $mergedData['rows'] = $record->snapshot['rows'];
            }
            if (isset($record->snapshot['feeder_rows'])) {
                $mergedData['feeder_rows'] = $record->snapshot['feeder_rows'];
            }
            if (isset($record->snapshot['energi_rows'])) {
                $mergedData['energi_rows'] = $record->snapshot['energi_rows'];
            }
            if (isset($record->snapshot['totals'])) {
                $mergedData['totals'] = $record->snapshot['totals'];
            }
            if (isset($record->snapshot['attachments'])) {
                $mergedData['attachments'] = $record->snapshot['attachments'];
            }
        }

        if (isset($mergedData['signers'])) {
            $mergedData['signers'] = EmployeePosition::reportTexts($mergedData['signers']);
        }

        $managerOptions = $this->resolveManagerOptions($induk);
        $tlOptions = $this->resolveTlOptions($induk);

        return Inertia::render('pengusahaan/operasi/berita-acara/editor', [
            'type' => ['value' => $beritaAcaraType->value, 'label' => $beritaAcaraType->label()],
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'unit' => [
                'id' => $induk->id,
                'name' => $ulLabel,
                'service_unit_id' => $induk->service_unit_id,
                'service_unit_name' => $induk->serviceUnit?->name,
            ],
            'units' => $units->all(),
            'document_number' => $mergedData['document']['number'],
            'data' => $mergedData,
            'form_data' => $mergedData,
            'content' => EmployeePosition::reportText($record?->content_html) ?? $this->renderBody($beritaAcaraType, $mergedData),
            'content_styles' => view('operasi.berita-acara.partials.ba-styles')->render(),
            'letterhead' => view('operasi.berita-acara.partials.letterhead', [
                'document' => $mergedData['document'],
                'unitName' => $mergedData['unit']['name'] ?? '',
            ])->render(),
            'grid' => EmployeePosition::reportTexts($record?->content_grid) ?? $this->gridBuilder->forBeritaAcara($beritaAcaraType, $mergedData),
            'format' => $record?->format ?? 'form',
            'has_saved' => $record !== null,
            'manager_options' => $managerOptions,
            'tl_options' => $tlOptions,
            'pdf_url' => route('operasi.pengusahaan.berita-acara.pdf', [
                'type' => $beritaAcaraType->value,
                'unit_id' => $induk->id,
                'month' => $month,
                'year' => $year,
            ]),
            'can_create' => $user->hasPermissionTo(PermissionName::OperasiPengusahaanWrite),
        ]);
    }

    public function preview(Request $request, string $type): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiPengusahaanView), 403);

        $beritaAcaraType = BeritaAcaraType::tryFrom($type);
        abort_if($beritaAcaraType === null, 404);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = [(int) $request->integer('month'), (int) $request->integer('year')];

        $now = Carbon::now();
        $month = $month ?: $now->month;
        $year = $year ?: $now->year;

        $record = UlReportScope::run($induk, fn (): ?DocumentRecord => $this->existingRecord($induk->id, $beritaAcaraType, $month, $year));
        $monthName = Carbon::create($year, $month, 1)->locale('id')->isoFormat('MMMM');

        return Inertia::render('pengusahaan/operasi/berita-acara/preview', [
            'unit' => [
                'id' => $induk->id,
                'name' => $ulLabel,
                'service_unit_id' => $induk->service_unit_id,
                'service_unit_name' => $induk->serviceUnit?->name,
            ],
            'type' => [
                'value' => $beritaAcaraType->value,
                'label' => $beritaAcaraType->label(),
                'title' => $beritaAcaraType->documentTitle(),
            ],
            'filters' => [
                'unit_id' => $induk->id,
                'month' => $month,
                'year' => $year,
            ],
            'month_name' => $monthName,
            'pdf_url' => route('operasi.pengusahaan.berita-acara.pdf', [
                'type' => $beritaAcaraType->value,
                'unit_id' => $induk->id,
                'month' => $month,
                'year' => $year,
            ]),
            'has_saved' => $record !== null,
            'can_create' => $user->hasPermissionTo(PermissionName::OperasiPengusahaanWrite),
        ]);
    }

    public function pdf(Request $request, string $type)
    {
        $user = $request->user();
        // As a chapter of the Laporan Operasi it follows the report: the Koordinator
        // opens that one, without the menu Berita Acara.
        $embedded = $request->attributes->getBoolean('embedded_in_report');
        abort_unless($embedded || $user->hasPermissionTo(PermissionName::OperasiPengusahaanView), 403);

        $beritaAcaraType = BeritaAcaraType::tryFrom($type);
        abort_if($beritaAcaraType === null, 404);

        [$induk] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = [(int) $request->integer('month'), (int) $request->integer('year')];
        if ($month < 1 || $month > 12) {
            $month = (int) Carbon::now()->month;
        }
        if ($year < 2000 || $year > 2100) {
            $year = (int) Carbon::now()->year;
        }

        $content = UlReportScope::run($induk, function () use ($induk, $beritaAcaraType, $month, $year, $embedded): string {
            $record = $this->existingRecord($induk->id, $beritaAcaraType, $month, $year);

            if ($record !== null && $record->format === 'grid' && ! empty($record->content_grid)) {
                // Excel mode: the letterhead (logo + org + document box) is added
                // here — a spreadsheet cannot hold it — above the edited grid body.
                $data = $record->snapshot ?? $this->builder->build($induk, $beritaAcaraType, $month, $year);
                $letterhead = view('operasi.berita-acara.partials.letterhead', [
                    'document' => $data['document'],
                    'unitName' => $data['unit']['name'] ?? '',
                ])->render();

                return $letterhead.$this->gridBuilder->gridToHtml($record->content_grid);
            }

            if ($record !== null && $record->format === 'form' && is_array($record->snapshot)) {
                $snapshot = $record->snapshot;
                $signers = is_array($snapshot['signers'] ?? null) ? $snapshot['signers'] : [];
                if ($embedded) {
                    unset($signers['manajer_mark'], $signers['tl_mark']);
                } else {
                    $qr = app(SignatureQrService::class);
                    $signers['manajer_mark'] = $qr->beritaAcaraMark(
                        'manager',
                        $beritaAcaraType->value,
                        $induk->id,
                        $year,
                        $month,
                        (string) ($signers['manajer_title'] ?? 'Manager UL'),
                        $signers['manajer'] ?? null,
                        $signers['manajer_signature'] ?? null,
                    );
                    $signers['tl_mark'] = $qr->beritaAcaraMark(
                        'tl',
                        $beritaAcaraType->value,
                        $induk->id,
                        $year,
                        $month,
                        (string) ($signers['tl_title'] ?? 'TL Operasi'),
                        $signers['tl_operasi'] ?? null,
                        $signers['tl_signature'] ?? null,
                    );
                }
                $snapshot['signers'] = $signers;

                return $this->renderBody($beritaAcaraType, $snapshot);
            }

            if ($record !== null && $record->content_html !== null) {
                return $record->content_html;
            }

            $data = $this->builder->build($induk, $beritaAcaraType, $month, $year);
            if ($embedded && is_array($data['signers'] ?? null)) {
                unset($data['signers']['manajer_mark'], $data['signers']['tl_mark']);
            }

            // Form (default) or HTML mode
            return $this->renderBody($beritaAcaraType, $data);
        });

        $orientation = 'portrait';
        $pdf = Pdf::loadView('operasi.berita-acara.pdf-shell', [
            'content' => $this->embedAssets($content),
            'margin_top' => $request->input('page_margin_top', 15),
            'margin_bottom' => $request->input('page_margin_bottom', 15),
            'margin_left' => $request->input('page_margin_left', 15),
            'margin_right' => $request->input('page_margin_right', 15),
            'line_spacing' => $request->input('line_spacing', '1.15'),
        ])->setPaper('a4', $orientation);
        $filename = "BA-{$beritaAcaraType->value}-{$induk->id}-{$month}-{$year}.pdf";

        return $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiPengusahaanWrite), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'type' => ['required', 'string'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'format' => ['required', Rule::in(['form', 'html', 'grid'])],
            'form_data' => ['nullable', 'array'],
            'content_html' => ['required_if:format,html', 'nullable', 'string'],
            'content_grid' => ['required_if:format,grid', 'nullable', 'array'],
        ]);

        $type = BeritaAcaraType::tryFrom($validated['type']);
        abort_if($type === null, 404);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];

        $data = UlReportScope::run($induk, fn (): array => $this->builder->build($induk, $type, $month, $year));
        if (! empty($validated['form_data'])) {
            $data = array_replace_recursive($data, $validated['form_data']);
            if (isset($validated['form_data']['pemakaian'])) {
                $data['pemakaian'] = $validated['form_data']['pemakaian'];
            }
            if (isset($validated['form_data']['fisik'])) {
                $data['fisik'] = $validated['form_data']['fisik'];
            }
            if (isset($validated['form_data']['rows'])) {
                $data['rows'] = $validated['form_data']['rows'];
            }
            if (isset($validated['form_data']['feeder_rows'])) {
                $data['feeder_rows'] = $validated['form_data']['feeder_rows'];
            }
            if (isset($validated['form_data']['energi_rows'])) {
                $data['energi_rows'] = $validated['form_data']['energi_rows'];
            }
            if (isset($validated['form_data']['totals'])) {
                $data['totals'] = $validated['form_data']['totals'];
            }
            if (isset($validated['form_data']['attachments'])) {
                $data['attachments'] = $validated['form_data']['attachments'];
            }
        }

        if ($type->isEnergyTransaction()) {
            $data = $this->builder->normalizeEnergyTransaction($data);
        }

        $period = ReportPeriod::query()
            ->where('unit_id', $induk->id)->where('month', $month)->where('year', $year)->first();
        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($induk, $otherIds, $type, $month, $year, $user, $period, $data, $validated): DocumentRecord {
            $record = DocumentRecord::query()->firstOrNew([
                'unit_id' => $induk->id, 'type' => $type->value, 'month' => $month, 'year' => $year,
            ]);
            if (! $record->exists) {
                $record->created_by = $user->id;
            }
            $record->report_period_id = $period?->id;
            $record->document_number = $data['document']['number'] ?? $record->document_number;
            $record->format = $validated['format'];

            if ($validated['format'] === 'form') {
                $record->content_html = $this->renderBody($type, $data);
            } elseif (array_key_exists('content_html', $validated) && $validated['content_html'] !== null) {
                $record->content_html = $validated['content_html'];
            }

            if (array_key_exists('content_grid', $validated) && $validated['content_grid'] !== null) {
                $record->content_grid = $validated['content_grid'];
            }

            $record->snapshot = $data;
            $record->save();

            if ($otherIds !== []) {
                DocumentRecord::query()
                    ->whereIn('unit_id', $otherIds)
                    ->where('type', $type->value)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->delete();
            }

            return $record;
        });

        $this->activityLogger->log(
            ActivityEvent::Created,
            "Menyimpan {$type->label()} {$ulLabel} periode {$month}/{$year}",
            $record,
            unit: $induk->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Berita Acara berhasil disimpan.']);

        return back();
    }

    private function existingRecord(int $unitId, BeritaAcaraType $type, int $month, int $year): ?DocumentRecord
    {
        return UlReportScope::first(DocumentRecord::query()
            ->where('unit_id', $unitId)
            ->where('type', $type->value)
            ->where('month', $month)
            ->where('year', $year)
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function renderBody(BeritaAcaraType $type, array $data): string
    {
        $view = match ($type) {
            BeritaAcaraType::Hsd, BeritaAcaraType::Mfo => 'operasi.berita-acara.partials.bbm',
            BeritaAcaraType::Pelumas => 'operasi.berita-acara.partials.pelumas',
            BeritaAcaraType::Feeder => 'operasi.berita-acara.partials.feeder',
            BeritaAcaraType::TransaksiEnergi => 'operasi.berita-acara.partials.transaksi-energi',
        };

        return view($view, ['data' => $data])->render();
    }

    private function resolveUnit(Request $request): Unit
    {
        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($request->user()->canAccessUnit($unit), 403);

        return $unit;
    }

    /**
     * Resolve Manager options based on Unit & ServiceUnit.
     *
     * @return array<int, array<string, mixed>>
     */
    private function resolveManagerOptions(Unit $unit): array
    {
        $employees = Employee::query()
            ->where('is_active', true)
            ->where(function ($q) use ($unit) {
                if ($unit->service_unit_id) {
                    $q->where('service_unit_id', $unit->service_unit_id);
                }
                $q->orWhere('position', 'like', '%manager%')
                    ->orWhere('position', 'like', '%manajer%');
            })
            ->orderBy('name')
            ->get();

        return $employees->map(fn (Employee $e) => [
            'id' => $e->id,
            'name' => $e->name,
            'nip' => $e->nip,
            'position' => EmployeePosition::reportText($e->position),
            'has_signature' => ! empty($e->signature_path),
            'signature_url' => $e->signatureUrl(),
        ])->all();
    }

    /**
     * Resolve TL Operasi options based on Unit.
     *
     * @return array<int, array<string, mixed>>
     */
    private function resolveTlOptions(Unit $unit): array
    {
        $employees = Employee::query()
            ->where('is_active', true)
            ->where(function ($q) use ($unit) {
                $q->where('unit_id', $unit->id);
                if ($unit->service_unit_id) {
                    $q->orWhere('service_unit_id', $unit->service_unit_id);
                }
            })
            ->orderByRaw("CASE WHEN position LIKE '%operasi%' OR position LIKE '%tl%' OR position LIKE '%team leader%' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        return $employees->map(fn (Employee $e) => [
            'id' => $e->id,
            'name' => $e->name,
            'nip' => $e->nip,
            'position' => EmployeePosition::reportText($e->position),
            'has_signature' => ! empty($e->signature_path),
            'signature_url' => $e->signatureUrl(),
        ])->all();
    }

    public function uploadAttachment(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiPengusahaanWrite), 403);

        $validated = $request->validate([
            'file' => ['required', 'file', 'image', 'max:10240'],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'caption' => ['nullable', 'string', 'max:255'],
        ]);

        $this->resolveOperasiUl($request, $user, requireParam: true);

        $file = $request->file('file');
        $filename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $path = $file->store('berita-acara/attachments', 'public');
        $url = Storage::url($path);

        return response()->json([
            'id' => 'att_'.uniqid(),
            'url' => $url,
            'path' => $path,
            'caption' => $validated['caption'] ?: $filename,
            'file_name' => $file->getClientOriginalName(),
        ]);
    }

    public function destroyAttachment(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperasiPengusahaanWrite), 403);

        $path = $request->input('path');
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }

        return response()->json(['success' => true]);
    }
}
