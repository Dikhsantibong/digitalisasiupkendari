<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\DailyEngineReport;
use App\Models\Machine;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Operasi\KwhOpname;
use App\Services\Operasi\KwhSheet;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Operasi — kWh: Stand kWh Harian (the only input: the daily PROD
 * and PS kWh meter stands per mesin, kept on DailyEngineReport so the Laporan
 * Pengusahaan and every kWh sheet read the same numbers), Stand kWh Meter
 * untuk Transfer Pricing, kWh Rekap, SFC Netto, Energi Dibangkit and Energi
 * Pemakaian Sendiri.
 */
class PengusahaanKwhController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    /** @var array<string, array{field: 'nett'|'ps', title: string, heading: string}> */
    private const ENERGI = [
        'dibangkit' => ['field' => 'nett', 'title' => 'Energi Dibangkit', 'heading' => 'ENERGI DIBANGKIT (KWH)'],
        'pemakaian-sendiri' => ['field' => 'ps', 'title' => 'Energi Pemakaian Sendiri', 'heading' => 'ENERGI PEMAKAIAN SENDIRI (KWH)'],
    ];

    /** @var array<string, array{basis: 'produksi'|'nett', heading: string, basis_label: string, decimals: int, doc_no: string, file: string}> */
    private const SFC = [
        'sfc' => ['basis' => 'produksi', 'heading' => 'SPESIFIK FUEL CONSUMPTION (LTR/KWH)', 'basis_label' => 'kWh', 'decimals' => 4, 'doc_no' => 'LK.02.04.46.0904', 'file' => 'SFC'],
        'sfc-netto' => ['basis' => 'nett', 'heading' => 'SPESIFIK FUEL CONSUMPTION NETTO (LTR/KWH)', 'basis_label' => 'kWh Netto', 'decimals' => 3, 'doc_no' => 'LK.02.04.46.0905', 'file' => 'SFC_Netto'],
    ];

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly KwhSheet $sheet,
        private readonly KwhOpname $kwhOpname,
    ) {}

    public function harian(Request $request): Response
    {
        [$user, $induk, $units, $ulLabel, $month, $year] = $this->context($request);
        $sheets = UlReportScope::run($induk, fn (): array => $this->sheet->harian($induk, $month, $year));

        return Inertia::render('pengusahaan/operasi/stand-kwh/index', [
            ...$this->shared($induk, $ulLabel, $units, $month, $year),
            'sheets' => $sheets,
            'synced_from_opname' => collect($sheets)->contains('synced_from_opname', true),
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
            'stands' => ['nullable', 'array'],
            'stands.*' => ['array'],
            'stands.*.*.produksi' => ['nullable', 'numeric', 'min:0'],
            'stands.*.*.ps' => ['nullable', 'numeric', 'min:0'],
            'opening' => ['nullable', 'array'],
            'opening.*.produksi' => ['nullable', 'numeric', 'min:0'],
            'opening.*.ps' => ['nullable', 'numeric', 'min:0'],
        ], [
            '*.min' => 'Stand kWh tidak boleh negatif.',
            'stands.*.*.*.min' => 'Stand kWh tidak boleh negatif.',
        ]);

        [$induk, , $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user, requireParam: true);

        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $start = Carbon::create($year, $month, 1);
        $machineModels = Machine::query()->whereIn('unit_id', $ulUnitIds)->where('is_active', true)->get(['id', 'unit_id']);
        $machines = $machineModels->pluck('unit_id', 'id');
        $opnameByMachine = $this->kwhOpname->forMachines($machineModels, $month, $year);

        DB::transaction(function () use ($validated, $machines, $opnameByMachine, $start, $induk, $user): void {
            foreach ($validated['opening'] ?? [] as $machineId => $opening) {
                $mId = (int) $machineId;
                if (! $machines->has($mId)) {
                    continue;
                }
                // The opening stand is only asked while the machine has no earlier kWh reading.
                $hasPrevious = DailyEngineReport::query()
                    ->where('engine_id', $mId)
                    ->whereDate('report_date', '<', $start->toDateString())
                    ->where(function ($q): void {
                        $q->whereNotNull('kwh_produksi_stand_akhir')
                            ->orWhereNotNull('kwh_pakai_sendiri_stand_akhir');
                    })
                    ->exists();
                $opname = $opnameByMachine[$mId] ?? null;
                $hasPrevOpname = $opname !== null
                    && ($opname['prev_closing']['produksi'] !== null || $opname['prev_closing']['ps'] !== null);
                if ($hasPrevious || $hasPrevOpname) {
                    continue;
                }

                $this->saveStand(
                    (int) $machines->get($mId, $induk->id),
                    $user,
                    $mId,
                    $start->copy()->subDay(),
                    $opening['produksi'] ?? null,
                    $opening['ps'] ?? null,
                    $opname['first_awal']['produksi'] ?? null,
                    $opname['first_awal']['ps'] ?? null,
                );
            }

            foreach ($validated['stands'] ?? [] as $machineId => $days) {
                $mId = (int) $machineId;
                if (! $machines->has($mId)) {
                    continue;
                }

                $machineUnitId = (int) $machines->get($mId, $induk->id);
                foreach ($days as $day => $stand) {
                    $dayInt = (int) $day;
                    if ($dayInt < 1 || $dayInt > $start->daysInMonth) {
                        continue;
                    }

                    $opDay = $opnameByMachine[$mId]['daily'][$dayInt] ?? null;
                    $this->saveStand(
                        $machineUnitId,
                        $user,
                        $mId,
                        $start->copy()->day($dayInt),
                        $stand['produksi'] ?? null,
                        $stand['ps'] ?? null,
                        $opDay['produksi_akhir'] ?? null,
                        $opDay['ps_akhir'] ?? null,
                    );
                }
            }
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Stand kWh Harian {$month}/{$year} disimpan untuk {$ulLabel}",
            $induk,
            unit: $induk->id,
        );

        return back()->with('success', 'Stand kWh harian berhasil disimpan.');
    }

    public function harianPdf(Request $request): HttpResponse
    {
        [, $induk, , $ulLabel, $month, $year] = $this->context($request, pdf: true);
        $sheets = UlReportScope::run($induk, fn (): array => $this->sheet->harian($induk, $month, $year));

        return $this->pdf($request, 'operasi.kwh.harian-pdf', [
            'sheets' => $sheets,
        ], $this->displayUnitForPdf($induk, $ulLabel), $month, $year, 'Stand_kWh_Harian', 'landscape');
    }

    public function transferPricing(Request $request): Response
    {
        [, $induk, $units, $ulLabel, $month, $year] = $this->context($request);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->transferPricing($induk, $month, $year));

        return Inertia::render('pengusahaan/operasi/kwh-tp/index', [
            ...$this->shared($induk, $ulLabel, $units, $month, $year),
            ...$data,
        ]);
    }

    public function transferPricingPdf(Request $request): HttpResponse
    {
        [, $induk, , $ulLabel, $month, $year] = $this->context($request, pdf: true);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->transferPricing($induk, $month, $year));

        return $this->pdf($request, 'operasi.kwh.tp-pdf', $data, $this->displayUnitForPdf($induk, $ulLabel), $month, $year, 'Stand_kWh_TP', 'landscape');
    }

    public function rekap(Request $request): Response
    {
        [, $induk, $units, $ulLabel, $month, $year] = $this->context($request);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->rekap($induk, $month, $year));

        return Inertia::render('pengusahaan/operasi/kwh-rekap/index', [
            ...$this->shared($induk, $ulLabel, $units, $month, $year),
            ...$data,
        ]);
    }

    public function rekapPdf(Request $request): HttpResponse
    {
        [, $induk, , $ulLabel, $month, $year] = $this->context($request, pdf: true);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->rekap($induk, $month, $year));

        return $this->pdf($request, 'operasi.kwh.rekap-pdf', $data, $this->displayUnitForPdf($induk, $ulLabel), $month, $year, 'kWh_Rekap', 'landscape');
    }

    public function sfc(Request $request, string $jenis): Response
    {
        $config = self::SFC[$jenis] ?? abort(404);
        [, $induk, $units, $ulLabel, $month, $year] = $this->context($request);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->sfc($induk, $month, $year, $config['basis']));

        return Inertia::render("pengusahaan/operasi/{$jenis}/index", [
            ...$this->shared($induk, $ulLabel, $units, $month, $year),
            ...$data,
        ]);
    }

    public function sfcPdf(Request $request, string $jenis): HttpResponse
    {
        $config = self::SFC[$jenis] ?? abort(404);
        [, $induk, , $ulLabel, $month, $year] = $this->context($request, pdf: true);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->sfc($induk, $month, $year, $config['basis']));

        return $this->pdf($request, 'operasi.kwh.sfc-pdf', [
            ...$config,
            ...$data,
        ], $this->displayUnitForPdf($induk, $ulLabel), $month, $year, $config['file'], 'portrait');
    }

    public function energi(Request $request, string $jenis): Response
    {
        $config = self::ENERGI[$jenis] ?? abort(404);
        [, $induk, $units, $ulLabel, $month, $year] = $this->context($request);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->energi($induk, $month, $year, $config['field']));

        return Inertia::render("pengusahaan/operasi/energi-{$jenis}/index", [
            ...$this->shared($induk, $ulLabel, $units, $month, $year),
            'title' => $config['title'],
            ...$data,
        ]);
    }

    public function energiPdf(Request $request, string $jenis): HttpResponse
    {
        $config = self::ENERGI[$jenis] ?? abort(404);
        [, $induk, , $ulLabel, $month, $year] = $this->context($request, pdf: true);
        $data = UlReportScope::run($induk, fn (): array => $this->sheet->energi($induk, $month, $year, $config['field']));

        return $this->pdf($request, 'operasi.kwh.energi-pdf', [
            'heading' => $config['heading'],
            ...$data,
        ], $this->displayUnitForPdf($induk, $ulLabel), $month, $year, str_replace(' ', '_', $config['title']), 'portrait');
    }

    /**
     * The user, the selected UL induk unit, UL display label, UL options for
     * the filter and the period.
     *
     * @return array{0: User, 1: Unit, 2: Collection<int, array{id: int, name: string, service_unit_id: int|null}>, 3: string, 4: int, 5: int}
     */
    private function context(Request $request, bool $pdf = false): array
    {
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        $now = Carbon::now();
        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = max(2020, min(2100, (int) ($request->integer('year') ?: $now->year)));

        [$induk, $units, $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: $pdf);

        return [$user, $induk, $pdf ? collect() : $units, $ulLabel, $month, $year];
    }

    /**
     * @param  Collection<int, array{id: int, name: string, service_unit_id: int|null}>  $units
     * @return array<string, mixed>
     */
    private function shared(Unit $induk, string $ulLabel, Collection $units, int $month, int $year): array
    {
        return [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'period_label' => Indonesian::monthName($month).' '.$year,
            'days_in_month' => Carbon::create($year, $month, 1)->daysInMonth,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function pdf(Request $request, string $view, array $data, Unit $unit, int $month, int $year, string $file, string $orientation): HttpResponse
    {
        $pdf = Pdf::loadView($view, [
            ...$data,
            'unit' => $unit,
            'period_label' => Indonesian::monthName($month).' '.$year,
            'days_in_month' => Carbon::create($year, $month, 1)->daysInMonth,
        ])->setPaper('a4', $orientation);

        $disposition = $request->boolean('download') ? 'download' : 'stream';

        return $pdf->{$disposition}("{$file}_{$unit->name}_{$month}_{$year}.pdf");
    }

    /**
     * Write the kWh stands of one machine on one day. Other readings of that
     * DailyEngineReport (BBM, air, …) are left as they are; an empty day with
     * no report is not created.
     */
    private function saveStand(
        int $unitId,
        User $user,
        int $machineId,
        Carbon $date,
        mixed $produksi,
        mixed $ps,
        ?float $opnameProduksi = null,
        ?float $opnamePs = null,
    ): void {
        $prodVal = blank($produksi) ? null : (float) $produksi;
        $psVal = blank($ps) ? null : (float) $ps;
        $sameProd = $this->sameStand($prodVal, $opnameProduksi);
        $samePs = $this->sameStand($psVal, $opnamePs);

        // whereDate: SQLite keeps date columns with a time part.
        $report = DailyEngineReport::query()->where('engine_id', $machineId)->whereDate('report_date', $date->toDateString())->first();

        if ($report !== null) {
            $nextProd = $report->kwh_produksi_stand_akhir === null && $sameProd ? null : $prodVal;
            $nextPs = $report->kwh_pakai_sendiri_stand_akhir === null && $samePs ? null : $psVal;

            $dirtyProd = ! $this->sameStand($report->kwh_produksi_stand_akhir === null ? null : (float) $report->kwh_produksi_stand_akhir, $nextProd);
            $dirtyPs = ! $this->sameStand($report->kwh_pakai_sendiri_stand_akhir === null ? null : (float) $report->kwh_pakai_sendiri_stand_akhir, $nextPs);

            if (! $dirtyProd && ! $dirtyPs) {
                return;
            }

            $report->fill([
                'kwh_produksi_stand_akhir' => $nextProd,
                'kwh_pakai_sendiri_stand_akhir' => $nextPs,
                'input_by' => $user->id,
            ])->save();

            return;
        }

        // Skip redundant rows that merely echo live Operator Opname values.
        if ($sameProd && $samePs) {
            return;
        }

        $values = [
            'kwh_produksi_stand_akhir' => $sameProd ? null : $prodVal,
            'kwh_pakai_sendiri_stand_akhir' => $samePs ? null : $psVal,
        ];

        if ($values['kwh_produksi_stand_akhir'] === null && $values['kwh_pakai_sendiri_stand_akhir'] === null) {
            return;
        }

        DailyEngineReport::query()->create([
            ...$values,
            'unit_id' => $unitId,
            'engine_id' => $machineId,
            'report_date' => $date->toDateString(),
            'input_by' => $user->id,
        ]);
    }

    private function sameStand(?float $a, ?float $b): bool
    {
        if ($a === null && $b === null) {
            return true;
        }

        if ($a === null || $b === null) {
            return false;
        }

        return abs($a - $b) < 0.0001;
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
}
