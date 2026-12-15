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
use App\Services\Operasi\KinerjaMesinSheet;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Operasi — Kinerja Unit Mesin: filled automatically from Master
 * Mesin, Beban Tertinggi and the Jam sheets; a TL / Staf may correct any value
 * (only the corrections are stored) or reset it to the automatic one.
 */
class PengusahaanKinerjaController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly KinerjaMesinSheet $sheet,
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

        return Inertia::render('pengusahaan/operasi/kinerja/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            ...$data,
            'kondisi_options' => KinerjaMesinSheet::KONDISI,
            'catatan' => $record?->catatan ?? '',
            'saved_at' => $record?->updated_at?->toIso8601String(),
            'can_write' => $this->canWrite($user),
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
            'values.*.daya_terpasang' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'values.*.daya_mampu' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'values.*.kondisi' => ['nullable', 'string', Rule::in(KinerjaMesinSheet::KONDISI)],
            'values.*.kode_kondisi' => ['nullable', 'string', 'max:20'],
            'values.*.jam_operasi' => ['nullable', 'numeric', 'min:0', 'max:744'],
            'values.*.jam_har' => ['nullable', 'numeric', 'min:0', 'max:744'],
            'values.*.jam_gangguan' => ['nullable', 'numeric', 'min:0', 'max:744'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];

        $rows = UlReportScope::run($induk, fn (): array => $this->sheet->build($induk, $month, $year)['rows']);
        $overrides = $this->sheet->overridesFrom($validated['values'] ?? [], $rows);
        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($induk, $otherIds, $month, $year, $overrides, $validated, $user): OperasiRekap {
            $record = OperasiRekap::query()->updateOrCreate(
                ['unit_id' => $induk->id, 'jenis' => KinerjaMesinSheet::JENIS, 'month' => $month, 'year' => $year],
                ['overrides' => $overrides, 'catatan' => $validated['catatan'] ?? null, 'input_by' => $user->id],
            );

            if ($otherIds !== []) {
                OperasiRekap::query()
                    ->whereIn('unit_id', $otherIds)
                    ->where('jenis', KinerjaMesinSheet::JENIS)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->delete();
            }

            return $record;
        });

        $this->activityLogger->log(
            $record->wasRecentlyCreated ? ActivityEvent::Created : ActivityEvent::Updated,
            "Kinerja Unit Mesin {$month}/{$year} disimpan untuk {$ulLabel}",
            $record,
            unit: $induk->id,
        );

        return back()->with('success', 'Kinerja unit mesin berhasil disimpan.');
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);

        ['data' => $data, 'catatan' => $catatan] = UlReportScope::run(
            $induk,
            fn (): array => [
                'data' => $this->sheet->build($induk, $month, $year),
                'catatan' => $this->sheet->record($induk, $month, $year)?->catatan,
            ],
        );

        $pdfUnit = $this->displayUnitForPdf($induk, $ulLabel);

        $pdf = Pdf::loadView('operasi.kinerja.pdf', [
            'unit' => $pdfUnit,
            'period_label' => Indonesian::monthName($month).' '.$year,
            ...$data,
            'catatan' => $catatan,
        ])->setPaper('a4', 'landscape');

        $disposition = $request->boolean('download') ? 'download' : 'stream';

        return $pdf->{$disposition}("Kinerja_Unit_Mesin_{$pdfUnit->name}_{$month}_{$year}.pdf");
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
