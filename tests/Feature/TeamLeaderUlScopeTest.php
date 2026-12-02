<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\UnitTlStructure;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Operator\AttendanceRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * TL Operasi & TL Pemeliharaan of a UL's own unit (structure Terpisah: PLTD
 * Poasia, Wua-Wua, Bau-Bau, Kolaka) see every unit of their UL; TL Ophar keeps
 * its one unit (user, 2026-12-02). Decisions stay in their own unit.
 */
class TeamLeaderUlScopeTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $poasia;

    private Unit $containerized;

    private Unit $otherUl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Poasia']);
        $this->poasia = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Poasia', 'code' => 'PLTD-POASIA', 'tl_structure' => UnitTlStructure::Terpisah, 'is_active' => true]);
        $this->containerized = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Poasia Containerized', 'code' => 'PLTD-POASIA-CONT', 'tl_structure' => UnitTlStructure::Containerized, 'is_active' => true]);
        $this->otherUl = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create(['name' => 'UL PLTD Kolaka']))->create(['name' => 'PLTD Kolaka', 'tl_structure' => UnitTlStructure::Terpisah, 'is_active' => true]);
    }

    public function test_tl_operasi_and_tl_pemeliharaan_of_the_ul_unit_see_every_unit_of_their_ul(): void
    {
        foreach ([RoleName::TeamLeaderOperasi, RoleName::TeamLeaderPemeliharaan] as $role) {
            $tl = $this->userWithRole($role, $this->poasia);

            $this->assertEqualsCanonicalizing([$this->poasia->id, $this->containerized->id], $tl->accessibleUnitIds(), $role->value);
            $this->assertTrue($tl->canAccessUnit($this->containerized));
            $this->assertFalse($tl->canAccessUnit($this->otherUl), 'Another UL stays out of reach.');
            $this->assertEqualsCanonicalizing(
                [$this->poasia->id, $this->containerized->id],
                Unit::query()->visibleTo($tl)->pluck('id')->all(),
            );

            // Their own unit stays the one they decide for.
            $this->assertSame([$this->poasia->id], $tl->assignedUnitIds());
            $this->assertTrue($tl->isAssignedToUnit($this->poasia));
            $this->assertFalse($tl->isAssignedToUnit($this->containerized));
        }
    }

    public function test_the_tl_opens_the_containerized_unit_pages(): void
    {
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->poasia);

        $this->actingAs($tl)
            ->get(route('operator.logsheet.index', ['unit_id' => $this->containerized->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.unit_id', $this->containerized->id)
                ->has('options.units', 2));
    }

    public function test_tl_ophar_and_a_tl_outside_a_ul_unit_keep_their_one_unit(): void
    {
        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Lain']);
        $opharUnit = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Ophar', 'tl_structure' => UnitTlStructure::Ophar, 'is_active' => true]);
        $sibling = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Sibling', 'tl_structure' => UnitTlStructure::Ophar, 'is_active' => true]);

        $ophar = $this->userWithRole(RoleName::TeamLeaderOphar, $opharUnit);
        $this->assertSame([$opharUnit->id], $ophar->accessibleUnitIds());
        $this->assertFalse($ophar->canAccessUnit($sibling));

        // A TL Operasi sitting in a non-UL (Ophar-structure) unit does not widen either.
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $opharUnit);
        $this->assertSame([$opharUnit->id], $tl->accessibleUnitIds());

        // TL K3 is not part of the rule.
        $k3 = $this->userWithRole(RoleName::TeamLeaderK3, $this->poasia);
        $this->assertSame([$this->poasia->id], $k3->accessibleUnitIds());
    }

    public function test_pengajuan_absensi_of_the_other_unit_stays_with_its_own_leader(): void
    {
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->poasia);
        $requests = app(AttendanceRequestService::class);

        $this->assertTrue($requests->canApproveAny($tl, $this->poasia));
        $this->assertFalse($requests->canApproveAny($tl, $this->containerized), 'Containerized requests are the Project Leader\'s.');
    }
}
