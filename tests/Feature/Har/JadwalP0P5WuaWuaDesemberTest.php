<?php

namespace Tests\Feature\Har;

use App\Enums\MaintenanceScope;
use App\Enums\RoleName;
use App\Models\HarJadwalP0P5;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Jadwal P0 - P5 of PLTD Wua-Wua, December 2026, from the unit's sheet (user,
 * 2027-01-02): it replaces the month of that unit only, without the pelumas.
 */
class JadwalP0P5WuaWuaDesemberTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const MIGRATION = 'migrations/2027_01_02_151538_replace_pltd_wua_wua_jadwal_p0_p5_desember_2026.php';

    /** @var array<string, array{0: array<int, string>, 1: array<int, string>}> rencana and realisasi */
    private const SHEET = [
        'MAK #1' => [[7 => 'P1', 14 => 'P2', 21 => 'P3', 28 => 'P1'], []],
        'MAK #2' => [[8 => 'P2', 15 => 'P1', 22 => 'P2', 29 => 'P1'], [17 => 'P1']],
        'MAK #3' => [[2 => 'P2', 9 => 'P3', 16 => 'P1', 23 => 'P2', 30 => 'P1'], [2 => 'P2', 11 => 'P3']],
        'MAK #4' => [[1 => 'P1', 10 => 'P5', 17 => 'P1', 24 => 'P2', 31 => 'P1'], [1 => 'P1', 9 => 'P5', 14 => 'P1']],
        'MAK #5' => [[3 => 'P2', 11 => 'P1', 18 => 'P2', 25 => 'P1'], [3 => 'P2', 15 => 'P1']],
    ];

    private Unit $unit;

    /** @var array<string, Machine> */
    private array $machines = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua', 'is_active' => true]);
        foreach (array_keys(self::SHEET) as $name) {
            $this->machines[$name] = Machine::factory()->forUnit($this->unit)->create(['name' => $name, 'is_active' => true]);
        }
    }

    public function test_the_month_is_replaced_by_the_sheet(): void
    {
        $this->jadwal('MAK #1', 12, ['rencana' => ['5' => 'P4'], 'realisasi' => ['2' => 'P1'], 'durasi' => ['2' => '3'], 'operating_hours' => '18.250', 'keterangan' => 'Lama']);

        $this->migration()->up();

        foreach (self::SHEET as $name => [$rencana, $realisasi]) {
            $jadwal = HarJadwalP0P5::query()->where('machine_id', $this->machines[$name]->id)->sole();
            $this->assertEquals($rencana, $jadwal->rencana, $name);
            $this->assertEquals($realisasi, $jadwal->realisasi, $name);
            $this->assertSame([], $jadwal->durasi, $name);
            $this->assertSame('JADWAL MENGACU DENGAN PROGNOSA MESIN OPERASI 8 JAM', $jadwal->keterangan);

            // Rencana & Realisasi Pemeliharaan shows the same days.
            foreach (['rencana' => $rencana, 'realisasi' => $realisasi] as $plan => $days) {
                $this->assertEquals($days, $this->sheet($name, $plan)?->schedule_data ?? [], "{$name} {$plan}");
            }
        }

        // Not on the sheet: kept.
        $this->assertSame('18.250', HarJadwalP0P5::query()->where('machine_id', $this->machines['MAK #1']->id)->sole()->operating_hours);

        // The page opens with the new days.
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        $this->actingAs($user)->get(route('har.jadwal.p0-p5.index', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('rows', 5)
                ->where('rows.3.rencana', ['1' => 'P1', '10' => 'P5', '17' => 'P1', '24' => 'P2', '31' => 'P1'])
                ->where('rows.3.realisasi', ['1' => 'P1', '9' => 'P5', '14' => 'P1']));
    }

    public function test_the_old_rows_are_backed_up_and_nothing_else_changes(): void
    {
        $this->jadwal('MAK #4', 12, ['realisasi' => ['9' => 'P5', '20' => 'P2']]);
        $november = $this->jadwal('MAK #4', 11, ['rencana' => ['3' => 'P1']]);
        $other = Unit::factory()->create(['is_active' => true]);
        $elsewhere = HarJadwalP0P5::query()->create([
            'unit_id' => $other->id, 'machine_id' => Machine::factory()->forUnit($other)->create(['name' => 'MAK #4'])->id,
            'year' => 2026, 'month' => 12, 'rencana' => ['6' => 'P1'],
        ]);
        $pelumas = MaintenanceSchedule::query()->create([
            'unit_id' => $this->unit->id, 'engine_id' => $this->machines['MAK #4']->id, 'year' => 2026, 'month' => 12,
            'scope' => MaintenanceScope::Pelumas->value, 'plan_type' => 'rencana', 'schedule_data' => ['7' => 'v'],
        ]);

        $this->migration()->up();

        $files = Storage::disk('local')->files('migration-backups');
        $this->assertCount(1, $files);
        $backup = json_decode((string) Storage::disk('local')->get($files[0]), true);
        $this->assertSame(['9' => 'P5', '20' => 'P2'], json_decode($backup['har_jadwal_p0_p5s'][0]['realisasi'], true));
        $this->assertSame(['9' => 'P5', '20' => 'P2'], json_decode(collect($backup['maintenance_schedules'])->firstWhere('plan_type', 'realisasi')['schedule_data'], true));

        $this->assertEquals(['3' => 'P1'], $november->fresh()->rencana);
        $this->assertEquals(['6' => 'P1'], $elsewhere->fresh()->rencana);
        $this->assertEquals(['7' => 'v'], $pelumas->fresh()->schedule_data);
        $this->assertSame(1, MaintenanceSchedule::query()->where('scope', MaintenanceScope::Pelumas->value)->count());
    }

    public function test_it_does_nothing_without_the_unit(): void
    {
        $this->unit->update(['code' => 'PLTD-LAIN']);

        $this->migration()->up();

        $this->assertSame(0, HarJadwalP0P5::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** @param array<string, mixed> $values */
    private function jadwal(string $machine, int $month, array $values): HarJadwalP0P5
    {
        return HarJadwalP0P5::query()->create([
            'unit_id' => $this->unit->id, 'machine_id' => $this->machines[$machine]->id, 'year' => 2026, 'month' => $month, ...$values,
        ]);
    }

    private function sheet(string $machine, string $plan): ?MaintenanceSchedule
    {
        return MaintenanceSchedule::query()->where('engine_id', $this->machines[$machine]->id)
            ->where('scope', MaintenanceScope::Har->value)->where('plan_type', $plan)->where('month', 12)->first();
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }
}
