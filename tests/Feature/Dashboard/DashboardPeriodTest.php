<?php

namespace Tests\Feature\Dashboard;

use App\Enums\ActivityEvent;
use App\Enums\OpnameJenis;
use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\K3PengusahaanTimeFrame;
use App\Models\Machine;
use App\Models\OperatorOpname;
use App\Models\ReportPeriod;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Dashboard\K3Dashboard;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The dashboard per month and per year (user, 2027-01-02: "saya ingin ada
 * filter pertahun dan perbulan").
 */
class DashboardPeriodTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    /** What the page last showed in {@see self::shown()}. */
    private mixed $shown = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        Carbon::setTestNow('2026-09-10 08:00:00');
        $this->unit = Unit::factory()->create(['name' => 'PLTD Uji', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, int|string>  $query
     * @return array<string, mixed>
     */
    private function module(User $user, string $module, array $query): array
    {
        $this->actingAs($user)->get(route('dashboard', $query))->assertOk()
            ->assertInertia(fn ($page) => $page->loadDeferredProps($module, fn ($reload) => $reload->where($module, $this->shown(...))));

        return $this->shown->toArray();
    }

    private function shown(mixed $value): bool
    {
        $this->shown = $value;

        return true;
    }

    /**
     * @param  array<string, int|string>  $query
     * @param  array<string, mixed>  $period
     */
    #[DataProvider('periods')]
    public function test_the_period_follows_the_filter(array $query, string $label, string $compare, array $period): void
    {
        $this->actingAs($this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit))
            ->get(route('dashboard', $query))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('periodLabel', $label)
                ->where('period.compare', $compare)
                ->where('period.month', $period[0])
                ->where('period.year', $period[1])
                ->where('period.yearly', $period[2])
                ->where('period.closed', $period[3])
                ->where('period.years', [2026, 2025, 2024, 2023])
                ->where('period.current', ['month' => 9, 'year' => 2026])
                ->has('period.months', 12));
    }

    /**
     * @return array<string, array{0: array<string, int|string>, 1: string, 2: string, 3: array{0: int, 1: int, 2: bool, 3: bool}}>
     */
    public static function periods(): array
    {
        $running = ['September 2026', 'vs bulan lalu', [9, 2026, false, false]];

        return [
            'no filter: the running month' => [[], ...$running],
            'the running month picked' => [['month' => 9, 'year' => 2026], ...$running],
            'a month still to come' => [['month' => 12, 'year' => 2026], ...$running],
            'no month and no year' => [['month' => 'abc', 'year' => 1999], ...$running],
            'a past month' => [['month' => 8, 'year' => 2026], 'Agustus 2026', 'vs Jul 2026', [8, 2026, false, true]],
            'January, against December' => [['month' => 1, 'year' => 2026], 'Januari 2026', 'vs Des 2025', [1, 2026, false, true]],
            'the running year, against the same months' => [['periode' => 'tahun'], 'Tahun 2026', 'vs Jan–Sep 2025', [9, 2026, true, false]],
            'a past year whole' => [['periode' => 'tahun', 'year' => 2025], 'Tahun 2025', 'vs 2024', [12, 2025, true, true]],
            'a year still to come' => [['periode' => 'tahun', 'year' => 2030], 'Tahun 2026', 'vs Jan–Sep 2025', [9, 2026, true, false]],
        ];
    }

    public function test_the_work_orders_are_counted_per_month_and_per_year(): void
    {
        foreach ([[2025, 3, 1], [2025, 11, 5], [2026, 7, 1], [2026, 8, 3], [2026, 9, 2]] as [$year, $month, $count]) {
            $report = ReportPeriod::factory()->forUnit($this->unit)->create(['month' => $month, 'year' => $year]);
            WorkOrder::factory()->count($count)->forUnit($this->unit)->create(['report_period_id' => $report->id]);
        }
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        $wo = fn (array $query): array => $this->module($user, 'har', $query)['kpis'][0];

        $month = $wo(['month' => 8, 'year' => 2026]);
        $this->assertSame([3, 1], [$month['value'], $month['previous']]);
        $this->assertEquals([0, 0, 0, 0, 1, 3], $month['spark'], 'the six months up to the picked one');

        // November 2025 is no month of the running year yet: not compared with.
        $running = $wo(['periode' => 'tahun']);
        $this->assertSame([6, 1], [$running['value'], $running['previous']]);
        $this->assertEquals([0, 0, 0, 0, 0, 0, 1, 3, 2], $running['spark']);

        $past = $wo(['periode' => 'tahun', 'year' => 2025]);
        $this->assertSame([6, 0], [$past['value'], $past['previous']]);
        $this->assertCount(12, $past['spark']);
        $this->assertNull($past['delta'], 'nothing in 2024 to compare with');
    }

    public function test_the_energy_of_a_year_is_drawn_per_month(): void
    {
        $machine = Machine::factory()->forUnit($this->unit)->create(['name' => 'MESIN #1', 'is_active' => true, 'capacity_kw' => 2500, 'kwh_faktor_kali_produksi' => 1, 'kwh_faktor_kali_ps' => 1]);
        $stand = 5000;
        foreach (['2025-07-05' => 1000, '2026-08-01' => 1000, '2026-08-02' => 3000, '2026-09-01' => 2000] as $tanggal => $kwh) {
            OperatorOpname::query()->create(['unit_id' => $this->unit->id, 'jenis' => OpnameJenis::Kwh, 'tanggal' => $tanggal, 'data' => ['produksi' => ["m{$machine->id}" => ['awal' => $stand, 'akhir' => $stand + $kwh]]]]);
            $stand += $kwh;
        }
        $user = $this->userWithRole(RoleName::SuperAdmin);

        $year = $this->module($user, 'operasi', ['periode' => 'tahun']);
        $this->assertEquals([6, 1], [$year['kpis'][0]['value'], $year['kpis'][0]['previous']]);
        $this->assertSame(['Jan 26', 'Feb 26', 'Mar 26', 'Apr 26', 'Mei 26', 'Jun 26', 'Jul 26', 'Agu 26', 'Sep 26'], $year['daily']['labels']);
        $this->assertEquals([0, 0, 0, 0, 0, 0, 0, 4, 2], $year['daily']['series'][0]['values']);
        $this->assertSame('September 2026', $year['completeness_label']);

        // August, without what was filled in for September.
        $august = $this->module($user, 'operasi', ['month' => 8, 'year' => 2026]);
        $this->assertEquals([4, 0], [$august['kpis'][0]['value'], $august['kpis'][0]['previous']]);
        $this->assertCount(31, $august['daily']['labels']);
        $this->assertEquals([1, 3, 0], array_slice($august['daily']['series'][0]['values'], 0, 3));
        $this->assertSame('Agustus 2026', $august['completeness_label']);
    }

    public function test_the_k3_curve_of_a_year_runs_per_month(): void
    {
        foreach ([8 => [[1, 2], [1]], 9 => [[3], [3]], 11 => [[4, 5], []]] as $month => [$rencana, $realisasi]) {
            K3PengusahaanTimeFrame::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => $month, 'rencana' => $rencana, 'realisasi' => $realisasi]);
        }
        $k3 = app(K3Dashboard::class)->build(new Collection([$this->unit]), DashboardPeriod::year(2026, Carbon::now()));

        $this->assertSame('Des', $k3['s_curve']['labels'][11]);
        $this->assertSame($k3['s_curve']['labels'], $k3['compliance']['columns']);
        $points = collect($k3['s_curve']['points'])->keyBy('day');
        $this->assertSame([2, 1], [$points[8]['plan'], $points[8]['real']]);
        $this->assertSame([3, 2], [$points[9]['plan'], $points[9]['real']]);
        $this->assertSame([5, null], [$points[12]['plan'], $points[12]['real']], 'the months to come have a plan, no realisasi');
    }

    public function test_the_activity_is_that_of_the_picked_period(): void
    {
        $actor = $this->userWithRole(RoleName::Operator, $this->unit);
        // 31 July 17:00 UTC is 1 August at the plants.
        foreach (['Juli' => '2026-07-31 15:59:00', 'Agustus awal' => '2026-07-31 17:00:00', 'Agustus akhir' => '2026-08-31 15:00:00', 'September' => '2026-09-02 01:00:00'] as $name => $at) {
            ActivityLog::query()->forceCreate(['user_id' => $actor->id, 'event' => ActivityEvent::Created, 'description' => $name, 'unit_id' => $this->unit->id, 'created_at' => $at]);
        }
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $shown = function (array $query) use ($admin): array {
            $this->actingAs($admin)->get(route('dashboard', $query))->assertInertia(fn ($page) => $page->where('recentActivity', $this->shown(...)));

            return collect($this->shown)->pluck('description')->intersect(['Juli', 'Agustus awal', 'Agustus akhir', 'September'])->values()->all();
        };

        $this->assertSame(['Agustus akhir', 'Agustus awal'], $shown(['month' => 8, 'year' => 2026]));
        $this->assertSame([], $shown(['periode' => 'tahun', 'year' => 2025]));
        $this->assertCount(4, $shown([]), 'the running month shows the latest activity, as before');
    }
}
