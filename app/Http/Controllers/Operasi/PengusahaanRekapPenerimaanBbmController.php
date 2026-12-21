<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Http\Controllers\FuelFacility\PenerimaanBbmController;
use App\Models\FuelFacilityBbmReceipt;
use App\Models\OperasiRekap;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operasi\RekapPenerimaanBbmSheet;
use App\Services\Reports\SignatureQrService;
use App\Support\Indonesian;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rekap Penerimaan BBM — Akses 2 Input Operasi (user, 2026-12-22): Fuel
 * Facility's Penerimaan BBM of the UL, read live and correctable here. Only
 * the corrections and added rows are stored ({@see RekapPenerimaanBbmSheet});
 * the Fuel Facility receipts are never written.
 */
class PengusahaanRekapPenerimaanBbmController extends Controller
{
    use AuthorizesFieldInput;
    use RendersReportPdf;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly RekapPenerimaanBbmSheet $sheet,
        private readonly SignatureQrService $qr,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);
        $record = $this->sheet->record($induk, $month, $year);
        $rows = $this->sheet->rows($this->sheet->sourceRows($ulUnitIds, $month, $year), $record?->overrides ?? []);

        return Inertia::render('pengusahaan/operasi/rekap-penerimaan-bbm/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'rows' => $rows,
            // The units of the UL, for the Unit column of an added row.
            'unit_names' => Unit::query()->whereIn('id', $ulUnitIds)->orderBy('id')->pluck('name')->all(),
            'total_liters' => $this->sheet->totalLiters($rows),
            'saved_at' => $record?->updated_at?->toIso8601String(),
            'can_write' => $this->canWrite($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'rows' => ['present', 'array', 'max:500'],
            'rows.*' => ['array'],
        ]);
        [$induk, , $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $month = $request->integer('month');
        $year = $request->integer('year');

        $posted = (array) $request->input('rows', []);
        Validator::make([], [])->after(function ($validator) use ($posted, $month, $year): void {
            foreach ($posted as $index => $row) {
                if (is_array($row) && ! RekapPenerimaanBbmSheet::inMonth(trim((string) ($row['tanggal'] ?? '')), $month, $year)) {
                    $validator->errors()->add("rows.{$index}.tanggal", 'Tanggal harus di bulan yang ditampilkan.');
                }
            }
        })->validate();

        $overrides = $this->sheet->sanitize($posted, $this->sheet->sourceRows($ulUnitIds, $month, $year));

        $record = OperasiRekap::query()->updateOrCreate(
            ['unit_id' => $induk->id, 'jenis' => RekapPenerimaanBbmSheet::JENIS, 'month' => $month, 'year' => $year],
            ['overrides' => $overrides, 'input_by' => $user->id],
        );

        $this->activityLogger->log(
            $record->wasRecentlyCreated ? ActivityEvent::Created : ActivityEvent::Updated,
            "Rekap Penerimaan BBM {$month}/{$year} disimpan untuk {$ulLabel}",
            $record,
            unit: $induk->id,
        );

        return back()->with('success', 'Rekap Penerimaan BBM berhasil disimpan.');
    }

    /**
     * The Formulir Rekap Penerimaan BBM of Fuel Facility, with the corrected rows.
     */
    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);
        $rows = $this->sheet->rows($this->sheet->sourceRows($ulUnitIds, $month, $year), $this->sheet->record($induk, $month, $year)?->overrides ?? []);
        $receipts = FuelFacilityBbmReceipt::query()->whereIn('id', array_filter(array_column($rows, 'receipt_id')))->get()->keyBy('id');

        $printed = array_map(function (array $row) use ($receipts): array {
            $receipt = $row['receipt_id'] !== null ? $receipts->get($row['receipt_id']) : null;
            $verifyUrl = $receipt !== null ? $this->qr->verifyUrlForFuelFacilityReceipt($receipt) : null;

            return [
                ...$row,
                'penerima_verify_url' => $verifyUrl,
                'penerima_qr' => $verifyUrl !== null ? $this->qr->pngDataUri($verifyUrl) : null,
            ];
        }, $rows);

        $logo = public_path('logo/sidebar-logo.png');

        return $this->streamReportPdf(
            $request,
            'fuel-facility.rekap-penerimaan-bbm-pdf',
            [
                'unit' => $this->displayUnitForPdf($induk, $ulLabel),
                'rekap' => [
                    'document_number' => PenerimaanBbmController::REKAP_DOC_NUMBER,
                    'revisi' => '-',
                    'tanggal_dokumen' => '-',
                    'halaman' => '',
                ],
                'rows' => $printed,
                'logo_pln' => is_file($logo) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null,
            ],
            sprintf('Rekap_Penerimaan_BBM_%s_%02d_%d.pdf', str_replace(' ', '_', $ulLabel), $month, $year),
            'landscape',
        );
    }

    private function canView(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanView)
            || $user->hasPermissionTo(PermissionName::OperasiLaporanView);
    }

    private function canWrite(User $user): bool
    {
        return $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function period(Request $request): array
    {
        $now = Carbon::now('Asia/Makassar');

        return [
            max(1, min(12, (int) ($request->integer('month') ?: $now->month))),
            max(2020, min(2100, (int) ($request->integer('year') ?: $now->year))),
        ];
    }
}
