<?php

namespace Tests\Feature\Operator;

use App\Enums\EmployeePosition;
use App\Enums\LogsheetStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UnitTlStructure;
use App\Models\Employee;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\OperatorLogsheetReview;
use App\Models\Permission;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Operator\LogsheetDailyReview;
use App\Services\Operator\LogsheetExportBuilder;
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

    public function test_logsheet_renders_three_column_qr_signature_block_with_always_visible_manager_ul_and_verifies_publicly(): void
    {
        $serviceUnit = ServiceUnit::factory()->create(['name' => 'UL PLTD Uji']);
        $unit = Unit::factory()->forServiceUnit($serviceUnit)->create(['name' => 'PLTD Poasia Uji', 'is_active' => true]);
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true]);
        OperatorLogsheet::query()->create(['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-12', 'status' => LogsheetStatus::Submitted]);

        $managerUser = $this->userWithRole(RoleName::ManagerUl, $serviceUnit);
        Employee::factory()->create([
            'service_unit_id' => $serviceUnit->id,
            'unit_id' => null,
            'name' => 'Hendra Manager UL',
            'position' => EmployeePosition::ManagerUl->value,
            'user_id' => $managerUser->id,
            'is_active' => true,
        ]);

        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'Erwin Koordinator',
            'position' => EmployeePosition::KoordinatorOperasi->value,
            'user_id' => $koordinator->id,
            'is_active' => true,
        ]);

        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $unit);
        Employee::factory()->create([
            'unit_id' => $unit->id,
            'name' => 'Zainal TL Operasi',
            'position' => EmployeePosition::TeamLeaderOperasi->value,
            'user_id' => $tl->id,
            'is_active' => true,
        ]);

        // Refresh user relations so Employee name is resolved cleanly.
        $koordinator = $koordinator->fresh();
        $tl = $tl->fresh();

        // 1. Before Koordinator or TL approve: Manager UL (Left) MUST already appear with QR; TL (Center) & Koordinator (Right) wait.
        $initialResponse = $this->actingAs($tl)
            ->get(route('operator.logsheet.index', ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-12']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('daily_review.signers', 3)
                ->where('daily_review.signers.0.key', 'manager_ul')
                ->where('daily_review.signers.0.name', 'Hendra Manager UL')
                ->where('daily_review.signers.0.approved', true)
                ->whereNot('daily_review.signers.0.qr', null)
                ->where('daily_review.signers.1.key', 'tl')
                ->where('daily_review.signers.1.approved', false)
                ->where('daily_review.signers.1.qr', null)
                ->where('daily_review.signers.2.key', 'koordinator')
                ->where('daily_review.signers.2.approved', false)
                ->where('daily_review.signers.2.qr', null)
            );

        $initialProps = $initialResponse->viewData('page')['props']['daily_review']['signers'];
        $managerVerifyUrl = (string) $initialProps[0]['verify_url'];

        // Verify Manager UL QR in Blade HTML too (and column order Left=Manager UL, Center=TL, Right=Koordinator).
        $htmlBefore = view('operator.logsheet-pdf', [
            ...app(LogsheetExportBuilder::class)->buildDataset($unit, [
                'date_from' => Carbon::parse('2026-12-12', PresenceRecorder::TIMEZONE),
                'date_to' => Carbon::parse('2026-12-12', PresenceRecorder::TIMEZONE),
                'machines' => collect([$engine]),
                'engine_scope' => 'single',
                'sheet_scope' => 'single',
                'lembar' => null,
                'only_filled' => false,
                'include_summary' => false,
                'is_legacy_single' => true,
            ])['entries'][0],
            'logoLeft' => null,
            'logoRight' => null,
        ])->render();
        $this->assertSame(1, preg_match_all('/alt="QR Verifikasi /', $htmlBefore));
        $posMgr = strpos($htmlBefore, 'HENDRA MANAGER UL');
        $posTl = strpos($htmlBefore, 'ZAINAL TL OPERASI');
        $posKoor = strpos($htmlBefore, 'ERWIN KOORDINATOR');
        $this->assertIsInt($posMgr);
        $this->assertIsInt($posTl);
        $this->assertIsInt($posKoor);
        $this->assertLessThan($posTl, $posMgr);
        $this->assertLessThan($posKoor, $posTl);

        // 2. Koordinator approves -> 2 QRs (Manager UL + Koordinator).
        $this->actingAs($koordinator)
            ->post(route('operator.logsheet.review'), ['unit_id' => $unit->id, 'log_date' => '2026-12-12'])
            ->assertSessionHasNoErrors();

        $afterKoorProps = $this->actingAs($tl)
            ->get(route('operator.logsheet.index', ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-12']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('daily_review.signers.0.approved', true)
                ->whereNot('daily_review.signers.0.qr', null)
                ->where('daily_review.signers.1.approved', false)
                ->where('daily_review.signers.1.qr', null)
                ->where('daily_review.signers.2.approved', true)
                ->whereNot('daily_review.signers.2.qr', null)
            )
            ->viewData('page')['props']['daily_review']['signers'];
        $koorVerifyUrl = (string) $afterKoorProps[2]['verify_url'];

        // 3. TL Operasi approves -> all 3 slots have QRs and verify links.
        $this->actingAs($tl)
            ->post(route('operator.logsheet.review'), ['unit_id' => $unit->id, 'log_date' => '2026-12-12'])
            ->assertSessionHasNoErrors();

        $afterTlProps = $this->actingAs($tl)
            ->get(route('operator.logsheet.index', ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-12']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('daily_review.signers.0.approved', true)
                ->whereNot('daily_review.signers.0.qr', null)
                ->where('daily_review.signers.1.approved', true)
                ->whereNot('daily_review.signers.1.qr', null)
                ->where('daily_review.signers.2.approved', true)
                ->whereNot('daily_review.signers.2.qr', null)
            )
            ->viewData('page')['props']['daily_review']['signers'];
        $tlVerifyUrl = (string) $afterTlProps[1]['verify_url'];

        // PDF download succeeds with 3 embedded QRs.
        $this->actingAs($tl)
            ->get(route('operator.logsheet.pdf', ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-12-12']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // 4. Public QR verification works for all 3 slots without login, and rejects tampered tokens.
        auth()->logout();
        $this->get($managerVerifyUrl)
            ->assertOk()
            ->assertSee('SAH &amp; TERVERIFIKASI', false)
            ->assertSee('Hendra Manager UL')
            ->assertSee('Logsheet Operator')
            ->assertSee('PLTD Poasia Uji');

        $this->get($koorVerifyUrl)
            ->assertOk()
            ->assertSee('SAH &amp; TERVERIFIKASI', false)
            ->assertSee('Erwin Koordinator');

        $this->get($tlVerifyUrl)
            ->assertOk()
            ->assertSee('SAH &amp; TERVERIFIKASI', false)
            ->assertSee('Zainal TL Operasi');

        $tampered = preg_replace('/\/[a-f0-9]+$/', '/0000000000000000', $tlVerifyUrl);
        $this->get((string) $tampered)
            ->assertOk()
            ->assertSee('TIDAK VALID');
    }

    public function test_review_table_lists_monthly_logsheet_days_and_highlights_unapproved_koordinator_and_tl_status(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
        $tl = $this->userWithRole(RoleName::TeamLeaderOperasi, $this->unit);
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $projectLeader = $this->userWithRole(RoleName::ProjectLeaderOperasi, $this->unit);

        // Day 11: fully approved (Koordinator + TL); Day 12: Koordinator approved only; Day 13: unapproved; Day 14: today.
        $this->logsheet('2026-12-11');
        $this->logsheet('2026-12-12');
        $this->logsheet('2026-12-13');
        $this->logsheet('2026-12-14');

        OperatorLogsheetReview::query()->create([
            'unit_id' => $this->unit->id,
            'log_date' => '2026-12-11',
            'koordinator_user_id' => $koordinator->id,
            'koordinator_name' => $koordinator->name,
            'koordinator_reviewed_at' => Carbon::parse('2026-12-12 08:00', PresenceRecorder::TIMEZONE),
            'tl_user_id' => $tl->id,
            'tl_name' => $tl->name,
            'tl_reviewed_at' => Carbon::parse('2026-12-12 09:00', PresenceRecorder::TIMEZONE),
        ]);
        OperatorLogsheetReview::query()->create([
            'unit_id' => $this->unit->id,
            'log_date' => '2026-12-12',
            'koordinator_user_id' => $koordinator->id,
            'koordinator_name' => $koordinator->name,
            'koordinator_reviewed_at' => Carbon::parse('2026-12-13 08:00', PresenceRecorder::TIMEZONE),
        ]);

        // Koordinator Operasi sees all 4 days newest-first, with Day 13 awaiting Koordinator (`can_review = true`).
        $this->actingAs($koordinator)
            ->get(route('operator.logsheet.index', ['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-12-13']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('review_mode', true)
                ->where('review_table.summary.total_days', 4)
                ->where('review_table.summary.pending_koordinator', 1)
                ->where('review_table.summary.pending_tl', 1)
                ->where('review_table.summary.approved', 1)
                ->where('review_table.summary.unapproved_total', 2)
                ->has('review_table.rows', 4)
                ->where('review_table.rows.0.log_date', '2026-12-14')
                ->where('review_table.rows.0.approval_state', 'today')
                ->where('review_table.rows.0.can_review', false)
                ->where('review_table.rows.1.log_date', '2026-12-13')
                ->where('review_table.rows.1.approval_state', 'waiting_koordinator')
                ->where('review_table.rows.1.can_review', true)
                ->where('review_table.rows.2.log_date', '2026-12-12')
                ->where('review_table.rows.2.approval_state', 'waiting_tl')
                ->where('review_table.rows.2.can_review', false)
                ->where('review_table.rows.3.log_date', '2026-12-11')
                ->where('review_table.rows.3.approval_state', 'approved')
                ->where('review_table.rows.3.can_review', false)
            );

        // TL Operasi sees `can_review = true` only on Day 12 (`waiting_tl`).
        $this->actingAs($tl)
            ->get(route('operator.logsheet.index', ['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-12-12']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('review_mode', true)
                ->where('review_table.rows.1.can_review', false)
                ->where('review_table.rows.2.can_review', true)
                ->where('review_table.rows.3.can_review', false)
            );

        // Super Admin and Project Leader both open in table review mode (`review_mode = true`, `can_review = false`).
        foreach ([$superAdmin, $projectLeader] as $observer) {
            $this->actingAs($observer)
                ->get(route('operator.logsheet.index', ['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => '2026-12-13']))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('review_mode', true)
                    ->where('review_table.summary.unapproved_total', 2)
                    ->where('review_table.rows.1.can_review', false)
                    ->where('review_table.rows.2.can_review', false)
                );
        }
    }

    public function test_tl_operasi_and_tl_pemeliharaan_see_unified_ul_logsheet_without_unit_dropdown_while_other_roles_are_unaffected(): void
    {
        $serviceUnit = ServiceUnit::factory()->create(['name' => 'UL PLTD Poasia Uji']);
        $unitA = Unit::factory()->forServiceUnit($serviceUnit)->create([
            'name' => 'PLTD Poasia A',
            'tl_structure' => UnitTlStructure::Terpisah->value,
            'is_active' => true,
        ]);
        $unitB = Unit::factory()->forServiceUnit($serviceUnit)->create([
            'name' => 'PLTD Poasia Containerized B',
            'tl_structure' => UnitTlStructure::Containerized->value,
            'is_active' => true,
        ]);

        $mA1 = Machine::factory()->create(['unit_id' => $unitA->id, 'name' => 'MESIN A1', 'is_active' => true]);
        $mA2 = Machine::factory()->create(['unit_id' => $unitA->id, 'name' => 'MESIN A2', 'is_active' => true]);
        $mB1 = Machine::factory()->create(['unit_id' => $unitB->id, 'name' => 'MESIN B1', 'is_active' => true]);
        $mB2 = Machine::factory()->create(['unit_id' => $unitB->id, 'name' => 'MESIN B2', 'is_active' => true]);

        foreach ([$mA1, $mB1] as $m) {
            OperatorLogsheet::query()->create([
                'unit_id' => $m->unit_id,
                'engine_id' => $m->id,
                'log_date' => '2026-12-12',
                'status' => LogsheetStatus::Submitted,
            ]);
        }

        $koorA = $this->userWithRole(RoleName::KoordinatorOperasi, $unitA);
        $koorB = $this->userWithRole(RoleName::KoordinatorOperasi, $unitB);
        foreach ([[$unitA->id, $koorA], [$unitB->id, $koorB]] as [$uid, $actor]) {
            OperatorLogsheetReview::query()->create([
                'unit_id' => $uid,
                'log_date' => '2026-12-12',
                'koordinator_user_id' => $actor->id,
                'koordinator_name' => $actor->name,
                'koordinator_reviewed_at' => Carbon::parse('2026-12-13 08:00', PresenceRecorder::TIMEZONE),
            ]);
        }

        $tlOperasi = $this->userWithRole(RoleName::TeamLeaderOperasi, $unitA);

        // 1. TL Operasi sees ONLY UL dropdown (`ul_scope.enabled = true`) + all 4 machines ordered seamlessly by unit -> machine name.
        $this->actingAs($tlOperasi)
            ->get(route('operator.logsheet.index', ['log_date' => '2026-12-12']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('ul_scope.enabled', true)
                ->where('ul_scope.name', 'UL PLTD Poasia Uji')
                ->has('ul_scope.service_units', 1)
                ->where('ul_scope.service_units.0.name', 'UL PLTD Poasia Uji')
                ->has('machine_statuses', 4)
                ->where('machine_statuses.0.id', $mA1->id)
                ->where('machine_statuses.0.unit_name', 'PLTD Poasia A')
                ->where('machine_statuses.1.id', $mA2->id)
                ->where('machine_statuses.2.id', $mB1->id)
                ->where('machine_statuses.2.unit_name', 'PLTD Poasia Containerized B')
                ->where('machine_statuses.3.id', $mB2->id)
                ->has('review_table.rows', 1)
                ->where('review_table.rows.0.log_date', '2026-12-12')
                ->where('review_table.rows.0.reported_machines', 2)
                ->where('review_table.rows.0.total_machines', 4)
                ->where('review_table.rows.0.approval_state', 'waiting_tl')
                ->where('review_table.rows.0.can_review', true)
                ->has('review_table.rows.0.approve_unit_ids', 2)
            );

        // Selecting a machine on Unit B keeps UL unified view active while adjusting `filters.unit_id` to Unit B.
        $this->actingAs($tlOperasi)
            ->get(route('operator.logsheet.index', ['unit_id' => $unitB->id, 'engine_id' => $mB1->id, 'log_date' => '2026-12-12']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('ul_scope.enabled', true)
                ->where('filters.unit_id', $unitB->id)
                ->where('filters.engine_id', $mB1->id)
                ->has('machine_statuses', 4)
            );

        // Batch-approving both units from the merged UL row completes both Unit A & Unit B TL reviews cleanly.
        $this->actingAs($tlOperasi)
            ->post(route('operator.logsheet.review'), [
                'unit_ids' => [$unitA->id, $unitB->id],
                'log_date' => '2026-12-12',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($tlOperasi)
            ->get(route('operator.logsheet.index', ['log_date' => '2026-12-12']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('review_table.rows.0.approval_state', 'approved')
                ->where('review_table.rows.0.can_review', false)
            );

        // 2. TL Pemeliharaan (when granted OperatorLogsheetView via Role & Akses) also receives UL unified view.
        $tlHar = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $unitA);
        $viewPermId = Permission::query()->where('name', PermissionName::OperatorLogsheetView->value)->value('id');
        $tlHar->roleAssignments()->first()?->role?->permissions()->syncWithoutDetaching([$viewPermId]);
        app(AccessControl::class)->forget($tlHar);
        $this->actingAs($tlHar->fresh())
            ->get(route('operator.logsheet.index', ['log_date' => '2026-12-12']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('ul_scope.enabled', true)
                ->has('machine_statuses', 4)
            );

        // 3. Super Admin, Koordinator Operasi, Project Leader, TL Ophar, and Operator stay completely unaffected (`ul_scope = null`).
        $otherRoles = [
            $this->userWithRole(RoleName::SuperAdmin),
            $koorA,
            $this->userWithRole(RoleName::ProjectLeaderOperasi, $unitA),
            $this->userWithRole(RoleName::TeamLeaderOphar, $unitA),
            $this->userWithRole(RoleName::Operator, $unitA),
        ];

        foreach ($otherRoles as $other) {
            $this->actingAs($other)
                ->get(route('operator.logsheet.index', ['unit_id' => $unitA->id, 'engine_id' => $mA1->id, 'log_date' => '2026-12-12']))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('ul_scope', null)
                    ->where('filters.unit_id', $unitA->id)
                    ->has('machine_statuses', 2)
                );
        }
    }

    public function test_a_unit_with_its_own_tl_ophar_is_approved_by_that_tl_ophar_and_not_by_the_tl_operasi_of_the_ul(): void
    {
        // UL Wua-Wua: PLTD Wua-Wua (Terpisah, TL Operasi) next to PLTD Langara (its own TL Ophar), user 2026-12-22.
        $serviceUnit = ServiceUnit::factory()->create(['name' => 'UL Wua-Wua Uji']);
        $wuaWua = Unit::factory()->forServiceUnit($serviceUnit)->create(['name' => 'PLTD Wua-Wua', 'tl_structure' => UnitTlStructure::Terpisah->value, 'is_active' => true]);
        $langara = Unit::factory()->forServiceUnit($serviceUnit)->create(['name' => 'PLTD Langara', 'tl_structure' => UnitTlStructure::Ophar->value, 'is_active' => true]);
        $langaraEngine = Machine::factory()->create(['unit_id' => $langara->id, 'is_active' => true]);
        $wuaWuaEngine = Machine::factory()->create(['unit_id' => $wuaWua->id, 'is_active' => true]);
        foreach ([$langaraEngine, $wuaWuaEngine] as $engine) {
            OperatorLogsheet::query()->create(['unit_id' => $engine->unit_id, 'engine_id' => $engine->id, 'log_date' => '2026-12-12', 'status' => LogsheetStatus::Submitted]);
        }

        $koordinatorLangara = $this->userWithRole(RoleName::KoordinatorOperasi, $langara);
        $tlOphar = $this->userWithRole(RoleName::TeamLeaderOphar, $langara);
        $tlOperasiWuaWua = $this->userWithRole(RoleName::TeamLeaderOperasi, $wuaWua);
        // Even a TL Operasi who can open Langara (another assignment there) is not its approver.
        $tlOperasiWithUlView = $this->userWithRole(RoleName::TeamLeaderOperasi, $wuaWua);
        $tlOperasiWithUlView->assignRole(RoleName::Operator, $langara);
        app(AccessControl::class)->forget($tlOperasiWithUlView);
        $this->assertTrue($tlOperasiWithUlView->fresh()->canAccessUnit($langara->id));

        $this->actingAs($koordinatorLangara)->post(route('operator.logsheet.review'), ['unit_id' => $langara->id, 'log_date' => '2026-12-12'])->assertSessionHasNoErrors();

        foreach ([$tlOperasiWuaWua, $tlOperasiWithUlView->fresh()] as $notTheApprover) {
            $this->actingAs($notTheApprover)->get(route('approvals.index'))
                ->assertInertia(fn ($page) => $page->where('logsheet_reviews', fn ($items): bool => collect($items)->doesntContain('unit_id', $langara->id)));
            $this->actingAs($notTheApprover)->post(route('operator.logsheet.review'), ['unit_id' => $langara->id, 'log_date' => '2026-12-12'])
                ->assertSessionHasErrors('log_date');
            $this->assertFalse(app(LogsheetDailyReview::class)->status($langara, '2026-12-12', $notTheApprover)['can_review']);
        }
        $this->assertNull(OperatorLogsheetReview::query()->where('unit_id', $langara->id)->value('tl_reviewed_at'));

        // The TL Ophar of Langara sees it as "TL Ophar" and approves it.
        $this->actingAs($tlOphar)->get(route('approvals.index'))
            ->assertInertia(fn ($page) => $page->has('logsheet_reviews', 1)
                ->where('logsheet_reviews.0.unit_id', $langara->id)
                ->where('logsheet_reviews.0.tl_label', 'TL Ophar'));
        $this->actingAs($tlOphar)->get(route('operator.logsheet.index', ['unit_id' => $langara->id, 'engine_id' => $langaraEngine->id, 'log_date' => '2026-12-12']))
            ->assertInertia(fn ($page) => $page
                ->where('daily_review.can_review', true)
                ->where('daily_review.tl_label', 'TL Ophar')
                ->where('review_table.tl_label', 'TL Ophar')
                ->where('review_table.rows.0.can_review', true));
        $this->actingAs($tlOphar)->post(route('operator.logsheet.review'), ['unit_id' => $langara->id, 'log_date' => '2026-12-12'])
            ->assertSessionHasNoErrors();
        $this->assertSame($tlOphar->id, OperatorLogsheetReview::query()->where('unit_id', $langara->id)->value('tl_user_id'));

        // The TL Operasi still approves its own PLTD Wua-Wua, labelled "TL Operasi".
        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $wuaWua))->post(route('operator.logsheet.review'), ['unit_id' => $wuaWua->id, 'log_date' => '2026-12-12'])->assertSessionHasNoErrors();
        $this->assertSame('TL Operasi', app(LogsheetDailyReview::class)->status($wuaWua, '2026-12-12', $tlOperasiWuaWua)['tl_label']);
        $this->actingAs($tlOperasiWuaWua)->post(route('operator.logsheet.review'), ['unit_id' => $wuaWua->id, 'log_date' => '2026-12-12'])
            ->assertSessionHasNoErrors();
        $this->assertSame($tlOperasiWuaWua->id, OperatorLogsheetReview::query()->where('unit_id', $wuaWua->id)->value('tl_user_id'));
    }

    private function logsheet(string $date): void
    {
        OperatorLogsheet::query()->create(['unit_id' => $this->unit->id, 'engine_id' => $this->engine->id, 'log_date' => $date, 'status' => LogsheetStatus::Draft]);
    }
}
