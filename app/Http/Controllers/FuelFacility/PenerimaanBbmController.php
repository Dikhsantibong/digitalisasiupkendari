<?php

namespace App\Http\Controllers\FuelFacility;

use App\Enums\ActivityEvent;
use App\Enums\FuelReceiptTransportMode;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\FuelFacility\PenerimaanBbmRequest;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\FuelTank;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Reports\SignatureQrService;
use App\Support\Indonesian;
use App\Support\PrintLogo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Input Project Fuel Facility — Penerimaan BBM Via Mobil Transportir & Via Kapal Pengangkut BBM (PRD.md §8.15).
 */
class PenerimaanBbmController extends Controller
{
    public const REKAP_DOC_NUMBER = 'FMKD-309-4.1.3.c.d.a.003';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly SignatureQrService $qr,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::FuelFacilityInputView), 403);

        $units = Unit::query()
            ->visibleTo($user)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'location']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        [
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'mode' => $mode,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'sort' => $sort,
        ] = $this->resolveFilters($request, $units);

        $baseQuery = $this->basePeriodQuery($unit, $month, $year, $dateFrom, $dateTo);

        $allMonthCounts = (clone $baseQuery)
            ->selectRaw('transport_mode, count(*) as total')
            ->groupBy('transport_mode')
            ->pluck('total', 'transport_mode');

        $mobilCount = (int) ($allMonthCounts[FuelReceiptTransportMode::Mobil->value] ?? 0);
        $kapalCount = (int) ($allMonthCounts[FuelReceiptTransportMode::Kapal->value] ?? 0);

        if ($mode !== 'all') {
            $baseQuery->where('transport_mode', $mode);
        }

        if ($sort === 'desc') {
            $baseQuery->orderByDesc('tanggal')->orderByDesc('id');
        } else {
            $baseQuery->orderBy('tanggal')->orderBy('id');
        }

        $receiptModels = $baseQuery
            ->with('inputBy:id,name')
            ->get();

        $receipts = $receiptModels
            ->map(fn (FuelFacilityBbmReceipt $receipt): array => $this->present($receipt))
            ->all();

        $rekapRows = $this->buildRekapRows($receiptModels, $unit->name);

        $tanks = FuelTank::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->all();

        $user->loadMissing('employee:id,user_id,name');
        $editId = $request->integer('edit') ?: null;
        $rawTab = (string) $request->query('tab', 'daftar');
        $tab = $rawTab === 'rekap' ? 'rekap' : 'daftar';

        return Inertia::render('fuel-facility/input/penerimaan-bbm/index', [
            'filters' => [
                'unit_id' => $unit->id,
                'month' => $month,
                'year' => $year,
                'mode' => $mode,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'sort' => $sort,
                'tab' => $tab,
                'edit' => $editId,
            ],
            'receipts' => $receipts,
            'rekap' => [
                'document_number' => self::REKAP_DOC_NUMBER,
                'revisi' => '-',
                'tanggal_dokumen' => '-',
                'halaman' => '',
                'rows' => $rekapRows,
            ],
            'summary' => [
                'total' => $mobilCount + $kapalCount,
                'mobil' => $mobilCount,
                'kapal' => $kapalCount,
            ],
            'options' => [
                'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->all(),
                'years' => range(Carbon::now()->year - 3, Carbon::now()->year + 1),
                'tanks' => $tanks,
                'modes' => array_map(fn (FuelReceiptTransportMode $m): array => [
                    'value' => $m->value,
                    'label' => $m->label(),
                    'short_label' => $m->shortLabel(),
                    'form_title' => $m->formTitle(),
                    'default_doc_no' => $m->defaultDocumentNumber(),
                ], FuelReceiptTransportMode::cases()),
            ],
            'defaults' => [
                'petugas_penerima' => $user->employee?->name ?? $user->name,
                'lokasi_ttd' => 'KENDARI',
            ],
            'can_write' => $user->hasPermissionTo(PermissionName::FuelFacilityInputWrite),
        ]);
    }

    public function store(PenerimaanBbmRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::FuelFacilityInputWrite), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $payload = $request->normalizedPayload();
        $receipt = FuelFacilityBbmReceipt::query()->create([
            ...$payload,
            'input_by' => $user->id,
        ]);

        $this->activityLogger->log(
            ActivityEvent::Created,
            "Menambah formulir penerimaan BBM ({$receipt->transport_mode->shortLabel()}) {$unit->name}",
            $receipt,
            unit: $unit->id,
        );

        $date = Carbon::parse($receipt->tanggal->toDateString());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Formulir penerimaan BBM disimpan.']);

        return to_route('fuel-facility.input.penerimaan-bbm.index', [
            'unit_id' => $unit->id,
            'month' => $date->month,
            'year' => $date->year,
            'edit' => $receipt->id,
        ]);
    }

    public function update(PenerimaanBbmRequest $request, FuelFacilityBbmReceipt $penerimaanBbm): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::FuelFacilityInputWrite), 403);
        abort_unless($user->canAccessUnit($penerimaanBbm->unit_id), 403);

        $targetUnitId = $request->integer('unit_id');
        abort_unless($user->canAccessUnit($targetUnitId), 403);

        $payload = $request->normalizedPayload();
        $penerimaanBbm->update([
            ...$payload,
            'input_by' => $user->id,
        ]);

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Memperbarui formulir penerimaan BBM ({$penerimaanBbm->transport_mode->shortLabel()})",
            $penerimaanBbm,
            unit: $targetUnitId,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Formulir penerimaan BBM diperbarui.']);

        return back();
    }

    public function destroy(Request $request, FuelFacilityBbmReceipt $penerimaanBbm): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::FuelFacilityInputWrite), 403);
        abort_unless($user->canAccessUnit($penerimaanBbm->unit_id), 403);

        $unitId = $penerimaanBbm->unit_id;
        $label = $penerimaanBbm->transport_mode->shortLabel();
        $penerimaanBbm->delete();

        $this->activityLogger->log(
            ActivityEvent::Deleted,
            "Menghapus formulir penerimaan BBM ({$label})",
            unit: $unitId,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Formulir penerimaan BBM dihapus.']);

        return back();
    }

    public function pdf(Request $request, FuelFacilityBbmReceipt $penerimaanBbm): HttpResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::FuelFacilityInputView), 403);
        abort_unless($user->canAccessUnit($penerimaanBbm->unit_id), 403);

        $penerimaanBbm->loadMissing('unit:id,name');

        $logoPln = $this->logoPln();

        $tanggal = Carbon::parse($penerimaanBbm->tanggal->toDateString());
        $tanggalDisplay = strtoupper(Indonesian::dayName($tanggal).', '.Indonesian::longDate($tanggal));

        $tanggalTtd = $penerimaanBbm->tanggal_ttd
            ? Carbon::parse($penerimaanBbm->tanggal_ttd->toDateString())
            : $tanggal;
        $tanggalTtdDisplay = Indonesian::longDate($tanggalTtd);

        $verifyUrl = $this->qr->verifyUrlForFuelFacilityReceipt($penerimaanBbm);
        $petugasSigner = [
            'mode' => 'qr',
            'qr' => $this->qr->pngDataUri($verifyUrl),
            'verify_url' => $verifyUrl,
            'position' => 'Petugas Penerima',
            'signed_at' => $penerimaanBbm->updated_at?->toIso8601String(),
        ];

        $pdf = Pdf::loadView('fuel-facility.penerimaan-bbm-pdf', [
            'receipt' => $penerimaanBbm,
            'mode' => $penerimaanBbm->transport_mode,
            'details' => $penerimaanBbm->normalizedDetails(),
            'logo_pln' => $logoPln,
            'tanggal_display' => $tanggalDisplay,
            'tanggal_ttd_display' => $tanggalTtdDisplay,
            'petugas_signer' => $petugasSigner,
        ])->setPaper('a4', 'portrait');

        $filename = sprintf(
            'penerimaan-bbm-%s-%s.pdf',
            $penerimaanBbm->transport_mode->value,
            $penerimaanBbm->tanggal->toDateString(),
        );

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
        ]);
    }

    public function rekapPdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::FuelFacilityInputView), 403);

        $units = Unit::query()
            ->visibleTo($user)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        [
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'mode' => $mode,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'sort' => $sort,
        ] = $this->resolveFilters($request, $units);

        $query = $this->basePeriodQuery($unit, $month, $year, $dateFrom, $dateTo)
            ->when($mode !== 'all', fn ($q) => $q->where('transport_mode', $mode));

        if ($sort === 'desc') {
            $query->orderByDesc('tanggal')->orderByDesc('id');
        } else {
            $query->orderBy('tanggal')->orderBy('id');
        }

        $receipts = $query->get();

        $filterParts = [];
        if ($dateFrom !== null && $dateTo !== null) {
            $filterParts[] = Indonesian::longDate(Carbon::parse($dateFrom)).' s.d. '.Indonesian::longDate(Carbon::parse($dateTo));
        } elseif ($dateFrom !== null) {
            $filterParts[] = 'Sejak '.Indonesian::longDate(Carbon::parse($dateFrom));
        } elseif ($dateTo !== null) {
            $filterParts[] = 'Sampai '.Indonesian::longDate(Carbon::parse($dateTo));
        }
        if ($mode !== 'all') {
            $filterParts[] = $mode === 'mobil' ? 'Via Mobil' : 'Via Kapal';
        }
        if ($filterParts !== [] || $sort === 'desc') {
            $filterParts[] = $sort === 'desc' ? 'Urutan Terbaru → Terlama' : 'Urutan Terlama → Terbaru';
        }
        $filterNote = $filterParts !== [] ? 'Filter: '.implode(' · ', $filterParts) : null;

        $rekap = [
            'document_number' => self::REKAP_DOC_NUMBER,
            'revisi' => '-',
            'tanggal_dokumen' => '-',
            'halaman' => '',
        ];

        $pdf = Pdf::loadView('fuel-facility.rekap-penerimaan-bbm-pdf', [
            'unit' => $unit,
            'rekap' => $rekap,
            'rows' => $this->buildRekapRows($receipts, $unit->name),
            'filter_note' => $filterNote,
            'logo_pln' => $this->logoPln(),
        ])->setPaper('a4', 'landscape');

        $filename = $dateFrom !== null || $dateTo !== null
            ? sprintf('rekap-penerimaan-bbm-%s_sd_%s.pdf', $dateFrom ?? 'awal', $dateTo ?? 'akhir')
            : sprintf('rekap-penerimaan-bbm-%04d-%02d.pdf', $year, $month);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
        ]);
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @return array{unit: Unit, month: int, year: int, mode: string, date_from: string|null, date_to: string|null, sort: string}
     */
    private function resolveFilters(Request $request, Collection $units): array
    {
        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = (int) ($request->integer('year') ?: $now->year);

        $rawMode = (string) $request->query('mode', 'all');
        $mode = in_array($rawMode, ['mobil', 'kapal'], true) ? $rawMode : 'all';

        $dateFrom = $this->parseDateQuery($request->query('date_from'));
        $dateTo = $this->parseDateQuery($request->query('date_to'));
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $sort = (string) $request->query('sort', 'asc') === 'desc' ? 'desc' : 'asc';

        return [
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'mode' => $mode,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'sort' => $sort,
        ];
    }

    private function parseDateQuery(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return null;
        }

        $parsed = Carbon::createFromFormat('Y-m-d', $trimmed);

        return $parsed !== false && $parsed->toDateString() === $trimmed ? $trimmed : null;
    }

    /**
     * @return Builder<FuelFacilityBbmReceipt>
     */
    private function basePeriodQuery(Unit $unit, int $month, int $year, ?string $dateFrom, ?string $dateTo): Builder
    {
        $query = FuelFacilityBbmReceipt::query()->where('unit_id', $unit->id);

        if ($dateFrom !== null || $dateTo !== null) {
            return $query
                ->when($dateFrom !== null, fn (Builder $q) => $q->whereDate('tanggal', '>=', $dateFrom))
                ->when($dateTo !== null, fn (Builder $q) => $q->whereDate('tanggal', '<=', $dateTo));
        }

        return $query
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', $month);
    }

    private function logoPln(): ?string
    {
        return PrintLogo::dataUri('logo/sidebar-logo.png', 'image/png');
    }

    /**
     * Auto-populate the Rekap Penerimaan BBM rows chronologically from saved Mobil & Kapal forms.
     *
     * @param  Collection<int, FuelFacilityBbmReceipt>  $receipts
     * @return list<array<string, mixed>>
     */
    private function buildRekapRows(Collection $receipts, string $unitName): array
    {
        return $receipts
            ->values()
            ->map(function (FuelFacilityBbmReceipt $receipt, int $index) use ($unitName): array {
                $details = $receipt->normalizedDetails();
                $isKapal = $receipt->transport_mode === FuelReceiptTransportMode::Kapal;
                $verifyUrl = $this->qr->verifyUrlForFuelFacilityReceipt($receipt);

                $noDoBl = $isKapal
                    ? implode(' / ', array_filter([
                        trim((string) ($receipt->no_delivery_order ?? '')),
                        trim((string) ($details['no_bl'] ?? '')),
                    ], fn (string $v): bool => $v !== ''))
                    : (string) ($receipt->no_delivery_order ?? '');

                $jam = $isKapal
                    ? ((string) ($details['tanggal_datang'] ?? '') ?: (string) ($details['tanggal_keluar'] ?? ''))
                    : ((string) ($details['jam_masuk_pltd'] ?? '') ?: (string) ($details['jam_keluar_depot'] ?? ''));

                return [
                    'id' => $receipt->id,
                    'no' => $index + 1,
                    'transport_mode' => $receipt->transport_mode->value,
                    'tanggal' => $receipt->tanggal->toDateString(),
                    'unit' => $unitName,
                    'transportir_laut' => $isKapal ? ($receipt->transportir ?: ($receipt->nama_transportir ?? '')) : '',
                    'transportir' => $isKapal ? '' : ($receipt->transportir ?: ($receipt->nama_transportir ?? '')),
                    'no_polisi' => $isKapal ? '' : (string) ($details['no_pol_transportir'] ?? ''),
                    'no_do_bl' => $noDoBl,
                    'jam' => $jam,
                    'penerima_nama' => (string) ($receipt->nama_petugas_penerima ?? ''),
                    'penerima_qr' => $this->qr->pngDataUri($verifyUrl),
                    'penerima_verify_url' => $verifyUrl,
                    'volume_liter' => (string) ($receipt->volume_angkut ?? ''),
                ];
            })
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(FuelFacilityBbmReceipt $receipt): array
    {
        $tanggal = Carbon::parse($receipt->tanggal->toDateString());
        $verifyUrl = $this->qr->verifyUrlForFuelFacilityReceipt($receipt);

        return [
            'id' => $receipt->id,
            'unit_id' => $receipt->unit_id,
            'transport_mode' => $receipt->transport_mode->value,
            'transport_mode_label' => $receipt->transport_mode->label(),
            'transport_mode_short' => $receipt->transport_mode->shortLabel(),
            'tanggal' => $receipt->tanggal->toDateString(),
            'tanggal_display' => Indonesian::dayName($tanggal).', '.Indonesian::longDate($tanggal),
            'no_dokumen' => $receipt->no_dokumen ?: $receipt->transport_mode->defaultDocumentNumber(),
            'revisi' => $receipt->revisi ?? '-',
            'tanggal_dokumen' => $receipt->tanggal_dokumen ?? '-',
            'halaman' => $receipt->halaman ?? '',
            'no_delivery_order' => $receipt->no_delivery_order ?? '',
            'kode_gudang' => $receipt->kode_gudang ?? '',
            'transportir' => $receipt->transportir ?? '',
            'volume_angkut' => $receipt->volume_angkut ?? '',
            'tanki_storage' => $receipt->tanki_storage ?? '',
            'keterlambatan' => $receipt->keterlambatan ?? '',
            'temperatur' => $receipt->temperatur ?? '',
            'density' => $receipt->density ?? '',
            'lokasi_ttd' => $receipt->lokasi_ttd ?? 'KENDARI',
            'tanggal_ttd' => $receipt->tanggal_ttd?->toDateString() ?? $receipt->tanggal->toDateString(),
            'nama_transportir' => $receipt->nama_transportir ?? '',
            'nama_petugas_penerima' => $receipt->nama_petugas_penerima ?? '',
            'catatan' => $receipt->catatan ?? '',
            'details' => $receipt->normalizedDetails(),
            'petugas_verify_url' => $verifyUrl,
            'petugas_qr' => $this->qr->pngDataUri($verifyUrl),
            'updated_at' => $receipt->updated_at?->toIso8601String(),
        ];
    }
}
