<?php

namespace App\Http\Controllers\Operasi;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\AuthorizesFieldInput;
use App\Http\Controllers\Concerns\ResolvesOperasiUl;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operasi\FeederReadingStoreRequest;
use App\Models\DailyFeederReading;
use App\Models\Feeder;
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
 * operasi.lapangan.* page permission). Page: pengusahaan/operasi/feeder-readings/index.
 *
 * Daily feeder meter readings (modul OPERASI, menu Input): rows are calendar
 * days, columns are the unit's feeders. Only the closing stand is typed.
 */
class PengusahaanFeederReadingController extends Controller
{
    use AuthorizesFieldInput;
    use ResolvesOperasiUl;

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiPengusahaanView, PermissionName::OperasiLapanganFeeder), 403);

        [$induk, $units] = $this->resolveOperasiUl($request, $user);

        $feeders = UlReportScope::run($induk, fn () => Feeder::query()
            ->where('unit_id', $induk->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name']));

        $now = Carbon::now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $year = (int) ($request->integer('year') ?: $now->year);
        $totalDays = (int) Carbon::create($year, $month, 1)->daysInMonth;

        $stored = DailyFeederReading::query()
            ->whereIn('feeder_id', $feeders->pluck('id'))
            ->whereYear('report_date', $year)
            ->whereMonth('report_date', $month)
            ->get()
            ->groupBy('feeder_id');

        $rows = [];
        foreach (range(1, $totalDays) as $day) {
            $row = ['day' => $day, 'report_date' => Carbon::create($year, $month, $day)->toDateString()];
            foreach ($feeders as $feeder) {
                $reading = ($stored[$feeder->id] ?? collect())
                    ->first(fn (DailyFeederReading $r): bool => (int) $r->report_date->day === $day);
                $row['feeder_'.$feeder->id] = $reading?->stand_akhir;
            }
            $rows[] = $row;
        }

        return Inertia::render('pengusahaan/operasi/feeder-readings/index', [
            'filters' => ['unit_id' => $induk->id, 'month' => $month, 'year' => $year],
            'feeders' => $feeders->all(),
            'rows' => $rows,
            'options' => ['units' => $units->all(), 'years' => range($year - 2, $year + 1)],
            'can_write' => $this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiLapanganFeeder),
        ]);
    }

    public function store(FeederReadingStoreRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowsFieldInput($user, PermissionName::OperasiPengusahaanWrite, PermissionName::OperasiLapanganFeeder), 403);

        [$induk, , $ulLabel, $ulUnitIds] = $this->resolveOperasiUl($request, $user, requireParam: true);

        $month = $request->integer('month');
        $year = $request->integer('year');
        $feederUnits = Feeder::query()->whereIn('unit_id', $ulUnitIds)->pluck('unit_id', 'id');

        DB::transaction(function () use ($request, $induk, $feederUnits, $year, $month, $user): void {
            foreach ($request->array('readings') as $reading) {
                $feederId = (int) $reading['feeder_id'];
                if (! $feederUnits->has($feederId)) {
                    continue;
                }

                $date = Carbon::create($year, $month, (int) $reading['day'])->toDateString();

                DailyFeederReading::query()->updateOrCreate(
                    ['feeder_id' => $feederId, 'report_date' => $date],
                    [
                        'unit_id' => (int) $feederUnits->get($feederId, $induk->id),
                        'stand_akhir' => ($reading['stand_akhir'] ?? '') === '' ? null : $reading['stand_akhir'],
                        'input_by' => $user->id,
                    ],
                );
            }
        });

        $this->activityLogger->log(
            ActivityEvent::Updated,
            "Menyimpan pembacaan feeder {$ulLabel} periode {$month}/{$year}",
            $induk,
            unit: $induk->id,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pembacaan feeder disimpan.']);

        return back();
    }
}
