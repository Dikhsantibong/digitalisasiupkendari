<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\EmployeePosition;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\OperasiStandMeter;
use App\Models\Unit;
use App\Services\ActivityLogger;
use App\Services\Operasi\StandMeterSheet;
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

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly StandMeterSheet $standMeterSheet,
    ) {}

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

        $data = $this->standMeterSheet->build($induk, $fuelName, $month, $year, $ulUnitIds, $availableFuels, $machines);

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
            'machine_parameters' => $data['machine_parameters'],
            'readings' => $data['readings'],
            'totals' => $data['totals'],
            'catatan' => $data['catatan'],
            'has_saved' => $data['has_saved'],
            'synced_from_source' => $data['synced_from_source'],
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
        $requested = strtoupper($request->string('fuel', 'HSD')->trim()->value());
        $fuelName = in_array($requested, $codes, true) || $codes === [] ? $requested : $codes[0];

        $data = $this->standMeterSheet->build($induk, $fuelName, $month, $year, $ulUnitIds, $availableFuels, $machines);

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $periodLabel = ($monthNames[$month] ?? $month).' '.$year;

        $pdfUnit = $this->displayUnitForPdf($induk, $ulLabel);

        $pdf = Pdf::loadView('operasi.stand-meter.pdf', [
            'unit' => $pdfUnit,
            'month' => $month,
            'year' => $year,
            'period_label' => $periodLabel,
            'fuel_name' => $fuelName,
            'machine_parameters' => $data['machine_parameters'],
            'readings' => $data['readings'],
            'totals' => $data['totals'],
            'catatan' => $data['catatan'],
            'tl_jabatan' => app(ReportSignatories::class)->positionLabel($induk, EmployeePosition::TeamLeaderOperasi),
        ])->setPaper('a4', 'landscape');

        $filename = "Stand_Flow_Meter_{$fuelName}_{$pdfUnit->name}_{$month}_{$year}.pdf";

        return $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);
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
