<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Models\Machine;
use App\Models\OperatorStartStop;
use App\Models\ServiceUnit;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Start Stop Mesin in Akses 2 — Input Operasi (user, 2026-12-22): the runs the
 * operators fill in Start Stop Engine, shown and edited per UL on the same
 * operator_start_stops rows.
 */
class StartStopMesinTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Unit $subUnit;

    private Machine $mak1;

    private Machine $subMesin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Wua Wua']);
        $this->unit = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Wua-Wua', 'is_active' => true]);
        $this->subUnit = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Langara', 'is_active' => true]);
        $this->mak1 = Machine::factory()->forUnit($this->unit)->create(['name' => 'MAK #1', 'is_active' => true]);
        $this->subMesin = Machine::factory()->forUnit($this->subUnit)->create(['name' => 'MAN #1', 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function runRow(array $extra = []): array
    {
        return ['tanggal' => '2026-09-05', 'engine_id' => $this->mak1->id, 'start_time' => '08:00', 'cbg_on' => '08:05', 'cbg_off' => '15:55', 'stop_time' => '16:00', 'penyebab_stop' => 'normal', 'keterangan' => '', ...$extra];
    }

    public function test_the_tl_sees_the_operator_runs_of_the_ul_and_corrects_them_on_the_same_rows(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->actingAs($operator)->post(route('operator.start-stop.sync'), ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026, 'rows' => [$this->runRow()]])
            ->assertSessionHasNoErrors();
        $operatorRun = OperatorStartStop::query()->sole();

        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
        $this->actingAs($tl)->get(route('operasi.pengusahaan.start-stop-mesin.index', ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pengusahaan/operasi/start-stop-mesin/index')
                ->where('can_write', true)
                ->has('rows', 1)
                ->where('rows.0.id', $operatorRun->id)
                ->where('rows.0.start_time', '08:00')
                // Two units in the UL: the machine names carry their unit.
                ->where('machines', fn ($machines): bool => collect($machines)->pluck('name')->sort()->values()->all() === ['PLTD Langara · MAN #1', 'PLTD Wua-Wua · MAK #1']));

        $this->actingAs($tl)->post(route('operasi.pengusahaan.start-stop-mesin.sync'), ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026, 'rows' => [
            ['id' => $operatorRun->id, ...$this->runRow(['stop_time' => '17:30', 'penyebab_stop' => 'gangguan', 'keterangan' => 'Trip dikoreksi TL'])],
            $this->runRow(['engine_id' => $this->subMesin->id, 'start_time' => '18:00', 'cbg_on' => '', 'cbg_off' => '', 'stop_time' => '22:00']),
        ]])->assertRedirect(route('operasi.pengusahaan.start-stop-mesin.index', ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026]))
            ->assertSessionHasNoErrors();

        // The operator's row is corrected in place (still theirs); the new run belongs to its machine's unit.
        $this->assertSame(['17:30', 'gangguan', 'Trip dikoreksi TL', $operator->id], [$operatorRun->fresh()->stop_time, $operatorRun->fresh()->penyebab_stop, $operatorRun->fresh()->keterangan, $operatorRun->fresh()->input_by]);
        $added = OperatorStartStop::query()->where('engine_id', $this->subMesin->id)->sole();
        $this->assertSame([$this->subUnit->id, $tl->id], [$added->unit_id, $added->input_by]);

        // The operator page of the unit shows the correction.
        $this->actingAs($operator)->get(route('operator.start-stop.index', ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.stop_time', '17:30')->where('rows.0.penyebab_stop', 'gangguan'));

        // Deleting from Akses 2 removes the run everywhere.
        $this->actingAs($tl)->post(route('operasi.pengusahaan.start-stop-mesin.sync'), ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026, 'rows' => [], 'deleted_ids' => [$added->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame([$operatorRun->id], OperatorStartStop::query()->pluck('id')->all());
    }

    public function test_machines_and_runs_of_another_ul_are_refused(): void
    {
        $otherUnit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create(['is_active' => true]);
        $otherMesin = Machine::factory()->forUnit($otherUnit)->create(['is_active' => true]);
        $otherRun = OperatorStartStop::query()->create(['unit_id' => $otherUnit->id, 'engine_id' => $otherMesin->id, 'tanggal' => '2026-09-05', 'start_time' => '08:00', 'stop_time' => '09:00', 'penyebab_stop' => 'normal']);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);

        $this->actingAs($tl)->post(route('operasi.pengusahaan.start-stop-mesin.sync'), ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026, 'rows' => [$this->runRow(['engine_id' => $otherMesin->id])]])
            ->assertSessionHasErrors('rows.0.engine_id');

        $this->actingAs($tl)->post(route('operasi.pengusahaan.start-stop-mesin.sync'), ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026, 'rows' => [['id' => $otherRun->id, ...$this->runRow()]]])
            ->assertSessionHasErrors('rows.0.id');

        $this->actingAs($tl)->post(route('operasi.pengusahaan.start-stop-mesin.sync'), ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026, 'rows' => [], 'deleted_ids' => [$otherRun->id]])
            ->assertSessionHasNoErrors();
        $this->assertModelExists($otherRun);

        $this->actingAs($tl)->post(route('operasi.pengusahaan.start-stop-mesin.sync'), ['unit_id' => $otherUnit->id, 'month' => 9, 'year' => 2026, 'rows' => []])
            ->assertForbidden();
    }

    public function test_only_the_operasi_pengusahaan_roles_open_the_page(): void
    {
        $this->actingAs($this->userWithRole(RoleName::StafK3, $this->unit))
            ->get(route('operasi.pengusahaan.start-stop-mesin.index'))
            ->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::StafK3, $this->unit))
            ->post(route('operasi.pengusahaan.start-stop-mesin.sync'), ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026, 'rows' => []])
            ->assertForbidden();

        $this->actingAs($this->userWithRole(RoleName::StafOperasi, $this->unit))
            ->get(route('operasi.pengusahaan.start-stop-mesin.index'))
            ->assertOk();
    }

    public function test_the_month_prints_with_the_jam_operasi(): void
    {
        OperatorStartStop::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $this->mak1->id, 'tanggal' => '2026-09-05', 'start_time' => '22:00', 'stop_time' => '02:30', 'penyebab_stop' => 'gangguan', 'keterangan' => 'Trip lube oil']);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);

        $this->actingAs($tl)->get(route('operasi.pengusahaan.start-stop-mesin.pdf', ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $layout = $this->actingAs($tl)->get(route('operasi.pengusahaan.start-stop-mesin.pdf', ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026, 'layout' => 1]))->assertOk();
        $text = html_entity_decode(strip_tags((string) $layout->json('html')));
        foreach (['START STOP MESIN', 'BULAN SEPTEMBER 2026', '5 September 2026', 'MAK #1', '4,5', 'Gangguan', 'Trip lube oil'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertSame('landscape', $layout->json('orientation'));
    }
}
