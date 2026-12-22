<?php

namespace Tests\Feature\Pdm;

use App\Enums\RoleName;
use App\Http\Controllers\Pdm\JadwalPiketOnCallController;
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

    public function test_the_pembuatan_ik_sheet_suggests_pdm_then_pemeliharaan_staff_and_saves(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);

        $this->actingAs($user)
            ->get(route('pdm.jadwal.pembuatan-ik.index', ['unit_id' => $this->unit->id, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('pdm/jadwal/pembuatan-ik/index')
                // PdM first, then the Pemeliharaan staff (user, 2026-12-22).
                ->where('employees', ['Agung Officer', 'Andi Harmes'])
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
                // The PdM employee plus the unit's PdM user (pulled since 2026-12-12); never the Harmes.
                ->has('rows', 2)
                ->has('options.personnel', 2)
                // "Tambah Personil" may also pick the Pemeliharaan staff (user, 2026-12-22).
                ->has('options.pic_candidates', 3)
                ->where('options.pic_candidates.2.name', 'Andi Harmes')
                ->where('rows', fn ($rows): bool => collect($rows)->contains(fn (array $r): bool => $r['employee_id'] === $this->pdm->id && $r['kategori'] === 'PDM')
                    && collect($rows)->doesntContain(fn (array $r): bool => strcasecmp((string) $r['nama'], 'Andi Harmes') === 0)));

        $this->actingAs($user)
            ->post(route('pdm.jadwal.piket-on-call.store'), [
                'unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026,
                'rows' => [['employee_id' => $this->pdm->id, 'nama' => 'AGUNG OFFICER', 'kategori' => 'PDM', 'target' => 15, 'piket' => ['5' => 'P']]],
            ])
            ->assertRedirect();

        $this->assertSame('PDM', PdmJadwalPiketOnCall::query()->sole()->kategori);
        $this->assertSame([5], PdmJadwalPiketOnCall::query()->sole()->piket);
        $this->actingAs($user)->get(route('pdm.jadwal.piket-on-call.pdf', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))->assertOk();
    }

    public function test_piket_on_call_stores_rencana_and_realisasi_and_pulls_unit_pdm_users_only(): void
    {
        $userOnlyPdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->unit);
        $userOnlyPdm->forceFill(['name' => 'Zaki User PdM', 'phone' => '081234567890', 'position' => 'PIC PDM'])->save();

        // User/employee of another unit or another division must NOT be pulled into this unit's PdM On Call.
        $otherUnit = Unit::factory()->create(['is_active' => true]);
        $otherPdm = $this->userWithRole(RoleName::KoordinatorPdm, $otherUnit);
        $otherPdm->forceFill(['name' => 'Budi Unit Lain'])->save();
        $this->userWithRole(RoleName::Operator, $this->unit)->forceFill(['name' => 'Candra Operator'])->save();

        $this->actingAs($userOnlyPdm)
            ->get(route('pdm.jadwal.piket-on-call.index', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pdm/jadwal/piket-on-call/index')
                ->has('rows', 2)
                ->has('options.personnel', 2)
                ->where('rows.0.nama', 'Zaki User PdM')
                ->where('rows.0.no_hp', '081234567890')
                ->where('rows.0.rencana', [])
                ->where('rows.0.realisasi', [])
                ->where('rows.1.nama', 'Agung Officer'),
            );

        $this->actingAs($userOnlyPdm)
            ->post(route('pdm.jadwal.piket-on-call.store'), [
                'unit_id' => $this->unit->id,
                'month' => 12,
                'year' => 2026,
                'rows' => [
                    [
                        'employee_id' => $this->pdm->id,
                        'nama' => 'AGUNG OFFICER',
                        'no_hp' => '08111111111',
                        'kategori' => 'PDM',
                        'target' => 10,
                        'rencana' => [1, 3, 5, 10],
                        'realisasi' => [1, 3, 5],
                    ],
                ],
            ])
            ->assertRedirect();

        $saved = PdmJadwalPiketOnCall::query()->sole();
        $this->assertSame([1, 3, 5, 10], $saved->piket);
        $this->assertSame([1, 3, 5], $saved->realisasi);

        [$view, $pdfData] = app(JadwalPiketOnCallController::class)->pdfView($this->unit, 12, 2026);
        $person = $pdfData['groups'][0]['personnel'][0];
        $this->assertSame([1, 3, 5, 10], $person['rencana']);
        $this->assertSame([1, 3, 5], $person['realisasi_days']);
        $this->assertSame(4, $person['total_rencana']);
        $this->assertSame(3, $person['realisasi']);
        $this->assertSame(30.0, (float) $person['performance']);

        $html = view($view, $pdfData)->render();
        $this->assertStringContainsString('RENCANA', $html);
        $this->assertStringContainsString('REALISASI', $html);

        $this->actingAs($userOnlyPdm)
            ->get(route('pdm.jadwal.piket-on-call.pdf', ['unit_id' => $this->unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_user_without_pdm_access_is_refused(): void
    {
        $operator = $this->userWithRole(RoleName::Operator, $this->unit);

        $this->actingAs($operator)->get(route('pdm.jadwal.piket-on-call.index', ['unit_id' => $this->unit->id]))->assertForbidden();
        $this->actingAs($operator)->post(route('pdm.jadwal.pembuatan-ik.store'), ['unit_id' => $this->unit->id, 'year' => 2026, 'rows' => []])->assertForbidden();
    }
}
