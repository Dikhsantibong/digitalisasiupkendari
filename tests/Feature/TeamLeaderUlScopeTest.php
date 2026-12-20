<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\UnitTlStructure;
use App\Models\Machine;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\Operator\AttendanceRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * TL Operasi & TL Pemeliharaan of a UL's own unit (structure Terpisah) also are
 * the TL of the UL's containerized units, which have none. A unit with its own
 * TL Ophar stays with that TL only, and the other way round (user, 2026-12-20).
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

    public function test_tl_operasi_and_tl_pemeliharaan_also_lead_the_containerized_unit_of_their_ul(): void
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

            // Merangkap: they decide for both units.
            $this->assertEqualsCanonicalizing([$this->poasia->id, $this->containerized->id], $tl->assignedUnitIds());
            $this->assertTrue($tl->isAssignedToUnit($this->containerized));
            $this->assertFalse($tl->isAssignedToUnit($this->otherUl));
        }
    }

    public function test_the_tl_opens_the_containerized_unit_pages(): void
    {
        $machine = Machine::factory()->forUnit($this->containerized)->create(['is_active' => true]);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->poasia);

        $this->actingAs($tl)
            ->get(route('operator.logsheet.index', ['unit_id' => $this->containerized->id, 'engine_id' => $machine->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.unit_id', $this->containerized->id)
                ->where('filters.engine_id', $machine->id)
                ->has('options.units', 2));
    }

    public function test_a_unit_with_its_own_tl_ophar_is_not_reached_by_the_tl_of_the_ul_unit_and_vice_versa(): void
    {
        [$wuawua, $langara] = $this->wuawuaAndLangara();

        foreach ([RoleName::TeamLeaderOperasi, RoleName::TeamLeaderPemeliharaan] as $role) {
            $tl = $this->userWithRole($role, $wuawua);

            $this->assertSame([$wuawua->id], $tl->accessibleUnitIds(), $role->value);
            $this->assertSame([$wuawua->id], Unit::query()->visibleTo($tl)->pluck('id')->all());
            $this->assertFalse($tl->canAccessUnit($langara));
            $this->assertFalse($tl->isAssignedToUnit($langara));
        }

        $ophar = $this->userWithRole(RoleName::TeamLeaderOphar, $langara);
        $this->assertSame([$langara->id], $ophar->accessibleUnitIds());
        $this->assertFalse($ophar->canAccessUnit($wuawua));

        // The Manager UL still reaches the whole UL.
        $manager = $this->userWithRole(RoleName::ManagerUl, $wuawua->serviceUnit);
        $this->assertEqualsCanonicalizing([$wuawua->id, $langara->id], $manager->accessibleUnitIds());
    }

    public function test_a_ul_with_both_kinds_of_units_only_adds_the_containerized_one(): void
    {
        [$wuawua, $langara] = $this->wuawuaAndLangara();
        $container = Unit::factory()->forServiceUnit($wuawua->serviceUnit)->create(['name' => 'PLTD Wua-Wua Containerized', 'tl_structure' => UnitTlStructure::Containerized, 'is_active' => true]);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $wuawua);

        $this->assertEqualsCanonicalizing([$wuawua->id, $container->id], $tl->accessibleUnitIds());
        $this->assertFalse($tl->canAccessUnit($langara));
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

    public function test_pengajuan_absensi_of_the_containerized_unit_is_also_decided_by_the_tl(): void
    {
        [$wuawua, $langara] = $this->wuawuaAndLangara();
        $requests = app(AttendanceRequestService::class);

        $poasiaTl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->poasia);
        $this->assertTrue($requests->canApproveAny($poasiaTl, $this->poasia));
        $this->assertTrue($requests->canApproveAny($poasiaTl, $this->containerized));

        $wuawuaTl = $this->userWithRole(RoleName::TeamLeaderOperasi, $wuawua);
        $this->assertTrue($requests->canApproveAny($wuawuaTl, $wuawua));
        $this->assertFalse($requests->canApproveAny($wuawuaTl, $langara), 'Langara requests are the TL Ophar\'s.');
    }

    /**
     * @return array{0: Unit, 1: Unit}
     */
    private function wuawuaAndLangara(): array
    {
        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Wua Wua']);

        return [
            Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Wua-Wua', 'tl_structure' => UnitTlStructure::Terpisah, 'is_active' => true]),
            Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Langara', 'tl_structure' => UnitTlStructure::Ophar, 'is_active' => true]),
        ];
    }
}
