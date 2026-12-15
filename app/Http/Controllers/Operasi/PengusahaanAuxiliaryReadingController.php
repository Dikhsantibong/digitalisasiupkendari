<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operasi\AuxiliaryReadingStoreRequest;
use App\Models\AuxiliarySource;
use App\Models\DailyAuxiliaryReading;
use App\Services\ActivityLogger;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akses 2 — Operasi (TL & Staf Operasi; operators through their
 * operasi.lapangan.* page permission). Page: pengusahaan/operasi/auxiliary-readings/index.
 *
 * Daily auxiliary-source readings (modul OPERASI, menu Input): rows are days,
 * each source contributes a kWh and a BBM closing stand.
 */
class PengusahaanAuxiliaryReadingController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiPengusahaanView, PermissionName::OperasiLapanganAuxiliary), 403);

        [$induk, $units] = $this->resolveOperasiUl($request, $user);

        $sources = UlReportScope::run($induk, fn () => AuxiliarySource::query()
            ->where('unit_id', $induk->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']));

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $year = (int) ($request->integer('year') ?: $now->year);
        $totalDays = (int) Carbon::create($year, $month, 1)->daysInMonth;

        $stored = DailyAuxiliaryReading::query()
            ->whereIn('auxiliary_source_id', $sources->pluck('id'))
            ->whereYear('report_date', $year)
            ->whereMonth('report_date', $month)
            ->get()
            ->groupBy('auxiliary_source_id');

        $rows = [];
        foreach (range(1, $totalDays) as $day) {
            $row = ['day' => $day, 'report_date' => Carbon::create($year, $month, $day)->toDateString()];
            foreach ($sources as $source) {
                $reading = ($stored[$source->id] ?? collect())
                    ->first(fn (DailyAuxiliaryReading $r): bool => (int) $r->report_date->day === $day);
                $row['kwh_'.$source->id] = $reading?->stand_kwh_akhir;
                $row['bbm_'.$source->id] = $reading?->stand_bbm_akhir;
            }
            $rows[] = $row;
        }

        return Inertia::render('pengusahaan/operasi/auxiliary-readings/index', [
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'sources' => $sources->all(),
            'rows' => $rows,
            'options' => ['units' => $units->all(), 'years' => range($year - 2, $year + 1)],
            'can_write' => $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiLapanganAuxiliary),
        ]);
    }

    public function store(AuxiliaryReadingStoreRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiLapanganAuxiliary), 403);

        [$induk, , $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user, requireParam: true);

        $month = $request->integer('month');
        $year = $request->integer('year');
        $sourceUnits = AuxiliarySource::query()->whereIn('unit_id', $ulUnitIds)->pluck('unit_id', 'id');

        $nullable = fn ($value) => ($value ?? '') === '' ? null : $value;

        DB::transaction(function () use ($request, $induk, $sourceUnits, $year, $month, $user, $nullable): void {
            foreach ($request->array('readings') as $reading) {
                $sourceId = (int) $reading['auxiliary_source_id'];
                if (! $sourceUnits->has($sourceId)) {
                    continue;
                }

                $date = Carbon::create($year, $month, (int) $reading['day'])->toDateString();

                DailyAuxiliaryReading::query()->updateOrCreate(
                    ['auxiliary_source_id' => $sourceId, 'report_date' => $date],
                    [
                        'unit_id' => (int) $sourceUnits->get($sourceId, $induk->id),
                        'stand_kwh_akhir' => $nullable($reading['stand_kwh_akhir'] ?? null),
                        'stand_bbm_akhir' => $nullable($reading['stand_bbm_akhir'] ?? null),
                        'input_by' => $user->id,
                    ],
                );
            }
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan pembacaan pasokan cadangan {$ulLabel} periode {$month}/{$year}",
            $induk,
            unit: $induk->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pembacaan pasokan cadangan disimpan.']);

        return back();
    }
}
