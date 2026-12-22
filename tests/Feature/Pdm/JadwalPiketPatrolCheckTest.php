<?php

namespace Tests\Feature\Pdm;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\PdmJadwalPatrolCheck;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class JadwalPiketPatrolCheckTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    /**
     * User 2026-12-11: the piket rows are the unit's PdM personnel only (pegawai
     * divisi PdM and Koordinator PdM accounts), in one category PERSONIL PDM.
     */
    public function test_a_new_month_lists_only_the_unit_pdm_personnel(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $koordinatorPdm = Employee::factory()->forUnit($unit)->create(['name' => 'Zaki Koordinator', 'position' => 'Koordinator PDM', 'division' => 'pdm', 'is_active' => true]);
        $officer = Employee::factory()->forUnit($unit)->create(['name' => 'Agung Officer', 'position' => 'Officer CBM, PDM & MATLEV', 'division' => 'pdm', 'is_active' => true]);
        // An employee whose account is a Koordinator PdM of the unit (jabatan text without "PDM").
        $akunPdm = Employee::factory()->forUnit($unit)->create(['name' => 'Budi Akun', 'position' => 'Staf', 'user_id' => $this->userWithRole(RoleName::KoordinatorPdm, $unit)->id, 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Andi Harmes', 'position' => 'Harmes', 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Citra Koordinator', 'position' => 'Koordinator Pemeliharaan', 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Dodi Operator', 'position' => 'Operator', 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Eka PdM Nonaktif', 'position' => 'Office PDM', 'division' => 'pdm', 'is_active' => false]);

        $this->actingAs($user)
            ->get(route('pdm.jadwal.patrol-check.index', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.nama', 'PERSONIL PDM')
                ->where('rows.0.is_category_header', true)
                ->where('rows.1.employee_id', $koordinatorPdm->id)
                ->where('rows.1.kategori', 'I. PERSONIL PDM')
                ->where('rows.1.no_urut', '1')
                ->where('rows.2.employee_id', $officer->id)
                ->where('rows.3.employee_id', $akunPdm->id)
                ->has('rows', 4)
                ->has('options.personnel', 3)
                ->where('options.personnel.0.id', $koordinatorPdm->id)
                ->where('options.personnel.0.group', 'I. PERSONIL PDM')
                // A row's personil may also be picked from the Pemeliharaan staff (user, 2026-12-22).
                ->has('options.pic_candidates', 5)
                ->where('options.pic_candidates', fn ($c): bool => collect($c)->pluck('name')->intersect(['Citra Koordinator', 'Andi Harmes'])->count() === 2
                    && collect($c)->doesntContain('name', 'Dodi Operator')));
    }

    public function test_a_personil_rolled_to_the_other_category_is_saved_there(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $harmes = Employee::factory()->forUnit($unit)->create(['name' => 'Andi Harmes', 'position' => 'Harmes', 'is_active' => true]);

        $row = fn (string $kategori, bool $header, string $nama, ?int $employeeId = null, array $jadwal = []): array => [
            'kategori' => $kategori, 'is_category_header' => $header, 'no_urut' => null, 'employee_id' => $employeeId,
            'nama' => $nama, 'no_hp' => '', 'target' => 20, 'jadwal' => $jadwal, 'keterangan' => '',
        ];

        $this->actingAs($user)
            ->post(route('pdm.jadwal.patrol-check.store'), [
                'unit_id' => $unit->id, 'month' => 12, 'year' => 2026,
                'rows' => [
                    $row('I. HARMES', true, 'HARMES'),
                    $row('II. HARLIS', true, 'HARLIS'),
                    $row('II. HARLIS', false, 'Andi Harmes', $harmes->id, [7, 11]),
                ],
            ])
            ->assertRedirect();

        $saved = PdmJadwalPatrolCheck::query()->where('employee_id', $harmes->id)->firstOrFail();
        $this->assertSame('II. HARLIS', $saved->kategori);
        $this->assertSame([7, 11], $saved->jadwal);

        $this->actingAs($user)
            ->get(route('pdm.jadwal.patrol-check.index', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('rows.2.kategori', 'II. HARLIS')->where('rows.2.nama', 'Andi Harmes'));
    }
}
