<?php

namespace Tests\Feature\Operator;

use App\Enums\LogsheetStatus;
use App\Enums\RoleName;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReview;
use App\Models\Unit;
use App\Services\Operator\LogsheetDailyReview;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Daily Logsheet Operator review (user, 2026-12-11): asked automatically once
 * the day ends — Koordinator Operasi first, then TL Operasi — and marked on the sheet.
 */
class LogsheetDailyReviewTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Machine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
        $this->engine = Machine::factory()->create(['unit_id' => $this->unit->id, 'is_active' => true]);
        Carbon::setTestNow(Carbon::parse('2026-12-14 09:00', PresenceRecorder::TIMEZONE));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_finished_day_goes_to_the_koordinator_then_the_tl(): void
    {
        $this->logsheet('2026-12-12');
        $this->logsheet('2026-12-14'); // today: not asked yet
        $this->logsheet('2026-12-01'); // before the review started
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);

        $this->actingAs($koordinator)->get(route('approvals.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('logsheet_reviews', 1)->where('logsheet_reviews.0.log_date', '2026-12-12')->where('reviews_logsheet', true));
        $this->actingAs($tl)->get(route('approvals.index'))
            ->assertInertia(fn ($page) => $page->has('logsheet_reviews', 0));

        // The TL cannot go first.
        $this->actingAs($tl)->post(route('operator.logsheet.review'), ['unit_id' => $this->unit->id, 'log_date' => '2026-12-12'])->assertSessionHasErrors('log_date');

        $this->actingAs($koordinator)->post(route('operator.logsheet.review'), ['unit_id' => $this->unit->id, 'log_date' => '2026-12-12'])->assertSessionHasNoErrors();
        $this->actingAs($koordinator)->post(route('operator.logsheet.review'), ['unit_id' => $this->unit->id, 'log_date' => '2026-12-12'])->assertSessionHasErrors('log_date');

        $this->actingAs($tl)->get(route('approvals.index'))
            ->assertInertia(fn ($page) => $page->has('logsheet_reviews', 1)->where('logsheet_reviews.0.koordinator_name', $koordinator->employee?->name ?? $koordinator->name));
        $this->actingAs($tl)->post(route('operator.logsheet.review'), ['unit_id' => $this->unit->id, 'log_date' => '2026-12-12'])->assertSessionHasNoErrors();

        $review = OperatorLogsheetReview::query()->sole();
        $this->assertNotNull($review->koordinator_reviewed_at);
        $this->assertNotNull($review->tl_reviewed_at);
        $this->assertSame([], app(LogsheetDailyReview::class)->pending($tl));

        // The sheet shows both marks.
        $this->actingAs($tl)->get(route('operator.logsheet.index', ['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-12-12']))
            ->assertInertia(fn ($page) => $page->where('daily_review.applies', true)->whereNot('daily_review.koordinator', null)->whereNot('daily_review.tl', null)->where('daily_review.can_review', false));
    }

    public function test_today_and_other_roles_cannot_review(): void
    {
        $this->logsheet('2026-12-14');
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);

        $this->actingAs($koordinator)->post(route('operator.logsheet.review'), ['unit_id' => $this->unit->id, 'log_date' => '2026-12-14'])->assertSessionHasErrors('log_date');
        $this->actingAs($this->userWithRole(RoleName::Operator, $this->unit))
            ->post(route('operator.logsheet.review'), ['unit_id' => $this->unit->id, 'log_date' => '2026-12-13'])->assertForbidden();
        $this->assertSame(0, OperatorLogsheetReview::query()->count());
    }

    public function test_the_ccr_1_power_mw_column_reads_kw_without_touching_the_code(): void
    {
        $template = LogsheetTemplate::query()->create(['code' => 'mirrlees-uji', 'name' => 'Mirrlees Uji', 'is_default' => false]);
        $power = LogsheetParameter::factory()->create(['template_id' => $template->id, 'sheet_key' => 'ccr-01', 'code' => 'CCR1_POWER_MW', 'name' => 'Power', 'sub_channel' => 'MW', 'unit_of_measure' => 'MW']);

        (require database_path('migrations/2026_12_11_003853_rename_ccr1_power_mw_column_to_kw_in_mirrlees_logsheet.php'))->up();

        $power->refresh();
        $this->assertSame(['kW', 'kW', 'CCR1_POWER_MW'], [$power->sub_channel, $power->unit_of_measure, $power->code]);
    }

    private function logsheet(string $date): void
    {
        OperatorLogsheet::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => $date, 'status' => LogsheetStatus::Draft]);
    }
}
