<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Har\FlmOperasiController;
use App\Http\Controllers\PublicMediaController;
use App\Models\OperasiPermitToWork;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Support\PdfPhoto;
use App\Support\RequiredEvidence;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class PermitToWorkController extends Controller
{
    use AuthorizesFieldInput;

    /** @var array<string, string> */
    private const EVIDEN_MESSAGES = [
        'rows.*.eviden_file.image' => 'Eviden PTW harus berupa foto.',
        'rows.*.eviden_file.max' => 'Ukuran foto eviden PTW paling besar 10 MB.',
    ];

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(
            $this->allowsFieldInput($user, PermissionName::OperasiInputView, PermissionName::OperasiLapanganPermitToWork) ||
            $user->hasPermissionTo(PermissionName::OperasiLaporanView) ||
            // PTW lintas bidang (user, 2026-11-24): Pemeliharaan reads the operators' PTW (no writing).
            FlmOperasiController::views($user),
            403
        );

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'service_unit_id']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unitId = (int) ($request->integer('unit_id') ?: $units->first()->id);
        $unit = Unit::query()->with('serviceUnit')->findOrFail($unitId);
        abort_unless($user->canAccessUnit($unit), 403);

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $month = max(1, min(12, $month));
        $year = (int) ($request->integer('year') ?: $now->year);

        $records = OperasiPermitToWork::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('no_urut')
            ->get()
            ->keyBy('no_urut');

        $rows = [];
        $totalOpen = 0;
        $totalClose = 0;

        $rowCount = max(30, $records->keys()->max() ?? 30);

        for ($i = 1; $i <= $rowCount; $i++) {
            $rec = $records->get($i);
            $hasData = $rec && (! empty($rec->uraian) || ! empty($rec->tanggal) || ! empty($rec->eviden));
            $status = $rec ? strtolower($rec->status) : 'open';

            if ($hasData) {
                if ($status === 'close') {
                    $totalClose += 1;
                } else {
                    $totalOpen += 1;
                }
            }

            $rows[] = [
                'id' => $rec?->id,
                'no_urut' => $i,
                'uraian' => $rec?->uraian ?? '',
                'tanggal' => $rec?->tanggal?->format('Y-m-d') ?? '',
                'status' => $status,
                'eviden' => $rec?->eviden,
                'eviden_url' => $this->evidenUrl($rec?->eviden),
            ];
        }

        $totalItems = $totalOpen + $totalClose;

        return Inertia::render('operasi/input/permit-to-work/index', [
            'filters' => [
                'unit_id' => $unit->id,
                'month' => $month,
                'year' => $year,
            ],
            'rows' => $rows,
            'summary' => [
                'total_ptw' => $totalItems,
                'total_open' => $totalOpen,
                'total_close' => $totalClose,
                'completion_rate' => $totalItems > 0 ? round(($totalClose / $totalItems) * 100, 1) : 0,
            ],
            'options' => [
                'units' => $units->all(),
                'years' => range($year - 3, $year + 1),
            ],
            'can_write' => $this->allowsFieldInput($user, PermissionName::OperasiInputWrite, PermissionName::OperasiLapanganPermitToWork),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiInputWrite, PermissionName::OperasiLapanganPermitToWork), 403);

        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'rows' => ['required', 'array'],
            'rows.*.no_urut' => ['required', 'integer', 'min:1'],
            'rows.*.uraian' => ['nullable', 'string'],
            'rows.*.tanggal' => ['nullable', 'date'],
            'rows.*.status' => ['required', 'string', 'in:open,close'],
            // Keep existing photo via stored path; upload a new one via eviden_file.
            'rows.*.eviden' => ['nullable', 'string', 'max:255'],
            'rows.*.eviden_file' => ['nullable', 'image', 'max:10240'],
        ], self::EVIDEN_MESSAGES);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $folder = "operasi-ptw/{$unit->id}";

        $existing = OperasiPermitToWork::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->get()
            ->keyBy('no_urut');

        $previousPhotos = $existing->pluck('eviden')->filter()->values()->all();
        $keptPhotos = [];

        // Every PTW needs its foto eviden (user, 2026-12-28).
        $evidence = new RequiredEvidence;
        foreach ($validated['rows'] as $index => $row) {
            $filled = trim((string) ($row['uraian'] ?? '')) !== '' || ! empty($row['tanggal']);
            $old = $existing->get((int) $row['no_urut']);
            $oldFilled = $old !== null && (trim((string) $old->uraian) !== '' || $old->tanggal !== null);
            $evidence->photo(
                "rows.{$index}.eviden",
                "PTW no. {$row['no_urut']}",
                ! $filled || RequiredEvidence::kept($row, $request->file("rows.{$index}.eviden_file"), $old?->eviden)
                    || (str_starts_with((string) ($row['eviden'] ?? ''), $folder.'/') && Storage::disk('public')->exists($row['eviden'])),
                $oldFilled && $old->eviden === null,
            );
        }
        $evidence->validate();

        DB::transaction(function () use ($validated, $request, $unit, $year, $month, $user, $folder, $existing, &$keptPhotos): void {
            foreach ($validated['rows'] as $index => $row) {
                $noUrut = (int) $row['no_urut'];
                /** @var OperasiPermitToWork|null $old */
                $old = $existing->get($noUrut);
                $upload = $request->file("rows.{$index}.eviden_file");
                $eviden = $this->resolveEviden($row, $upload, $old?->eviden, $folder);

                $hasData = ! empty(trim((string) ($row['uraian'] ?? ''))) || ! empty($row['tanggal']) || $eviden !== null;

                if (! $hasData) {
                    OperasiPermitToWork::query()
                        ->where('unit_id', $unit->id)
                        ->where('year', $year)
                        ->where('month', $month)
                        ->where('no_urut', $noUrut)
                        ->delete();

                    continue;
                }

                if ($eviden !== null) {
                    $keptPhotos[] = $eviden;
                }

                OperasiPermitToWork::query()->updateOrCreate(
                    [
                        'unit_id' => $unit->id,
                        'year' => $year,
                        'month' => $month,
                        'no_urut' => $noUrut,
                    ],
                    [
                        'uraian' => $row['uraian'] ?? null,
                        'tanggal' => ! empty($row['tanggal']) ? Carbon::parse($row['tanggal'])->toDateString() : null,
                        'status' => strtolower($row['status']),
                        'eviden' => $eviden,
                        'input_by' => $user->id,
                    ]
                );
            }
        });

        $removedPhotos = array_values(array_diff($previousPhotos, $keptPhotos));
        if ($removedPhotos !== []) {
            Storage::disk('public')->delete($removedPhotos);
        }

        $this->activityLogger->log(
            ActivityEvent::Created,
            "Menyimpan laporan permit to work {$unit->name}",
            $unit,
            unit: $unit->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Laporan Permit to Work berhasil disimpan.']);

        return back();
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless(
            $this->allowsFieldInput($user, PermissionName::OperasiInputView, PermissionName::OperasiLapanganPermitToWork) ||
            $user->hasPermissionTo(PermissionName::OperasiLaporanView) ||
            // PTW lintas bidang (user, 2026-11-24): Pemeliharaan reads the operators' PTW (no writing).
            FlmOperasiController::views($user),
            403
        );

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'service_unit_id']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unitId = (int) ($request->integer('unit_id') ?: $units->first()->id);
        $unit = Unit::query()->with('serviceUnit')->findOrFail($unitId);
        abort_unless($user->canAccessUnit($unit), 403);

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $month = max(1, min(12, $month));
        $year = (int) ($request->integer('year') ?: $now->year);

        [$view, $data] = $this->pdfView($unit, $month, $year);
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', 'portrait');

        $safeUnitName = str_replace(' ', '_', $unit->name);

        return $pdf->download("Laporan_PTW_{$safeUnitName}_{$month}_{$year}.pdf");
    }

    /**
     * The PDF view and its data for one unit & period — shared by the PDF and
     * the Laporan Operasi Pembangkit document.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function pdfView(Unit $unit, int $month, int $year): array
    {
        $records = OperasiPermitToWork::query()
            ->where('unit_id', $unit->id)
            ->where('year', $year)
            ->where('month', $month)
            ->orderBy('no_urut')
            ->get()
            ->keyBy('no_urut');

        $rows = [];
        $totalOpen = 0;
        $totalClose = 0;
        $totalEviden = 0;

        $rowCount = max(30, $records->keys()->max() ?? 30);

        for ($i = 1; $i <= $rowCount; $i++) {
            $rec = $records->get($i);
            $hasData = $rec && (! empty($rec->uraian) || ! empty($rec->tanggal) || ! empty($rec->eviden));
            $status = $rec ? strtolower($rec->status) : 'open';

            $isOpen = $hasData && $status === 'open';
            $isClose = $hasData && $status === 'close';

            if ($isOpen) {
                $totalOpen += 1;
            }
            if ($isClose) {
                $totalClose += 1;
            }

            $evidenUrl = $this->evidenUrl($rec?->eviden, embed: true);
            if ($evidenUrl !== null) {
                $totalEviden += 1;
            }

            $rows[] = [
                'no_urut' => $i,
                'uraian' => $rec?->uraian ?? '',
                'tanggal' => $rec?->tanggal?->format('d/m/Y') ?? '',
                'open' => $isOpen ? '✓' : '',
                'close' => $isClose ? '✓' : '',
                'eviden_url' => $evidenUrl,
            ];
        }

        $monthNames = [
            1 => 'JANUARI', 2 => 'FEBRUARI', 3 => 'MARET', 4 => 'APRIL',
            5 => 'MEI', 6 => 'JUNI', 7 => 'JULI', 8 => 'AGUSTUS',
            9 => 'SEPTEMBER', 10 => 'OKTOBER', 11 => 'NOVEMBER', 12 => 'DESEMBER',
        ];
        $monthName = $monthNames[$month] ?? '';

        $logoLeftPath = public_path('logo/sidebar-logo.png');
        $logoRightPath = public_path('logo/mkp.jpg');
        $logoLeft = file_exists($logoLeftPath) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoLeftPath)) : null;
        $logoRight = file_exists($logoRightPath) ? 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($logoRightPath)) : null;

        return ['operasi.input.permit-to-work-pdf', [
            'unit' => $unit,
            'month' => $month,
            'year' => $year,
            'monthName' => $monthName,
            'rows' => $rows,
            'totalOpen' => $totalOpen,
            'totalClose' => $totalClose,
            'totalEviden' => $totalEviden,
            'logoLeft' => $logoLeft,
            'logoRight' => $logoRight,
        ]];
    }

    /**
     * Resolve the stored eviden photo path for a row after save.
     *
     * @param  array<string, mixed>  $row
     */
    private function resolveEviden(array $row, mixed $upload, ?string $current, string $folder): ?string
    {
        if ($upload instanceof UploadedFile) {
            return $upload->store($folder, 'public');
        }

        if (! array_key_exists('eviden', $row)) {
            return $current;
        }

        $candidate = trim((string) ($row['eviden'] ?? ''));

        if ($candidate !== '' && str_starts_with($candidate, $folder.'/') && ($candidate === $current || Storage::disk('public')->exists($candidate))) {
            return $candidate;
        }

        return null;
    }

    /**
     * Public media URL for the UI, or resized base64 data URI for dompdf.
     */
    private function evidenUrl(?string $path, bool $embed = false): ?string
    {
        if ($path === null || $path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return $embed
            ? PdfPhoto::dataUri($path)
            : PublicMediaController::url($path);
    }
}
