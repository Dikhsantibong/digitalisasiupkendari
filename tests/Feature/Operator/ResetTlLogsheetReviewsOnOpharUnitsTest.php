<?php

namespace Tests\Feature\Operator;

use App\Enums\RoleName;
use App\Enums\UnitTlStructure;
use App\Models\OperatorLogsheetReview;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The TL marks a TL Operasi of another unit (PLTD Wua-Wua) left on a unit with
 * its own TL Ophar (PLTD Langara) are cleared, so the TL Ophar approves those
 * days again (user, 2026-12-22). Nothing else changes.
 */
class ResetTlLogsheetReviewsOnOpharUnitsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_22_115843_reset_tl_logsheet_reviews_by_another_units_tl_on_ophar_units.php';

    private Unit $wuaWua;

    private Unit $langara;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seedAccessControl();
        $serviceUnit = ServiceUnit::factory()->create();
        $this->wuaWua = Unit::factory()->forServiceUnit($serviceUnit)->create(['tl_structure' => UnitTlStructure::Terpisah->value]);
        $this->langara = Unit::factory()->forServiceUnit($serviceUnit)->create(['tl_structure' => UnitTlStructure::Ophar->value]);
    }

    public function test_only_the_tl_marks_of_another_units_tl_operasi_on_an_ophar_unit_are_cleared_and_down_restores_them(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->langara);
        $tlOperasiWuaWua = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->wuaWua);
        $tlOpharLangara = $this->userWithRole(RoleName::TeamLeaderOphar, $this->langara);
        // A TL Ophar moved to another unit since keeps the days they approved.
        $formerTlOphar = $this->userWithRole(RoleName::TeamLeaderOphar, $this->wuaWua);

        $wrong = $this->review($this->langara, '2026-12-12', $koordinator, $tlOperasiWuaWua);
        $right = $this->review($this->langara, '2026-12-13', $koordinator, $tlOpharLangara);
        $former = $this->review($this->langara, '2026-12-14', $koordinator, $formerTlOphar);
        $koordinatorOnly = $this->review($this->langara, '2026-12-15', $koordinator, null);
        $ownUnit = $this->review($this->wuaWua, '2026-12-12', $koordinator, $tlOperasiWuaWua);
        $wrongApprovedAt = $wrong->fresh()->tl_reviewed_at->toIso8601String();

        $this->migration()->up();

        $wrong->refresh();
        $this->assertNull($wrong->tl_user_id);
        $this->assertNull($wrong->tl_name);
        $this->assertNull($wrong->tl_reviewed_at);
        $this->assertNotNull($wrong->koordinator_reviewed_at);
        $this->assertSame($koordinator->id, $wrong->koordinator_user_id);
        foreach ([[$right, $tlOpharLangara], [$former, $formerTlOphar], [$ownUnit, $tlOperasiWuaWua]] as [$review, $tl]) {
            $this->assertSame($tl->id, $review->fresh()->tl_user_id);
            $this->assertNotNull($review->fresh()->tl_reviewed_at);
        }
        $this->assertNull($koordinatorOnly->fresh()->tl_reviewed_at);
        $this->assertCount(1, Storage::disk('local')->files('migration-backups'));

        // Running it again changes nothing more.
        $this->migration()->up();
        $this->assertCount(1, Storage::disk('local')->files('migration-backups'));

        $this->migration()->down();
        $this->assertSame($tlOperasiWuaWua->id, $wrong->fresh()->tl_user_id);
        $this->assertSame('TL Wua-Wua', $wrong->fresh()->tl_name);
        $this->assertSame($wrongApprovedAt, $wrong->fresh()->tl_reviewed_at->toIso8601String());
    }

    public function test_down_keeps_a_day_the_tl_ophar_approved_again(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->langara);
        $wrong = $this->review($this->langara, '2026-12-12', $koordinator, $this->userWithRole(RoleName::TeamLeaderOperasi, $this->wuaWua));
        $this->migration()->up();
        $tlOphar = $this->userWithRole(RoleName::TeamLeaderOphar, $this->langara);
        $wrong->update(['tl_user_id' => $tlOphar->id, 'tl_name' => 'TL Langara', 'tl_reviewed_at' => now()]);

        $this->migration()->down();

        $this->assertSame($tlOphar->id, $wrong->fresh()->tl_user_id);
    }

    public function test_nothing_happens_without_such_marks(): void
    {
        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame([], Storage::disk('local')->files('migration-backups'));
        $this->assertSame(0, OperatorLogsheetReview::query()->count());
    }

    private function review(Unit $unit, string $date, User $koordinator, ?User $tl): OperatorLogsheetReview
    {
        return OperatorLogsheetReview::query()->create([
            'unit_id' => $unit->id,
            'log_date' => $date,
            'koordinator_user_id' => $koordinator->id,
            'koordinator_name' => 'Koordinator',
            'koordinator_reviewed_at' => Carbon::parse($date.' 20:00', 'Asia/Makassar'),
            'tl_user_id' => $tl?->id,
            'tl_name' => $tl !== null ? 'TL Wua-Wua' : null,
            'tl_reviewed_at' => $tl !== null ? Carbon::parse('2026-12-13 08:00', 'Asia/Makassar') : null,
        ]);
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }
}
