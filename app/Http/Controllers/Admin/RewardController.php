<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Services\Admin\EmployeeRewardRanking;
use App\Services\Operator\OperatorResume;
use App\Services\Operator\PresenceRecorder;
use App\Support\Indonesian;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super Admin — Reward & Ranking Pegawai: peringkat kinerja adil lintas
 * divisi/unit berdasarkan absensi tepat waktu, frekuensi input, kerajinan
 * mengisi logsheet, dan kepatuhan (paling sedikit tidak menginput).
 */
class RewardController extends Controller
{
    public function __construct(
        private readonly EmployeeRewardRanking $ranking,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeSuperAdmin($request);

        [$units, $selectedUnits, $unitParam, $scopeLabel, $month, $year, $now] = $this->resolveScope($request);
        $bagianParam = $this->resolveBagian($request);
        $cacheKey = $this->cacheKey($unitParam, $year, $month);

        if ($request->boolean('refresh')) {
            Cache::forget($cacheKey);
        }

        return Inertia::render('admin/reward/index', [
            'filters' => [
                'unit_id' => $unitParam,
                'month' => $month,
                'year' => $year,
                'bagian' => $bagianParam,
            ],
            'scope_label' => $scopeLabel,
            'period_label' => Indonesian::monthName($month).' '.$year,
            'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->values()->all(),
            'bagian_options' => collect(OperatorResume::BAGIAN)
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
            'years' => range($now->year - 1, $now->year + 1),
            'ranking' => Inertia::defer(
                fn (): array => Cache::remember(
                    $cacheKey,
                    now()->addMinutes(2),
                    fn (): array => $this->ranking->forUnits($selectedUnits, $month, $year, $now),
                ),
                'ranking',
            ),
        ]);
    }

    public function pdf(Request $request): HttpResponse
    {
        $this->authorizeSuperAdmin($request);

        [, $selectedUnits, $unitParam, $scopeLabel, $month, $year, $now] = $this->resolveScope($request);
        $bagian = $this->resolveBagian($request);
        $cacheKey = $this->cacheKey($unitParam, $year, $month);

        $data = Cache::remember(
            $cacheKey,
            now()->addMinutes(2),
            fn (): array => $this->ranking->forUnits($selectedUnits, $month, $year, $now),
        );

        $rows = $data['rows'];
        $bagianLabel = 'Semua Bagian';
        if ($bagian !== 'all') {
            $bagianLabel = OperatorResume::BAGIAN[$bagian] ?? $bagian;
            $rows = array_values(array_filter($rows, fn (array $r): bool => $r['bagian'] === $bagian));
            foreach ($rows as $index => &$row) {
                $row['rank'] = $index + 1;
            }
            unset($row);
        }

        $periodLabel = Indonesian::monthName($month).' '.$year;
        $pdf = Pdf::loadView('admin.reward.pdf', [
            'scope_label' => $scopeLabel,
            'bagian_label' => $bagianLabel,
            'period_label' => $periodLabel,
            'printed_at' => $now->day.' '.Indonesian::monthName($now->month).' '.$now->year.', '.$now->format('H:i').' WITA',
            'rows' => $rows,
            'summary' => EmployeeRewardRanking::summarize($rows),
            'highlights' => EmployeeRewardRanking::highlights($rows),
            'weights' => $data['weights'],
        ])->setPaper('a4', 'landscape');

        $slug = Str::slug($scopeLabel, '_');

        return $pdf->stream("Reward_Ranking_{$slug}_{$month}_{$year}.pdf");
    }

    /**
     * @return array{0: Collection<int, Unit>, 1: Collection<int, Unit>, 2: string, 3: string, 4: int, 5: int, 6: Carbon}
     */
    private function resolveScope(Request $request): array
    {
        $now = Carbon::now(PresenceRecorder::TIMEZONE);
        $units = Unit::query()
            ->visibleTo($request->user())
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'service_unit_id', 'is_active']);

        $rawUnit = trim((string) $request->query('unit_id', ''));
        if ($rawUnit === 'all') {
            $unitParam = 'all';
            $selectedUnits = $units;
            $scopeLabel = 'Semua Unit';
        } elseif ($rawUnit !== '' && ctype_digit($rawUnit)) {
            $match = $units->firstWhere('id', (int) $rawUnit);
            abort_if($match === null, 404);
            $unitParam = (string) $match->id;
            $selectedUnits = collect([$match]);
            $scopeLabel = $match->name;
        } elseif ($units->isNotEmpty()) {
            $first = $units->first();
            $unitParam = (string) $first->id;
            $selectedUnits = collect([$first]);
            $scopeLabel = $first->name;
        } else {
            $unitParam = 'all';
            $selectedUnits = collect();
            $scopeLabel = 'Semua Unit';
        }

        $month = max(1, min(12, (int) ($request->integer('month') ?: $now->month)));
        $year = max(2020, min(2100, (int) ($request->integer('year') ?: $now->year)));

        return [$units, $selectedUnits, $unitParam, $scopeLabel, $month, $year, $now];
    }

    private function resolveBagian(Request $request): string
    {
        $bagian = trim((string) $request->query('bagian', 'all'));

        return array_key_exists($bagian, OperatorResume::BAGIAN) ? $bagian : 'all';
    }

    private function cacheKey(string $unitParam, int $year, int $month): string
    {
        return "admin:reward:{$unitParam}:{$year}-{$month}";
    }

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);
    }
}
