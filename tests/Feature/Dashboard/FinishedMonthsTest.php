<?php

namespace Tests\Feature\Dashboard;

use App\Enums\OpnameJenis;
use App\Enums\RoleName;
use App\Enums\TankFuelType;
use App\Models\FuelTank;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\LubricantType;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorOpname;
use App\Models\Unit;
use App\Services\Dashboard\FinishedMonths;
use Closure;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The dashboard of a year keeps the Operasi figures of the months that are
 * over, and never shows a kept figure after its inputs changed.
 */
class FinishedMonthsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $machine;

    private int $read = 0;

    private float $netto = 0.0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->travelTo(Carbon::parse('2026-09-10 08:00:00'));
        $this->unit = Unit::factory()->create(['name' => 'PLTD Uji', 'is_active' => true]);
        $this->machine = Machine::factory()->forUnit($this->unit)->create(['name' => 'MESIN #1', 'is_active' => true, 'capacity_kw' => 2500, 'kwh_faktor_kali_produksi' => 1, 'kwh_faktor_kali_ps' => 1]);
    }

    private function opname(string $tanggal, int $kwh): OperatorOpname
    {
        return OperatorOpname::query()->create(['unit_id' => $this->unit->id, 'jenis' => OpnameJenis::Kwh, 'tanggal' => $tanggal, 'data' => ['produksi' => ["m{$this->machine->id}" => ['awal' => 0, 'akhir' => $kwh]]]]);
    }

    /** One opening of the dashboard, in a request of its own; true when the month was read from the inputs. */
    private function opens(int $month = 7): bool
    {
        $before = $this->read;
        $months = new FinishedMonths;
        $months->remember('uji', $month, 2026, fn (): int => ++$this->read);
        $months->keep();

        return $this->read > $before;
    }

    public function test_a_month_that_is_over_is_read_once_until_its_inputs_change(): void
    {
        $july = $this->opname('2026-07-05', 1000);
        $this->travel(5)->seconds();

        $this->assertTrue($this->opens());
        $this->assertFalse($this->opens(), 'kept');

        // A later month does not touch it.
        $this->opname('2026-08-05', 1000);
        $this->travel(5)->seconds();
        $this->assertFalse($this->opens());

        foreach ([
            'its input is corrected' => fn () => $july->update(['data' => ['produksi' => ["m{$this->machine->id}" => ['awal' => 0, 'akhir' => 2000]]]]),
            'an input of an earlier month is added' => fn () => $this->opname('2026-06-30', 500),
            'an input is deleted' => fn () => OperatorOpname::query()->whereDate('tanggal', '2026-06-30')->delete(),
            'Data Master changes' => fn () => $this->machine->update(['kwh_faktor_kali_produksi' => 2]),
        ] as $case => $change) {
            $change();
            $this->travel(5)->seconds();
            $this->assertTrue($this->opens(), $case);
            $this->assertFalse($this->opens(), "{$case}: kept again");
        }
    }

    public function test_nothing_is_kept_of_the_running_month_or_right_after_a_save(): void
    {
        $this->opname('2026-07-05', 1000);
        $this->assertTrue($this->opens());
        $this->assertTrue($this->opens(), 'a next change in the same second would go unnoticed');

        $this->travel(5)->seconds();
        $this->assertTrue($this->opens(9));
        $this->assertTrue($this->opens(9), 'the running month is always read');
    }

    public function test_operasi_and_logistik_loaded_together_keep_each_others_figures(): void
    {
        $this->opname('2026-07-05', 1000);
        $this->travel(5)->seconds();
        [$operasi, $logistik] = [new FinishedMonths, new FinishedMonths];
        $operasi->remember('operasi', 7, 2026, fn (): int => 1);
        $logistik->remember('logistik', 7, 2026, fn (): int => 2);
        $operasi->keep();
        $logistik->keep();

        $next = new FinishedMonths;
        $this->assertSame([1, 2], [$next->remember('operasi', 7, 2026, fn (): int => 0), $next->remember('logistik', 7, 2026, fn (): int => 0)]);
    }

    public function test_the_year_shows_a_correction_of_a_past_month(): void
    {
        $july = $this->opname('2026-07-05', 1000);
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $netto = function () use ($admin): float {
            // A next request starts with a controller of its own.
            Route::getRoutes()->getByName('dashboard')->flushController();
            $this->actingAs($admin)->get(route('dashboard', ['periode' => 'tahun']))->assertOk()
                ->assertInertia(fn ($page) => $page->loadDeferredProps('operasi', fn ($reload) => $reload->where('operasi.kpis.0.value', function ($value): bool {
                    $this->netto = (float) $value;

                    return true;
                })));

            return $this->netto;
        };
        $this->travel(5)->seconds();

        $this->assertSame([1.0, 1.0], [$netto(), $netto()]);
        $july->update(['data' => ['produksi' => ["m{$this->machine->id}" => ['awal' => 0, 'akhir' => 7000]]]]);
        $this->travel(5)->seconds();
        $this->assertSame(7.0, $netto());
    }

    /** A new source of the figures must be listed, else its changes go unnoticed. */
    public function test_every_table_the_figures_are_read_from_is_watched(): void
    {
        FuelTank::factory()->forUnit($this->unit)->create(['fuel_type' => TankFuelType::Hsd, 'is_active' => true]);
        LubricantType::factory()->forUnit($this->unit)->create();
        foreach (OpnameJenis::cases() as $jenis) {
            OperatorOpname::query()->create(['unit_id' => $this->unit->id, 'jenis' => $jenis, 'tanggal' => '2026-07-05', 'data' => []]);
        }
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $months = new class extends FinishedMonths
        {
            public int $reading = 0;

            public function remember(string $key, int $month, int $year, Closure $read): mixed
            {
                return parent::remember($key, $month, $year, function () use ($read): mixed {
                    $this->reading++;

                    try {
                        return $read();
                    } finally {
                        $this->reading--;
                    }
                });
            }
        };
        $this->app->instance(FinishedMonths::class, $months);
        $tables = [];
        DB::listen(function ($query) use (&$tables, $months): void {
            if ($months->reading > 0 && preg_match_all('/(?:from|join) ["`]?(\w+)["`]?/i', $query->sql, $found)) {
                $tables = [...$tables, ...$found[1]];
            }
        });

        foreach (['operasi', 'logistik'] as $module) {
            $this->actingAs($admin)->get(route('dashboard', ['month' => 8, 'year' => 2026]))
                ->assertInertia(fn ($page) => $page->loadDeferredProps($module, fn ($reload) => $reload->has($module)));
        }

        $this->assertContains('operator_opnames', $tables);
        // The readings of a logsheet count through their logsheet, touched on every save.
        $watched = ['operator_logsheet_readings', ...array_keys(FinishedMonths::DATED), ...FinishedMonths::MONTHLY, ...FinishedMonths::MASTERS];
        $this->assertSame([], array_values(array_diff(array_unique($tables), $watched)));
    }

    public function test_a_logsheet_counts_as_changed_when_only_a_reading_changes(): void
    {
        $this->seed(LogsheetParameterSeeder::class);
        $this->travelTo(Carbon::parse('2026-08-10 01:05', 'Asia/Makassar'));
        $load = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->value('id');
        $sheet = ['unit_id' => $this->unit->id, 'engine_id' => $this->machine->id, 'log_date' => '2026-08-10'];
        $this->actingAs($this->userWithRole(RoleName::Operator, $this->unit));
        $changed = fn (): string => (string) OperatorLogsheet::query()->sole()->updated_at;

        $this->post(route('operator.logsheet.store'), [...$sheet, 'time_slot' => '01:00', 'values' => ['p_'.$load => '250']])->assertSessionHasNoErrors();
        $first = $changed();
        $this->travel(5)->minutes();
        $this->post(route('operator.logsheet.store'), [...$sheet, 'time_slot' => '01:00', 'values' => ['p_'.$load => '260']])->assertSessionHasNoErrors();
        $second = $changed();
        $this->travel(5)->minutes();
        $this->post(route('operator.logsheet.sheet'), [...$sheet, 'sheet' => ['01:00' => ['p_'.$load => '270']]])->assertSessionHasNoErrors();

        $this->assertGreaterThan($first, $second);
        $this->assertGreaterThan($second, $changed());
    }
}
