<?php

namespace Tests\Feature\Operator;

use App\Enums\LogsheetStatus;
use App\Enums\MachineStatus;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReading;
use App\Models\Unit;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Import of the PLTD Wua-Wua logsheet 1–8 Desember 2026 from the unit's Excel
 * (user, 2026-12-21): hours with data are OPS with their readings, hours
 * without data RSH; operator data and every other logsheet stay untouched.
 */
class LogsheetImportWuaWuaDesemberTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_21_105605_import_pltd_wua_wua_logsheet_desember_2026_tanggal_1_8.php';

    private Unit $unit;

    private LogsheetTemplate $mak;

    /** @var array<string, Machine> */
    private array $machines = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->seed(LogsheetParameterSeeder::class);
        Storage::fake('local');

        $this->mak = LogsheetTemplate::query()->where('code', 'mak-pltd-wua-wua')->sole();
        $this->unit = Unit::factory()->create(['code' => 'PLTD-WUAWUA', 'name' => 'PLTD Wua-Wua']);
        foreach (['MAK #1', 'MAK #2', 'MAK #3', 'MAK #4', 'MAK #5'] as $name) {
            $this->machines[$name] = Machine::factory()->create(['unit_id' => $this->unit->id, 'name' => $name, 'is_active' => true, 'logsheet_template_id' => $this->mak->id]);
        }
    }

    public function test_it_imports_the_excel_hours_as_ops_and_the_empty_hours_as_rsh(): void
    {
        $this->runImport();

        $logsheets = OperatorLogsheet::query()->where('unit_id', $this->unit->id)->get();
        $this->assertCount(40, $logsheets); // 5 machines × 8 dates
        $this->assertSame(['2026-12-01', '2026-12-08'], [$logsheets->min('log_date')->toDateString(), $logsheets->max('log_date')->toDateString()]);

        foreach ($logsheets as $logsheet) {
            $this->assertCount(24, $logsheet->slot_statuses);
            $this->assertSame(LogsheetStatus::Submitted, $logsheet->status);
            $this->assertSame('Impor Excel Desember 2026', $logsheet->operator_name);
        }

        // MAK #1 has no data in the Excel: standby the whole 8 days, no readings.
        $mak1 = $logsheets->where('engine_id', $this->machines['MAK #1']->id);
        $this->assertCount(8, $mak1);
        foreach ($mak1 as $logsheet) {
            $this->assertSame(['RSH'], array_values(array_unique($logsheet->slot_statuses)));
            $this->assertSame(MachineStatus::Rsh, $logsheet->machine_status);
            $this->assertSame(0, $logsheet->readings()->count());
        }

        // MAK #3, 2 Des 00:00 (Excel sheet 02): Load 1500 kW, exhaust Cyl.2 350 °C.
        $mak3 = $this->logsheet('MAK #3', '2026-12-02');
        $this->assertSame('OPS', $mak3->slot_statuses['00:00']);
        $this->assertSame(1500.0, $this->value($mak3, '00:00', 'LOAD'));
        $this->assertSame(350.0, $this->value($mak3, '00:00', 'MAK_EXHAUST_2'));
        $this->assertSame('RSH', $mak3->slot_statuses['12:00']); // stopped 09:00–17:00 that day
        $this->assertSame(0, $mak3->readings()->where('time_slot', 'like', '12:00%')->count());

        // Only auxiliary-pump currents at 15:00 on 3 Des: the MAK #4 engine was not running.
        $mak4 = $this->logsheet('MAK #4', '2026-12-03');
        $this->assertSame('RSH', $mak4->slot_statuses['15:00']);
        $this->assertSame(0, $mak4->readings()->where('time_slot', 'like', '15:00%')->count());

        // An empty 00:00 takes the day before's 24:00 row (MAK #4, 1 Des 24:00 → 2 Des 00:00).
        $this->assertSame('OPS', $this->logsheet('MAK #4', '2026-12-02')->slot_statuses['00:00']);

        // Reading count = the extracted values with a parameter on the template.
        $data = json_decode((string) file_get_contents(database_path('migrations/data/pltd_wua_wua_logsheet_2026_12_01_08.json')), true);
        $known = LogsheetParameter::query()->where('template_id', $this->mak->id)->pluck('code')->flip();
        $expected = 0;
        foreach ($data['machines'] as $days) {
            foreach ($days as $hours) {
                foreach ($hours as $values) {
                    foreach ($values as $index => $value) {
                        $expected += $value !== null && isset($known[$data['codes'][$index]]) ? 1 : 0;
                    }
                }
            }
        }
        $this->assertGreaterThan(40000, $expected);
        $this->assertSame($expected, OperatorLogsheetReading::query()->whereIn('logsheet_id', $logsheets->pluck('id'))->count());
    }

    public function test_operator_data_and_other_logsheets_stay_untouched_and_it_runs_once(): void
    {
        $load = LogsheetParameter::query()->where('template_id', $this->mak->id)->where('code', 'LOAD')->sole();

        // Saved by an operator: MAK #2, 1 Des, 05:00 Load 999 and a status at 06:00.
        $own = OperatorLogsheet::factory()->create([
            'unit_id' => $this->unit->id, 'engine_id' => $this->machines['MAK #2']->id, 'log_date' => '2026-12-01',
            'status' => LogsheetStatus::Draft, 'operator_name' => 'Andi', 'machine_status' => MachineStatus::Fo, 'slot_statuses' => ['06:00' => 'FO'],
        ]);
        OperatorLogsheetReading::create(['logsheet_id' => $own->id, 'time_slot' => '05:00', 'parameter_id' => $load->id, 'value' => 999]);

        // Outside the import: 9 Des of Wua-Wua, and a MAK #2 of another unit on 1 Des.
        $later = OperatorLogsheet::factory()->create(['unit_id' => $this->unit->id, 'engine_id' => $this->machines['MAK #2']->id, 'log_date' => '2026-12-09', 'slot_statuses' => null, 'machine_status' => null]);
        $otherUnit = Unit::factory()->create(['code' => 'PLTD-POASIA']);
        $otherMachine = Machine::factory()->create(['unit_id' => $otherUnit->id, 'name' => 'MAK #2', 'is_active' => true, 'logsheet_template_id' => $this->mak->id]);

        $this->runImport();
        $readingsAfterFirstRun = OperatorLogsheetReading::query()->count();
        $this->runImport();

        $own->refresh();
        $this->assertSame('Andi', $own->operator_name);
        $this->assertSame(LogsheetStatus::Draft, $own->status);
        $this->assertSame('FO', $own->slot_statuses['06:00']);
        $this->assertSame(999.0, $this->value($own, '05:00', 'LOAD'));
        $this->assertSame('OPS', $own->slot_statuses['07:00']);
        $this->assertSame(1, OperatorLogsheet::query()->where('engine_id', $this->machines['MAK #2']->id)->whereDate('log_date', '2026-12-01')->count());

        $this->assertNull($later->fresh()->slot_statuses);
        $this->assertSame(0, $later->readings()->count());
        $this->assertSame(0, OperatorLogsheet::query()->where('engine_id', $otherMachine->id)->count());

        $this->assertSame($readingsAfterFirstRun, OperatorLogsheetReading::query()->count());
        $this->assertNotEmpty(Storage::disk('local')->files('migration-backups'));
    }

    public function test_nothing_happens_without_the_wua_wua_unit(): void
    {
        $this->unit->update(['code' => 'PLTD-LAIN']);

        $this->runImport();

        $this->assertSame(0, OperatorLogsheet::query()->count());
    }

    private function runImport(): void
    {
        (require database_path(self::MIGRATION))->up();
    }

    private function logsheet(string $machine, string $date): OperatorLogsheet
    {
        return OperatorLogsheet::query()->where('engine_id', $this->machines[$machine]->id)->whereDate('log_date', $date)->sole();
    }

    private function value(OperatorLogsheet $logsheet, string $slot, string $code): ?float
    {
        $value = $logsheet->readings()
            ->where('time_slot', 'like', $slot.'%')
            ->whereHas('parameter', fn ($query) => $query->where('code', $code))
            ->value('value');

        return $value === null ? null : (float) $value;
    }
}
