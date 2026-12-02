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

    public function test_a_new_month_lists_the_unit_pemeliharaan_personnel_by_harmes_and_harlis(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        $harmes = Employee::factory()->forUnit($unit)->create(['name' => 'Andi Harmes', 'position' => 'Harmes', 'is_active' => true]);
        $harlis = Employee::factory()->forUnit($unit)->create(['name' => 'Budi Harlist', 'position' => 'Harlist', 'is_active' => true]);
        $koordinator = Employee::factory()->forUnit($unit)->create(['name' => 'Citra Koordinator', 'position' => 'Koordinator Pemeliharaan', 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Dodi Operator', 'position' => 'Operator', 'is_active' => true]);
        Employee::factory()->forUnit($unit)->create(['name' => 'Eko TL', 'position' => 'Team Leader Pemeliharaan', 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('pdm.jadwal.patrol-check.index', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.nama', 'HARMES')
                ->where('rows.1.nama', 'Andi Harmes')
                ->where('rows.1.employee_id', $harmes->id)
                ->where('rows.1.kategori', 'I. HARMES')
                ->where('rows.1.no_urut', '1')
                ->where('rows.2.nama', 'HARLIS')
                ->where('rows.3.nama', 'Budi Harlist')
                ->where('rows.3.kategori', 'II. HARLIS')
                ->where('rows.3.no_urut', '2')
                ->has('rows', 4)
                ->has('options.personnel', 3)
                ->where('options.personnel.0.id', $harmes->id)
                ->where('options.personnel.1.id', $harlis->id)
                ->where('options.personnel.2.id', $koordinator->id)
                ->where('options.personnel.2.group', null));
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
