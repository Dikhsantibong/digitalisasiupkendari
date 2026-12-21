<?php

namespace Tests\Feature\Operator;

use App\Models\Machine;
use App\Models\OperatorStartStop;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operator\EngineRunState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Import of the PLTD Wua-Wua Start Stop Engine 1–8 Desember 2026 from the
 * unit's rekap (user, 2026-12-21): data rows only, runs over several days split
 * into a start and a stop row, nothing duplicated or changed.
 */
class StartStopImportWuaWuaDesemberTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_21_105937_import_pltd_wua_wua_start_stop_desember_2026_tanggal_1_8.php';

    private Unit $unit;

    /** @var array<string, Machine> */
    private array $machines = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua']);
        foreach (['MAK #1', 'MAK #2', 'MAK #3', 'MAK #4', 'MAK #5'] as $name) {
            $this->machines[$name] = Machine::factory()->create(['unit_id' => $this->unit->id, 'name' => $name, 'is_active' => true]);
        }
    }

    public function test_it_adds_the_runs_of_1_to_8_december(): void
    {
        $this->migration()->up();

        $rows = OperatorStartStop::query()->where('unit_id', $this->unit->id)->get();
        $this->assertCount(23, $rows);
        $this->assertSame('2026-12-01', $rows->min(fn ($row) => $row->tanggal->toDateString()));
        $this->assertSame('2026-12-08', $rows->max(fn ($row) => $row->tanggal->toDateString()));
        $this->assertSame(0, $rows->where('engine_id', $this->machines['MAK #1']->id)->count());

        // Overnight run in one row: MAK #3 start 2 Des 15:57, stop 3 Des 05:02.
        $this->assertTrue($rows->contains(fn ($row) => $row->engine_id === $this->machines['MAK #3']->id && $row->tanggal->toDateString() === '2026-12-02' && $row->start_time === '15:57' && $row->stop_time === '05:02'));

        // A multi-day run: start row on its start date, stop row (gangguan) on its stop date.
        $mak2 = $rows->where('engine_id', $this->machines['MAK #2']->id);
        $this->assertTrue($mak2->contains(fn ($row) => $row->tanggal->toDateString() === '2026-12-03' && $row->start_time === '15:33' && $row->stop_time === null));
        $stop = $mak2->first(fn ($row) => $row->tanggal->toDateString() === '2026-12-05' && $row->stop_time === '12:09');
        $this->assertSame('gangguan', $stop->penyebab_stop);
        $this->assertSame('Patah baut injection pump cyl 4', $stop->keterangan);
        $this->assertSame(3, $rows->where('penyebab_stop', 'gangguan')->count());

        // Read back as a running / stopped machine.
        $state = new EngineRunState;
        $state->load([$this->machines['MAK #2']->id], '2026-12-01', '2026-12-08');
        $this->assertSame('start', $state->stateAt($this->machines['MAK #2']->id, '2026-12-02', '10:00'));
        $this->assertSame('stop', $state->stateAt($this->machines['MAK #2']->id, '2026-12-05', '14:00'));
        $this->assertSame('start', $state->stateAt($this->machines['MAK #2']->id, '2026-12-05', '16:00'));
    }

    public function test_existing_rows_stay_and_nothing_is_duplicated_or_removed_by_mistake(): void
    {
        $operator = User::factory()->create();
        $own = OperatorStartStop::factory()->create([
            'unit_id' => $this->unit->id, 'engine_id' => $this->machines['MAK #4']->id, 'tanggal' => '2026-12-01',
            'start_time' => '00:00', 'cbg_on' => null, 'cbg_off' => null, 'stop_time' => '05:00', 'penyebab_stop' => 'normal', 'keterangan' => 'diisi operator', 'input_by' => $operator->id,
        ]);
        $otherUnit = Unit::factory()->create(['code' => 'PLTD-POASIA']);
        $otherMachine = Machine::factory()->create(['unit_id' => $otherUnit->id, 'name' => 'MAK #2']);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(23, OperatorStartStop::query()->where('unit_id', $this->unit->id)->count());
        $this->assertSame('diisi operator', $own->fresh()->keterangan);
        $this->assertSame(0, OperatorStartStop::query()->where('engine_id', $otherMachine->id)->count());

        // Rolling back removes only the imported rows.
        $this->migration()->down();
        $this->assertSame([$own->id], OperatorStartStop::query()->pluck('id')->all());
    }

    public function test_nothing_happens_without_the_wua_wua_unit(): void
    {
        $this->unit->update(['code' => 'PLTD-LAIN']);

        $this->migration()->up();

        $this->assertSame(0, OperatorStartStop::query()->count());
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }
}
