<?php

namespace Tests\Feature\Pdm;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\PdmJadwalPembuatanIk;
use App\Models\PdmJadwalPiketOnCall;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Jadwal Pembuatan IK PdM and Jadwal Piket On Call PdM (user, 2026-12-11): same
 * sheets as Pemeliharaan, but the names are only the unit's PdM personnel.
 */
class PdmJadwalIkOnCallTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Employee $pdm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
        $this->pdm = Employee::factory()->forUnit($this->unit)->create(['name' => 'Agung Officer', 'position' => 'Officer CBM, PDM & MATLEV', 'division' => 'pdm', 'is_active' => true]);
        Employee::factory()->forUnit($this->unit)->create(['name' => 'Andi Harmes', 'position' => 'Harmes', 'is_active' => true]);
    }

    public function test_the_pembuatan_ik_sheet_suggests_only_pdm_personnel_and_saves(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);

        $this->actingAs($user)
            ->get(route('pdm.jadwal.pembuatan-ik.index', ['unit_id' => $this->unit->id, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('pdm/jadwal/pembuatan-ik/index')
                ->where('employees', ['Agung Officer'])
                ->has('rows', 30));

        $this->actingAs($user)
            ->post(route('pdm.jadwal.pembuatan-ik.store'), [
                'unit_id' => $this->unit->id, 'year' => 2026,
                'rows' => [['instruksi_kerja' => 'IK Vibrasi', 'pic_pembuat' => 'Agung Officer', 'rencana_bulan' => [3, 3, 13], 'realisasi_bulan' => [3]]],
            ])
            ->assertRedirect();

        $saved = PdmJadwalPembuatanIk::query()->sole();
        $this->assertSame([3], $saved->rencana_bulan);
        $this->assertSame('IK Vibrasi', $saved->instruksi_kerja);

        $this->actingAs($user)->get(route('pdm.jadwal.pembuatan-ik.pdf', ['unit_id' => $this->unit->id, 'year' => 2026]))->assertOk();
    }

    public function test_the_piket_on_call_sheet_lists_only_pdm_personnel_and_saves(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);

        $this->actingAs($user)
            ->get(route('pdm.jadwal.piket-on-call.index', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('pdm/jadwal/piket-on-call/index')
                ->has('rows', 1)
                ->where('rows.0.employee_id', $this->pdm->id)
                ->where('rows.0.kategori', 'PDM')
                ->has('options.personnel', 1));

        $this->actingAs($user)
            ->post(route('pdm.jadwal.piket-on-call.store'), [
                'unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026,
                'rows' => [['employee_id' => $this->pdm->id, 'nama' => 'AGUNG OFFICER', 'kategori' => 'PDM', 'target' => 15, 'piket' => ['5' => 'P']]],
            ])
            ->assertRedirect();

        $this->assertSame('PDM', PdmJadwalPiketOnCall::query()->sole()->kategori);
        $this->actingAs($user)->get(route('pdm.jadwal.piket-on-call.pdf', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))->assertOk();
    }

    public function test_a_user_without_pdm_access_is_refused(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);

        $this->actingAs($operator)->get(route('pdm.jadwal.piket-on-call.index', ['unit_id' => $this->unit->id]))->assertForbidden();
        $this->actingAs($operator)->post(route('pdm.jadwal.pembuatan-ik.store'), ['unit_id' => $this->unit->id, 'year' => 2026, 'rows' => []])->assertForbidden();
    }
}
