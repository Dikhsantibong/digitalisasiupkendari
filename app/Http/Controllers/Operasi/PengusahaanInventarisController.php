<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\OperasiRekap;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operasi\InventarisMesinSheet;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Operasi — Daftar Inventarisasi Mesin: the Master Mesin data of
 * the unit with the month's daya mampu & beban tertinggi (Beban Tertinggi);
 * mampu / beban can be corrected and each machine gets a keterangan.
 */
class PengusahaanInventarisController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly InventarisMesinSheet $sheet,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);

        ['record' => $record, 'data' => $data] = UlReportScope::run(
            $induk,
            fn (): array => [
                'record' => $this->sheet->record($induk, $month, $year),
                'data' => $this->sheet->build($induk, $month, $year),
            ],
        );

        return Inertia::render('pengusahaan/operasi/inventaris-mesin/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            ...$data,
            'saved_at' => $record?->updated_at?->toIso8601String(),
            'can_write' => $this->canWrite($user),
            'can_manage_machines' => $user->hasPermissionTo(PermissionName::MachineUpdate),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'values' => ['nullable', 'array'],
            'values.*.mampu' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'values.*.beban' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'values.*.ket' => ['nullable', 'string', 'max:200'],
        ]);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];

        $rows = UlReportScope::run($induk, fn (): array => $this->sheet->build($induk, $month, $year)['rows']);
        $overrides = $this->sheet->overridesFrom($validated['values'] ?? [], $rows);
        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($induk, $otherIds, $month, $year, $overrides, $user): OperasiRekap {
            $record = OperasiRekap::query()->updateOrCreate(
                ['unit_id' => $induk->id, 'jenis' => InventarisMesinSheet::JENIS, 'month' => $month, 'year' => $year],
                ['overrides' => $overrides, 'input_by' => $user->id],
            );

            if ($otherIds !== []) {
                OperasiRekap::query()
                    ->whereIn('unit_id', $otherIds)
                    ->where('jenis', InventarisMesinSheet::JENIS)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->delete();
            }

            return $record;
        });

        $this->activityLogger->log(
            $record->wasRecentlyCreated ? ActivityEvent::Created : ActivityEvent::Updated,
            "Daftar Inventarisasi Mesin {$month}/{$year} disimpan untuk {$ulLabel}",
            $record,
            unit: $induk->id,
        );

        return back()->with('success', 'Daftar inventarisasi mesin berhasil disimpan.');
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->build($induk, $month, $year));
        $pdfUnit = $this->displayUnitForPdf($induk, $ulLabel);

        $pdf = Pdf::loadView('operasi.inventaris-mesin.pdf', [
            'unit' => $pdfUnit,
            'period_label' => Indonesian::monthName($month).' '.$year,
            ...$data,
        ])->setPaper('a4', 'landscape');

        $disposition = $request->boolean('download') ? 'download' : 'stream';

        return $pdf->{$disposition}("Inventarisasi_Mesin_{$pdfUnit->name}_{$month}_{$year}.pdf");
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
        $now = Carbon::now();

        return [
            max(1, min(12, (int) ($request->integer('month') ?: $now->month))),
            max(2020, min(2100, (int) ($request->integer('year') ?: $now->year))),
        ];
    }
}
