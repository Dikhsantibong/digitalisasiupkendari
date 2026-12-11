<?php

namespace Tests\Feature\Pdm;

use App\Enums\RoleName;
use App\Http\Controllers\Pdm\JadwalPatrolCheckController;
use App\Models\Employee;
use App\Models\PdmJadwal5s5r;
use App\Models\PdmJadwalPatrolCheck;
use App\Models\Unit;
use App\Services\Notifications\ScheduleTaskTracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Isi Jadwal Otomatis of the PdM Patrol Check (user, 2026-12-11): once a week
 * per person, staggered Senin → Jumat — and the planned PdM duties show in the
 * personnel's to-do panel like the other jadwal.
 */
class PdmJadwalAutoFillTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_patrol_check_auto_fill_plans_each_person_once_a_week_on_staggered_days(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $kategori = JadwalPatrolCheckController::PDM_CATEGORY;
        $rows = [
            ['kategori' => $kategori, 'is_category_header' => true, 'no_urut' => 'I', 'nama' => 'PERSONIL PDM', 'target' => 23, 'jadwal' => []],
            ['kategori' => $kategori, 'is_category_header' => false, 'no_urut' => '1', 'nama' => 'Laode PIC', 'target' => 23, 'jadwal' => [2, 3]],
            ['kategori' => $kategori, 'is_category_header' => false, 'no_urut' => '2', 'nama' => 'Agung Officer', 'target' => 23, 'jadwal' => []],
        ];

        $this->actingAs($user)
            ->post(route('pdm.jadwal.patrol-check.auto-fill'), ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026, 'rows' => $rows])
            ->assertRedirect()
            ->assertSessionHas('toast.type', 'success');

        $saved = PdmJadwalPatrolCheck::query()->where('unit_id', $this->unit->id)->orderBy('sort_order')->get();

        $this->assertCount(3, $saved);
        $this->assertSame([], $saved[0]->jadwal);
        // Des 2026 starts on a Selasa: the first week's Senin falls back to Selasa 1.
        $this->assertSame([1, 7, 14, 21, 28], $saved[1]->jadwal);
        $this->assertSame(5, $saved[1]->target);
        $this->assertSame([1, 8, 15, 22, 29], $saved[2]->jadwal);
    }

    public function test_patrol_check_auto_fill_needs_named_rows_and_write_access(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $header = ['kategori' => JadwalPatrolCheckController::PDM_CATEGORY, 'is_category_header' => true, 'nama' => 'PERSONIL PDM'];

        $this->actingAs($user)
            ->post(route('pdm.jadwal.patrol-check.auto-fill'), ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026, 'rows' => [$header]])
            ->assertSessionHas('toast.type', 'warning');
        $this->assertSame(0, PdmJadwalPatrolCheck::query()->count());

        $operator = $this->userWithRole(RoleName::Operator, $this->unit);
        $this->actingAs($operator)
            ->post(route('pdm.jadwal.patrol-check.auto-fill'), ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026, 'rows' => [$header]])
            ->assertForbidden();
    }

    public function test_a_5s5r_row_without_pic_is_a_task_of_every_pdm_personnel_only(): void
    {
        $at = Carbon::parse('2026-12-04 09:00', 'Asia/Makassar');
        Carbon::setTestNow($at);

        $officerUser = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        Employee::factory()->forUnit($this->unit)->create(['user_id' => $officerUser->id, 'name' => 'Agung Officer', 'position' => 'Officer CBM, PDM & MATLEV', 'division' => 'pdm', 'is_active' => true]);
        $leaderUser = $this->userWithRole(RoleName::SiteLeader, $this->unit);
        Employee::factory()->forUnit($this->unit)->create(['user_id' => $leaderUser->id, 'name' => 'Pak Leader', 'position' => 'Project Leader', 'is_active' => true]);

        PdmJadwal5s5r::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 12, 'no_urut' => 1, 'employee_id' => null,
            'uraian' => 'OFFICER PdM & Matlev', 'rencana' => [4, 11], 'realisasi' => [], 'target' => 2, 'sort_order' => 0,
        ]);

        $tracker = app(ScheduleTaskTracker::class);

        $this->assertCount(1, collect($tracker->forUser($officerUser, $at))->where('table_key', 'pdm:5s-5r'));
        $this->assertCount(0, collect($tracker->forUser($leaderUser, $at))->where('table_key', 'pdm:5s-5r'));
    }
}
