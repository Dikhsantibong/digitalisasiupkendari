<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\OperasiRekap;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operasi\FjkSheet;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * FJK — Realisasi Jam Kerja Bulanan Mesin Pembangkit, Akses 2 Input Operasi
 * (user, 2026-12-22). One sheet per UL and year, shown up to the chosen
 * month; see {@see FjkSheet}.
 */
class PengusahaanFjkController extends Controller
{
    use RendersReportPdf;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly FjkSheet $sheet,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);
        $record = UlReportScope::run($induk, fn (): ?OperasiRekap => $this->sheet->record($induk, $year));

        return Inertia::render('pengusahaan/operasi/fjk/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'columns' => UlReportScope::run($induk, fn (): array => $this->sheet->build($induk, $year, $month)),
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
            'machines' => ['present', 'array'],
            'machines.*' => ['array'],
        ]);
        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $month = $request->integer('month');
        $year = $request->integer('year');

        UlReportScope::run($induk, function () use ($induk, $month, $year, $request, $user, $ulLabel): void {
            $machines = $this->sheet->machines($induk);
            $record = $this->sheet->record($induk, $year);
            $overrides = $this->sheet->sanitize(
                (array) $request->input('machines', []),
                $machines,
                $this->sheet->sourceJk($induk, $year, $month, $machines),
                $month,
                $record?->overrides ?? [],
            );

            $record = OperasiRekap::query()->updateOrCreate(
                ['unit_id' => $induk->id, 'jenis' => FjkSheet::JENIS, 'month' => FjkSheet::YEAR_MONTH, 'year' => $year],
                ['overrides' => $overrides, 'input_by' => $user->id],
            );

            $this->activityLogger->log(
                $record->wasRecentlyCreated ? ActivityEvent::Created : ActivityEvent::Updated,
                "FJK mesin {$year} disimpan untuk {$ulLabel}",
                $record,
                unit: $induk->id,
            );
        });

        return back()->with('success', 'FJK mesin berhasil disimpan.');
    }

    /**
     * The Realisasi Jam Kerja Bulanan Mesin Pembangkit as of the month.
     */
    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);

        return $this->streamReportPdf(
            $request,
            'operasi.fjk.pdf',
            [
                'unit' => $this->displayUnitForPdf($induk, $ulLabel),
                'month' => $month,
                'year' => $year,
                'columns' => UlReportScope::run($induk, fn (): array => $this->sheet->build($induk, $year, $month)),
                'manager' => $induk->manager()?->name,
                // Signed on the 1st of the next month, as the field sheet.
                'signed_on' => Carbon::create($year, $month, 1)->addMonth(),
            ],
            sprintf('FJK_Mesin_%s_%02d_%d.pdf', str_replace(' ', '_', $ulLabel), $month, $year),
            'landscape',
        );
    }

    /**
     * FJK Mesin is TL & Staf Operasi's (Akses 2), not an operator input
     * (user, 2026-12-22): operasi.pengusahaan.input does not open it. The
     * Koordinator Operasi fills it like the other inputs (user, 2026-12-29).
     */
    private function canView(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::OperasiPengusahaanView)
            || $user->hasPermissionTo(PermissionName::OperasiPengusahaanInputAll)
            || $user->hasPermissionTo(PermissionName::OperasiLaporanView);
    }

    private function canWrite(User $user): bool
    {
        return $user->hasPermissionTo(PermissionName::OperasiPengusahaanWrite)
            || $user->hasPermissionTo(PermissionName::OperasiPengusahaanInputAll);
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
