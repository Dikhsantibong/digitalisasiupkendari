<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\EmployeePosition;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\CalibrationFactor;
use App\Models\DailyEngineReport;
use App\Models\Machine;
use App\Models\OperasiStandMeter;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Operasi\UnitFuelTypes;
use App\Services\Reports\ReportSignatories;
use App\Services\Reports\UlReportScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PengusahaanStandMeterController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless(
            $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanView) ||
            $user->hasPermissionTo(PermissionName::OperasiLaporanView),
            403
        );

        [$induk, $units, $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user);

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $month = max(1, min(12, $month));
        $year = (int) ($request->integer('year') ?: $now->year);
        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;

        // Jenis BBM of the UL, from its units' masters (Tangki BBM & BBM mesin).
        ['available_fuels' => $availableFuels, 'machines' => $machines] = UlReportScope::run(
            $induk,
            fn (): array => [
                'available_fuels' => $this->unitFuels($induk),
                'machines' => Machine::query()
                    ->where('unit_id', $induk->id)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'unit_id', 'name']),
            ],
        );

        $codes = array_column($availableFuels, 'code');
        $requested = strtoupper($request->string('fuel')->trim()->value());
        $fuelName = in_array($requested, $codes, true) ? $requested : ($codes[0] ?? 'HSD');

        $record = $this->mergedStandMeter($induk, $fuelName, $month, $year, $ulUnitIds, $daysInMonth);

        if ($record !== null) {
            $machineParameters = $record['machine_parameters'];
            $readings = $record['readings'];
            $totals = $record['totals'];
            $catatan = $record['catatan'];
            $hasSaved = true;
        } else {
            // Compute initial defaults
            $startOfMonth = Carbon::create($year, $month, 1)->toDateString();
            $endOfMonth = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
            $standCol = str_contains($fuelName, 'MFO') ? 'flowmeter_mfo_stand_akhir' : 'flowmeter_hsd_stand_akhir';

            $machineParameters = [];
            foreach ($machines as $mach) {
                $prevStand = DailyEngineReport::query()
                    ->where('engine_id', $mach->id)
                    ->where('report_date', '<', $startOfMonth)
                    ->whereNotNull($standCol)
                    ->orderByDesc('report_date')
                    ->value($standCol);

                $prevClosing = (float) ($prevStand ?? 0.0);

                $calFactor = CalibrationFactor::query()
                    ->where('unit_id', $mach->unit_id)
                    ->where(function ($q) use ($mach) {
                        $q->where('engine_id', $mach->id)->orWhereNull('engine_id');
                    })
                    ->where('effective_date', '<=', $endOfMonth)
                    ->orderByRaw('engine_id IS NULL')
                    ->orderByDesc('effective_date')
                    ->value('value');

                $machineParameters[] = [
                    'id' => $mach->id,
                    'name' => $mach->name,
                    'stand_awal_bln_lalu' => round($prevClosing, 2),
                    'faktor_koreksi' => $calFactor !== null ? round((float) $calFactor, 7) : 1.0,
                    'faktor_kali' => 1.0,
                ];
            }

            // Generate rows 1..daysInMonth
            $readings = [];
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $dayMachs = [];
                foreach ($machines as $mach) {
                    $dayMachs[$mach->id] = [
                        'machine_id' => $mach->id,
                        'awal' => $d === 1 ? (float) ($machineParameters[array_search($mach->id, array_column($machineParameters, 'id'))]['stand_awal_bln_lalu'] ?? 0) : 0,
                        'akhir' => 0,
                        'pemakaian' => 0,
                    ];
                }
                $readings[] = [
                    'tgl' => $d,
                    'machines' => $dayMachs,
                    'adm' => 0,
                    'real' => 0,
                    'selisih' => 0,
                ];
            }

            $machTotals = [];
            foreach ($machines as $mach) {
                $machTotals[$mach->id] = ['awal' => 0, 'akhir' => 0, 'pemakaian' => 0];
            }
            $totals = [
                'machines' => $machTotals,
                'adm' => 0,
                'real' => 0,
                'selisih' => 0,
            ];
            $catatan = '';
            $hasSaved = false;
        }

        return Inertia::render('pengusahaan/operasi/stand-meter/index', [
            'unit' => $this->ulUnitPayload($induk, $ulLabel),
            'units' => $units,
            'filters' => [
                'unit_id' => $induk->id,
                'month' => $month,
                'year' => $year,
                'fuel' => $fuelName,
            ],
            'fuel_name' => $fuelName,
            'available_fuels' => $availableFuels,
            'machine_parameters' => $machineParameters,
            'readings' => $readings,
            'totals' => $totals,
            'catatan' => $catatan,
            'has_saved' => $hasSaved,
            'can_manage' => $codes !== [] && $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite),
            'can_manage_master' => $user->hasPermissionTo(PermissionName::OperasiMasterManage),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'min:2020'],
            'fuel_name' => ['required', 'string', 'max:50'],
            'machine_parameters' => ['nullable', 'array'],
            'readings' => ['nullable', 'array'],
            'totals' => ['nullable', 'array'],
            'catatan' => ['nullable', 'string'],
        ]);

        [$induk, , $ulLabel] = $this->resolveOperasiUl($request, $user, requireParam: true);
        $fuels = UlReportScope::run($induk, fn (): array => $this->unitFuels($induk));

        $request->validate([
            'fuel_name' => [Rule::in(array_column($fuels, 'code'))],
        ], [
            'fuel_name.in' => 'Jenis BBM tidak terdaftar di Data Master unit ini.',
        ]);

        $fuelName = strtoupper($validated['fuel_name']);
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $otherIds = $this->otherUlUnitIds($induk);

        $record = DB::transaction(function () use ($induk, $otherIds, $fuelName, $month, $year, $validated, $user): OperasiStandMeter {
            $record = OperasiStandMeter::updateOrCreate(
                [
                    'unit_id' => $induk->id,
                    'fuel_name' => $fuelName,
                    'month' => $month,
                    'year' => $year,
                ],
                [
                    'machine_parameters' => $validated['machine_parameters'] ?? [],
                    'readings' => $validated['readings'] ?? [],
                    'totals' => $validated['totals'] ?? [],
                    'catatan' => $validated['catatan'] ?? null,
                    'input_by' => $user->id,
                ]
            );

            if ($otherIds !== []) {
                OperasiStandMeter::query()
                    ->whereIn('unit_id', $otherIds)
                    ->where('fuel_name', $fuelName)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->delete();
            }

            return $record;
        });

        $this->activityLogger->log(
            $record->wasRecentlyCreated ? ActivityEvent::Created : ActivityEvent::Updated,
            "Stand Flow Meter BBM {$record->fuel_name} periode {$record->month}/{$record->year} disimpan untuk {$ulLabel}",
            $record,
            unit: $induk->id,
        );

        return back()->with('success', "Stand Flow Meter BBM {$record->fuel_name} berhasil disimpan.");
    }

    public function pdf(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless(
            $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanView) ||
            $user->hasPermissionTo(PermissionName::OperasiLaporanView),
            403
        );

        [$induk, , $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user, requireParam: true);

        $month = max(1, min(12, (int) $request->integer('month', Carbon::now()->month)));
        $year = (int) $request->integer('year', Carbon::now()->year);
        $fuelName = strtoupper($request->string('fuel', 'HSD')->trim()->value());
        $daysInMonth = (int) Carbon::create($year, $month, 1)->daysInMonth;

        $record = $this->mergedStandMeter($induk, $fuelName, $month, $year, $ulUnitIds, $daysInMonth);

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $periodLabel = ($monthNames[$month] ?? $month).' '.$year;

        $machineParameters = $record['machine_parameters'] ?? [];
        $readings = $record['readings'] ?? [];
        $totals = $record['totals'] ?? [];
        $catatan = $record['catatan'] ?? '';
        $pdfUnit = $this->displayUnitForPdf($induk, $ulLabel);

        $pdf = Pdf::loadView('operasi.stand-meter.pdf', [
            'unit' => $pdfUnit,
            'month' => $month,
            'year' => $year,
            'period_label' => $periodLabel,
            'fuel_name' => $fuelName,
            'machine_parameters' => $machineParameters,
            'readings' => $readings,
            'totals' => $totals,
            'catatan' => $catatan,
            'tl_jabatan' => app(ReportSignatories::class)->positionLabel($induk, EmployeePosition::TeamLeaderOperasi),
        ])->setPaper('a4', 'landscape');

        $filename = "Stand_Flow_Meter_{$fuelName}_{$pdfUnit->name}_{$month}_{$year}.pdf";

        return $pdf->download($filename);
    }

    /**
     * Load saved Stand Flow Meter data for the UL. If multiple legacy per-unit
     * records exist before the UL merge, combine them day-by-day (by `tgl`) and
     * machine-by-machine rather than concatenating day lists.
     *
     * @param  list<int>  $ulUnitIds
     * @return array{machine_parameters: array<int, mixed>, readings: array<int, mixed>, totals: array<string, mixed>, catatan: string}|null
     */
    private function mergedStandMeter(Unit $induk, string $fuelName, int $month, int $year, array $ulUnitIds, int $daysInMonth): ?array
    {
        $records = OperasiStandMeter::query()
            ->whereIn('unit_id', $ulUnitIds)
            ->where('fuel_name', $fuelName)
            ->where('month', $month)
            ->where('year', $year)
            ->get();

        if ($records->isEmpty()) {
            return null;
        }

        if ($records->count() === 1) {
            $only = $records->first();

            return [
                'machine_parameters' => $only->machine_parameters ?? [],
                'readings' => $only->readings ?? [],
                'totals' => $only->totals ?? [],
                'catatan' => $only->catatan ?? '',
            ];
        }

        // Put sibling units first and the induk last so any induk value overrides overlapping keys cleanly.
        $ordered = $records->sortBy(fn (OperasiStandMeter $r): int => $r->unit_id === $induk->id ? 1 : 0)->values();

        $paramsById = [];
        $days = [];
        $catatan = '';

        foreach ($ordered as $record) {
            foreach ($record->machine_parameters ?? [] as $param) {
                if (isset($param['id'])) {
                    $paramsById[(int) $param['id']] = $param;
                }
            }

            foreach ($record->readings ?? [] as $row) {
                $day = (int) ($row['tgl'] ?? 0);
                if ($day < 1 || $day > $daysInMonth) {
                    continue;
                }

                $days[$day] ??= ['machines' => [], 'real' => 0.0];
                foreach ($row['machines'] ?? [] as $machineId => $cell) {
                    $mId = (int) ($cell['machine_id'] ?? $machineId);
                    $days[$day]['machines'][$mId] = $cell;
                }
                $days[$day]['real'] += (float) ($row['real'] ?? 0);
            }

            if ($catatan === '' && is_string($record->catatan) && trim($record->catatan) !== '') {
                $catatan = $record->catatan;
            }
        }

        $machineIds = array_keys($paramsById);
        $readings = [];
        $machTotals = [];
        foreach ($machineIds as $mId) {
            $machTotals[$mId] = ['awal' => 0.0, 'akhir' => 0.0, 'pemakaian' => 0.0];
        }
        $totalAdm = 0.0;
        $totalReal = 0.0;

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dayMachines = $days[$d]['machines'] ?? [];
            $adm = 0.0;
            foreach ($dayMachines as $mId => $cell) {
                $pemakaian = (float) ($cell['pemakaian'] ?? 0);
                $adm += $pemakaian;
                if (! isset($machTotals[$mId])) {
                    $machTotals[$mId] = ['awal' => 0.0, 'akhir' => 0.0, 'pemakaian' => 0.0];
                }
                $machTotals[$mId]['pemakaian'] = round($machTotals[$mId]['pemakaian'] + $pemakaian, 2);
                if ((float) ($cell['akhir'] ?? 0) > 0) {
                    $machTotals[$mId]['akhir'] = (float) $cell['akhir'];
                }
                if ($d === 1 && (float) ($cell['awal'] ?? 0) > 0) {
                    $machTotals[$mId]['awal'] = (float) $cell['awal'];
                }
            }

            $adm = round($adm, 2);
            $real = round((float) ($days[$d]['real'] ?? 0), 2);
            $totalAdm = round($totalAdm + $adm, 2);
            $totalReal = round($totalReal + $real, 2);

            $readings[] = [
                'tgl' => $d,
                'machines' => $dayMachines,
                'adm' => $adm,
                'real' => $real,
                'selisih' => round($real - $adm, 2),
            ];
        }

        return [
            'machine_parameters' => array_values($paramsById),
            'readings' => $readings,
            'totals' => [
                'machines' => $machTotals,
                'adm' => $totalAdm,
                'real' => $totalReal,
                'selisih' => round($totalReal - $totalAdm, 2),
            ],
            'catatan' => $catatan,
        ];
    }

    /**
     * The jenis BBM of the unit (see {@see UnitFuelTypes}).
     *
     * @return list<array{code: string, name: string}>
     */
    private function unitFuels(Unit $unit): array
    {
        return array_map(
            fn (array $fuel): array => ['code' => $fuel['code'], 'name' => $fuel['name']],
            app(UnitFuelTypes::class)->forUnit($unit),
        );
    }
}
