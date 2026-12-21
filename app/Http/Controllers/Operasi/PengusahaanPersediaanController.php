<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Enums\PersediaanJenis;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\OperasiPersediaan;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operasi\PersediaanSheet;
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
 * Operasi — Persediaan Bahan Bakar and Persediaan Pelumas: the
 * daily stock per jenis, with the sheet passed as the route's `jenis` default.
 * Penerimaan and pengiriman (BBM: TUG 8, Pinjam THAS; pelumas: TUG 8, TUG 10,
 * Over Flow) are typed in — BBM penerimaan starts from Fuel Facility's
 * Penerimaan BBM and only corrections are stored —, pemakaian comes from the Pemakaian
 * sheet and the opening stock is carried from last month (correctable).
 */
class PengusahaanPersediaanController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly PersediaanSheet $sheet,
    ) {}

    public function index(Request $request, PersediaanJenis $jenis): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        ['items' => $items, 'record' => $record, 'carried_opening' => $carriedOpening, 'pemakaian' => $pemakaian, 'penerimaan_source' => $penerimaanSource] = UlReportScope::run(
            $induk,
            function () use ($induk, $jenis, $month, $year): array {
                $items = $this->sheet->items($induk, $jenis);

                return [
                    'items' => $items,
                    'record' => $this->sheet->record($induk, $jenis, $month, $year),
                    'carried_opening' => $this->sheet->carriedOpening($induk, $jenis, $month, $year, $items),
                    'pemakaian' => $this->sheet->pemakaian($induk, $jenis, $month, $year, $items),
                    'penerimaan_source' => $this->sheet->fuelFacilityPenerimaan($induk, $jenis, $month, $year, $items),
                ];
            },
        );

        return Inertia::render("pengusahaan/operasi/persediaan-{$jenis->value}/index", [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'items' => $items,
            'kirim_columns' => $this->sheet->kirimColumns($jenis),
            'periods' => $this->sheet->periods($jenis, $daysInMonth),
            'days_in_month' => $daysInMonth,
            // Stored corrections + Fuel Facility penerimaan on the other days.
            'entries' => (object) $this->sheet->withPenerimaanSource($record?->entries ?? [], $penerimaanSource),
            'penerimaan_source' => $jenis === PersediaanJenis::Bbm ? (object) $penerimaanSource : null,
            'opening' => (object) ($record?->opening ?? []),
            'carried_opening' => (object) $carriedOpening,
            'pemakaian' => (object) $pemakaian,
            'catatan' => $record?->catatan ?? '',
            'saved_at' => $record?->updated_at?->toIso8601String(),
            'can_write' => $this->canWrite($user),
            'can_manage_master' => $user->hasPermissionTo(PermissionName::OperasiMasterManage),
        ]);
    }

    public function store(Request $request, PersediaanJenis $jenis): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canWrite($user), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'opening' => ['nullable', 'array'],
            'opening.*' => ['nullable', 'numeric', 'min:0'],
            'entries' => ['nullable', 'array'],
            'entries.*' => ['array'],
            'entries.*.*' => ['array'],
            'entries.*.*.*' => ['nullable', 'numeric', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ], [
            'entries.*.*.*.min' => 'Jumlah tidak boleh negatif.',
            'opening.*.min' => 'Persediaan awal tidak boleh negatif.',
        ]);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        ['items' => $items, 'carried' => $carried, 'pemakaian' => $pemakaian, 'source' => $source] = UlReportScope::run(
            $induk,
            function () use ($induk, $jenis, $month, $year): array {
                $items = $this->sheet->items($induk, $jenis);

                return [
                    'items' => $items,
                    'carried' => $this->sheet->carriedOpening($induk, $jenis, $month, $year, $items),
                    'pemakaian' => $this->sheet->pemakaian($induk, $jenis, $month, $year, $items),
                    'source' => $this->sheet->fuelFacilityPenerimaan($induk, $jenis, $month, $year, $items),
                ];
            },
        );

        // Only penerimaan that differs from Fuel Facility is stored; the receipts themselves are never touched.
        $entries = $this->sheet->sanitize($jenis, $validated['entries'] ?? [], $items, $daysInMonth, $source);

        // Only an opening that differs from last month's saldo akhir is a correction worth keeping.
        $opening = [];
        foreach ($items as $item) {
            $value = $validated['opening'][$item['key']] ?? null;

            if (is_numeric($value) && round((float) $value, 2) !== round((float) ($carried[$item['key']] ?? 0), 2)) {
                $opening[$item['key']] = round((float) $value, 2);
            }
        }

        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($induk, $otherIds, $jenis, $month, $year, $opening, $entries, $validated, $user, $items, $carried, $pemakaian, $daysInMonth, $source): OperasiPersediaan {
            $record = OperasiPersediaan::query()->firstOrNew(['unit_id' => $induk->id, 'jenis' => $jenis, 'month' => $month, 'year' => $year]);
            $record->fill(['opening' => $opening, 'entries' => $entries, 'catatan' => $validated['catatan'] ?? null, 'input_by' => $user->id]);
            $computed = $this->sheet->compute($jenis, $items, $this->sheet->openingOf($record, $carried, $items), $this->sheet->withPenerimaanSource($entries, $source), $pemakaian, $daysInMonth);
            $record->closing = array_map(fn (array $block): float => $block['total']['akhir'], $computed);
            $record->save();

            if ($otherIds !== []) {
                OperasiPersediaan::query()
                    ->whereIn('unit_id', $otherIds)
                    ->where('jenis', $jenis)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->delete();
            }

            return $record;
        });

        $this->activityLogger->log(
            $record->wasRecentlyCreated ? ActivityEvent::Created : ActivityEvent::Updated,
            "{$jenis->label()} {$month}/{$year} disimpan untuk {$ulLabel}",
            $record,
            unit: $induk->id,
        );

        return back()->with('success', "{$jenis->label()} berhasil disimpan.");
    }

    public function pdf(Request $request, PersediaanJenis $jenis): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        ['items' => $items, 'record' => $record, 'sheet_data' => $sheetData] = UlReportScope::run(
            $induk,
            function () use ($induk, $jenis, $month, $year, $daysInMonth): array {
                $items = $this->sheet->items($induk, $jenis);
                $record = $this->sheet->record($induk, $jenis, $month, $year);
                $opening = $this->sheet->openingOf($record, $this->sheet->carriedOpening($induk, $jenis, $month, $year, $items), $items);

                return [
                    'items' => $items,
                    'record' => $record,
                    'sheet_data' => $this->sheet->compute($jenis, $items, $opening, $this->sheet->entries($induk, $jenis, $month, $year, $items, $record), $this->sheet->pemakaian($induk, $jenis, $month, $year, $items), $daysInMonth),
                ];
            },
        );

        $pdfUnit = $this->displayUnitForPdf($induk, $ulLabel);

        $pdf = Pdf::loadView('operasi.persediaan.pdf', [
            'unit' => $pdfUnit,
            'title' => $jenis->title(),
            'period_label' => Indonesian::monthName($month).' '.$year,
            'items' => $items,
            'kirim_columns' => $this->sheet->kirimColumns($jenis),
            'periods' => $this->sheet->periods($jenis, $daysInMonth),
            'days_in_month' => $daysInMonth,
            'sheet' => $sheetData,
            'catatan' => $record?->catatan,
        ])->setPaper('a4', count($items) > 1 ? 'landscape' : 'portrait');

        $file = str_replace(' ', '_', $jenis->label());
        $disposition = $request->boolean('download') ? 'download' : 'stream';

        return $pdf->{$disposition}("{$file}_{$pdfUnit->name}_{$month}_{$year}.pdf");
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
