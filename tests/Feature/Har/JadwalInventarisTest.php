<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\HarJadwalInventaris;
use App\Models\HarMaterialPeralatan;
use App\Models\Unit;
use App\Services\Notifications\ScheduleTaskTracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Jadwal Inventarisasi Tools & Material Pemeliharaan (user, 2026-12-10): per
 * Harmes / Harlist like the Jadwal Piket Patrol Check; the planned petugas
 * gets a task and the Material & Peralatan check marks the realisasi.
 */
class JadwalInventarisTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
    }

    public function test_the_koordinator_plans_harmes_and_harlist_automatically(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        $harmes = Employee::factory()->forUnit($this->unit)->create(['name' => 'BUDI', 'position' => 'Harmes', 'is_active' => true]);
        Employee::factory()->forUnit($this->unit)->create(['name' => 'ANDI', 'position' => 'Harlist', 'is_active' => true]);
        $operator = Employee::factory()->forUnit($this->unit)->create(['name' => 'OPS', 'position' => 'Operator', 'regu' => 'A', 'is_active' => true]);
        $period = ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026];

        $this->actingAs($koordinator)->get(route('har.jadwal.inventaris.index', $period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('har/jadwal/inventaris-petugas/index')
                ->has('rows', 2)
                ->where('rows.0.name', 'BUDI')
                ->where('rows.1.name', 'ANDI')
                ->where('target_working_days', 23)
                ->where('can_write', true));

        // Atur jadwal otomatis: without a Jadwal Shift, the two take turns over the working days.
        $this->actingAs($koordinator)->post(route('har.jadwal.inventaris.auto-fill'), $period)->assertSessionHas('toast.type', 'success');
        $plans = HarJadwalInventaris::query()->get()->keyBy('employee_id');
        $this->assertCount(2, $plans);
        $this->assertSame(23, $plans->sum(fn (HarJadwalInventaris $r): int => count($r->rencana)));
        $this->assertSame(12, count($plans[$harmes->id]->rencana));

        $this->actingAs($koordinator)->post(route('har.jadwal.inventaris.store'), $period + ['rows' => [
            ['employee_id' => $harmes->id, 'rencana' => ['1' => '1', '8' => '1'], 'realisasi' => ['1' => '1']],
            ['employee_id' => $operator->id, 'rencana' => ['2' => '1']],
        ]])->assertSessionHas('toast.type', 'success');
        $this->assertSame(['1' => '1', '8' => '1'], $plans[$harmes->id]->fresh()->rencana);
        $this->assertDatabaseMissing('har_jadwal_inventaris', ['employee_id' => $operator->id]);

        $this->actingAs($koordinator)->get(route('har.jadwal.inventaris.pdf', $period))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->userWithRole(RoleName::Operator, $this->unit))
            ->post(route('har.jadwal.inventaris.auto-fill'), $period)->assertForbidden();
    }

    public function test_the_planned_petugas_gets_a_task_done_by_the_material_check(): void
    {
        $at = Carbon::parse('2026-12-10 09:00', 'Asia/Makassar');
        $this->travelTo($at);
        $harmes = $this->userWithRole(RoleName::Harmes, $this->unit);
        $employee = Employee::factory()->forUnit($this->unit)->create(['user_id' => $harmes->id, 'position' => 'Harmes', 'is_active' => true]);
        HarJadwalInventaris::query()->create(['unit_id' => $this->unit->id, 'employee_id' => $employee->id, 'year' => 2026, 'month' => 12, 'rencana' => ['10' => '1']]);
        $item = HarMaterialPeralatan::query()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'kategori' => 'PERALATAN', 'nama_item' => 'Kunci Momen', 'satuan' => 'Unit', 'kelengkapan' => 'lengkap']);

        $tasks = collect(app(ScheduleTaskTracker::class)->forUser($harmes, $at))->where('table_key', 'har:inventarisasi-tools')->values();
        $this->assertCount(1, $tasks);
        $this->assertFalse($tasks[0]['completed']);
        $this->assertStringContainsString('/har/input/material-peralatan', (string) $tasks[0]['url']);

        // Re-checking an unchanged item still counts as today's check.
        $this->actingAs($harmes)->post(route('har.input.material-peralatan.check'), [
            'unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026,
            'items' => [['id' => $item->id, 'kelengkapan' => 'lengkap']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['10' => '1'], HarJadwalInventaris::query()->sole()->realisasi_cek);
        $done = collect(app(ScheduleTaskTracker::class)->forUser($harmes, $at))->where('table_key', 'har:inventarisasi-tools')->values();
        $this->assertTrue($done[0]['completed']);

        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);
        $this->actingAs($koordinator)->get(route('har.jadwal.inventaris.index', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page->where('rows.0.realisasi_input', [10])->where('rows.0.realisasi.10', 1));
    }
}
