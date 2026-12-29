<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\OperasiPemakaianPelumas;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operasi\PelumasOpname;
use App\Services\Operasi\PelumasPerJenis;
use App\Services\Operasi\PemakaianPelumasSheet;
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
 * Operasi — Pemakaian Pelumas: the monthly sheet of pelumas used
 * per jenis pelumas × mesin per tanggal. The jenis pelumas come from the
 * unit's master (Data Master Operasi → Jenis Pelumas), so every unit has its
 * own columns; TL & Staf Operasi fill it, Manager UL and the UP read it.
 */
class PengusahaanPemakaianPelumasController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly PemakaianPelumasSheet $sheet,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        ['columns' => $columns, 'record' => $record, 'readings' => $readings, 'ganti' => $ganti, 'summary' => $summary] = UlReportScope::run(
            $induk,
            function () use ($induk, $month, $year, $daysInMonth): array {
                $columns = $this->sheet->columns($induk);
                $record = $this->record($induk, $month, $year);
                $readings = $this->sheet->sanitize($record?->raw_readings ?? [], $columns, $daysInMonth);
                $ganti = $this->sheet->sanitize($record?->readings_ganti ?? [], $columns, $daysInMonth);

                return [
                    'columns' => $columns,
                    'record' => $record,
                    'readings' => $readings,
                    'ganti' => $ganti,
                    'summary' => $this->sheet->summarize($readings, $columns, $daysInMonth),
                ];
            },
        );

        return Inertia::render('pengusahaan/operasi/pemakaian-pelumas/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'lubricants' => $columns,
            'days_in_month' => $daysInMonth,
            'periods' => $this->sheet->periods($daysInMonth),
            'readings' => (object) $this->sheet->tambahOf($readings, $ganti),
            'readings_ganti' => (object) $ganti,
            'totals_by_lubricant' => (object) $summary['totals_by_lubricant'],
            'grand_total_liter' => $summary['grand_total'],
            'catatan' => $record?->catatan ?? '',
            'saved_at' => $record?->updated_at?->toIso8601String(),
            'can_write' => $this->canWrite($user),
            'can_manage_master' => $user->hasPermissionTo(PermissionName::OperasiMasterManage),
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
            'readings' => ['nullable', 'array'],
            'readings.*' => ['array'],
            'readings.*.*' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'readings_ganti' => ['nullable', 'array'],
            'readings_ganti.*' => ['array'],
            'readings_ganti.*.*' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ]);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        $columns = UlReportScope::run($induk, fn (): array => $this->sheet->columns($induk));
        // `readings` is the pelumas tambah, `readings_ganti` the pelumas ganti; the sheet total is both.
        $ganti = $this->sheet->sanitize($validated['readings_ganti'] ?? [], $columns, $daysInMonth);
        $readings = $this->sheet->combine($this->sheet->sanitize($validated['readings'] ?? [], $columns, $daysInMonth), $ganti);
        $summary = $this->sheet->summarize($readings, $columns, $daysInMonth);
        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($induk, $otherIds, $month, $year, $readings, $ganti, $summary, $validated, $user): OperasiPemakaianPelumas {
            $record = OperasiPemakaianPelumas::query()->updateOrCreate(
                ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
                [
                    'raw_readings' => $readings,
                    'readings_ganti' => $ganti,
                    'totals_by_lubricant' => $summary['totals_by_lubricant'],
                    'totals_by_machine' => $summary['totals_by_machine'],
                    'grand_total_liter' => $summary['grand_total'],
                    'catatan' => $validated['catatan'] ?? null,
                    'input_by' => $user->id,
                ],
            );

            $record->items()->delete();
            $record->items()->createMany($summary['items']);

            if ($otherIds !== []) {
                OperasiPemakaianPelumas::query()
                    ->whereIn('unit_id', $otherIds)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->get()
                    ->each(function (OperasiPemakaianPelumas $sibling): void {
                        $sibling->items()->delete();
                        $sibling->delete();
                    });
            }

            return $record;
        });

        $this->activityLogger->log(
            $record->wasRecentlyCreated ? ActivityEvent::Created : ActivityEvent::Updated,
            "Pemakaian Pelumas {$month}/{$year} disimpan untuk {$ulLabel}",
            $record,
            unit: $induk->id,
        );

        return back()->with('success', 'Pemakaian pelumas berhasil disimpan.');
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

        ['columns' => $columns, 'record' => $record, 'readings' => $readings, 'summary' => $summary, 'from_opname' => $fromOpname, 'used_only' => $usedOnly] = UlReportScope::run(
            $induk,
            function () use ($request, $induk, $month, $year, $daysInMonth): array {
                $columns = $this->sheet->columns($induk);
                $record = $this->record($induk, $month, $year);
                $readings = $this->sheet->sanitize($record?->raw_readings ?? [], $columns, $daysInMonth);
                $fromOpname = false;
                $usedOnly = false;

                // The Laporan Operasi also takes the operators' Opname Pelumas (PelumasOpname), one block per jenis.
                if ($request->attributes->getBoolean('embedded_in_report')) {
                    ['columns' => $columns, 'readings' => $readings, 'used' => $fromOpname] = app(PelumasOpname::class)->fillSheet($induk, $month, $year, $readings, $columns);
                    $perJenis = app(PelumasPerJenis::class);
                    [$columns, $readings] = $perJenis->pemakaian($columns, $readings);
                    if ($usedOnly = count($this->sheet->chunkForPrint($columns)) > 1) {
                        $columns = $perJenis->usedMachines($columns, $readings);
                    }
                }

                return [
                    'columns' => $columns,
                    'record' => $record,
                    'readings' => $readings,
                    'summary' => $this->sheet->summarize($readings, $columns, $daysInMonth),
                    'from_opname' => $fromOpname,
                    'used_only' => $usedOnly,
                ];
            },
        );

        $pdfUnit = $this->displayUnitForPdf($induk, $ulLabel);

        $pdf = Pdf::loadView('operasi.pemakaian-pelumas.pdf', [
            'unit' => $pdfUnit,
            'period_label' => Indonesian::monthName($month).' '.$year,
            'chunks' => $this->sheet->chunkForPrint($columns),
            'periods' => $this->sheet->periods($daysInMonth),
            'readings' => $readings,
            'summary' => $summary,
            'catatan' => $record?->catatan ?? '',
            'from_opname' => $fromOpname,
            'used_only' => $usedOnly,
            'keyOf' => fn (int $lubricantId, int $machineId): string => $this->sheet->key($lubricantId, $machineId),
        ])->setPaper('a4', 'landscape');

        $disposition = $request->boolean('download') ? 'download' : 'stream';

        return $pdf->{$disposition}("Pemakaian_Pelumas_{$pdfUnit->name}_{$month}_{$year}.pdf");
    }

    /**
     * Pelumas Tambah & Ganti: read-only, per mesin per tanggal, from the
     * tambah / ganti split of Pemakaian Pelumas.
     */
    public function tambahGanti(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user);
        [$month, $year] = $this->period($request);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->tambahGantiForDisplay($induk, $month, $year));

        return Inertia::render('pengusahaan/operasi/pelumas-tambah-ganti/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            ...$data,
        ]);
    }

    public function tambahGantiPdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        [$month, $year] = $this->period($request);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->tambahGantiForDisplay($induk, $month, $year));
        $jenis = $request->query('jenis') === 'ganti' ? 'ganti' : 'tambah';
        $blocks = $data['blocks'];
        $lubricantId = in_array($request->integer('lubricant'), array_column($blocks, 'id'), true) ? $request->integer('lubricant') : null;
        $shownBlocks = $lubricantId === null
            ? $blocks
            : array_values(array_filter($blocks, fn (array $block): bool => $block['id'] === $lubricantId));

        $readings = $data[$jenis];
        $multiBlock = count($shownBlocks) > 1;
        $totalCols = array_sum(array_map(
            fn (array $block): int => array_sum(array_map(fn (array $group): int => count($group['machines']), $block['groups'])) + ($multiBlock ? 1 : 0),
            $shownBlocks,
        ));
        $orientation = $multiBlock || $totalCols > 10 ? 'landscape' : 'portrait';
        $chunks = $this->sheet->chunkBlocksForPrint($shownBlocks, $orientation === 'landscape' ? 16 : 10);

        $totalsByLubricant = [];
        foreach ($shownBlocks as $block) {
            $sum = 0.0;
            foreach ($block['groups'] as $group) {
                foreach ($group['machines'] as $machine) {
                    $sum += array_sum($readings[$this->sheet->key($block['id'], $machine['id'])] ?? []);
                }
            }
            $totalsByLubricant[$block['id']] = round($sum, 2);
        }
        $grandTotal = round(array_sum($totalsByLubricant), 2);

        $pdfUnit = $this->displayUnitForPdf($induk, $ulLabel);

        $pdf = Pdf::loadView('operasi.pemakaian-pelumas.tambah-ganti-pdf', [
            'unit' => $pdfUnit,
            'period_label' => Indonesian::monthName($month).' '.$year,
            'title' => 'PEMAKAIAN PELUMAS '.strtoupper($jenis).($lubricantId ? ' - '.strtoupper($shownBlocks[0]['name']) : '').' (LTR)',
            'chunks' => $chunks,
            'blocks' => $shownBlocks,
            'readings' => $readings,
            'days_in_month' => $data['days_in_month'],
            'totals_by_lubricant' => $totalsByLubricant,
            'grand_total' => $grandTotal,
            'orientation' => $orientation,
            'keyOf' => fn (int $lubricantId, int $machineId): string => $this->sheet->key($lubricantId, $machineId),
        ])->setPaper('a4', $orientation);

        $disposition = $request->boolean('download') ? 'download' : 'stream';

        return $pdf->{$disposition}('Pelumas_'.ucfirst($jenis)."_{$pdfUnit->name}_{$month}_{$year}.pdf");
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

    private function record(Unit $unit, int $month, int $year): ?OperasiPemakaianPelumas
    {
        return UlReportScope::first(OperasiPemakaianPelumas::query()
            ->where('unit_id', $unit->id)
            ->where('month', $month)
            ->where('year', $year)
        );
    }
}
