<?php

namespace Tests\Feature\Operator;

use App\Enums\LogsheetStatus;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Models\Employee;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class LogsheetTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->seed(LogsheetParameterSeeder::class);
        // Hours lock 90 min (1 hour 30 min) after their time (WITA): the tests start at 00:30 on the day they fill.
        $this->travelTo(Carbon::parse('2026-08-10 00:30', 'Asia/Makassar'));
    }

    private function engineForUnit(Unit $unit): Machine
    {
        return Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true]);
    }

    public function test_a_role_without_logsheet_permission_is_forbidden(): void
    {
        $this->actingAs($this->userWithRole(RoleName::SiteLeader, Unit::factory()->create()))
            ->get(route('operator.logsheet.index'))
            ->assertForbidden();
    }

    public function test_the_operators_access_to_operasi_input_follows_its_page_permission(): void
    {
        $user = $this->userWithRole(RoleName::Operator, Unit::factory()->create());

        // No Pengusahaan Operasi for the operator for now; the Berita Acara stays with TL & Staf.
        $this->actingAs($user)->get(route('operasi.pengusahaan.daily-report.index'))->assertForbidden();
        $this->actingAs($user)->get(route('operasi.pengusahaan.berita-acara.index'))->assertForbidden();

        $this->actingAs($user)->get(route('operasi.input.kondisi-abnormal.index'))->assertOk();

        // Withdrawn in Role & Akses: the page closes again.
        Role::query()->where('name', RoleName::Operator->value)->sole()
            ->permissions()->detach(Permission::query()->where('name', 'operasi.lapangan.kondisi_abnormal')->value('id'));
        $user->forgetAccessCache();

        $this->actingAs($user->fresh())->get(route('operasi.input.kondisi-abnormal.index'))->assertForbidden();
        $this->actingAs($user->fresh())->get(route('operasi.input.permit-to-work.index'))->assertOk();
    }

    public function test_the_operator_sees_the_logsheet_grid(): void
    {
        $unit = Unit::factory()->create();
        $engine = $this->engineForUnit($unit);

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->get(route('operator.logsheet.index', ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operator/logsheet/index')
                ->where('can_write', true)
                ->where('is_submitted', false)
                ->has('parameters', 22)
                // Hourly slots only (no half-hour slots since 2026-12-21) = 24 rows.
                ->has('rows', 24)
                ->where('rows.17.time_slot', '18:00'),
            );
    }

    public function test_the_operator_saves_one_time_slot_with_a_shift(): void
    {
        $unit = Unit::factory()->create();
        $engine = $this->engineForUnit($unit);
        $paramId = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->value('id');
        $operator = $this->userWithRole(RoleName::Operator, $unit);

        $this->actingAs($operator)->post(route('operator.logsheet.store'), [
            'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10',
            'shift' => 'A', 'time_slot' => '01:00', 'values' => ['p_'.$paramId => '250'],
        ])->assertRedirect();

        $logsheet = OperatorLogsheet::query()->where('engine_id', $engine->id)->firstOrFail();
        $this->assertSame(LogsheetStatus::Draft, $logsheet->status);
        $this->assertSame('A', $logsheet->shift);
        $this->assertSame(1, $logsheet->readings()->count());
        $this->assertSame('01:00', substr((string) $logsheet->readings()->first()->time_slot, 0, 5));

        // Saving another slot adds a row; re-saving the first slot overwrites it.
        $this->actingAs($operator)->post(route('operator.logsheet.store'), [
            'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10',
            'time_slot' => '02:00', 'values' => ['p_'.$paramId => '300'],
        ])->assertRedirect();
        $this->actingAs($operator)->post(route('operator.logsheet.store'), [
            'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10',
            'time_slot' => '01:00', 'values' => ['p_'.$paramId => '260'],
        ])->assertRedirect();

        $this->assertSame(2, $logsheet->fresh()->readings()->count());
        $this->assertEqualsWithDelta(260.0, (float) $logsheet->readings()->where('time_slot', '01:00')->value('value'), 0.0001);
    }

    public function test_the_desktop_sheet_saves_several_hours_at_once(): void
    {
        $unit = Unit::factory()->create();
        $engine = $this->engineForUnit($unit);
        $load = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->value('id');
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $period = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10'];

        $this->actingAs($operator)->post(route('operator.logsheet.store'), $period + ['time_slot' => '03:00', 'values' => ['p_'.$load => '100']]);

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['shift' => 'B', 'sheet' => [
            '01:00' => ['p_'.$load => '250'],
            '02:00' => ['p_'.$load => '300'],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $logsheet = OperatorLogsheet::query()->where('engine_id', $engine->id)->sole();
        $this->assertSame('B', $logsheet->shift);
        // The hours sent are saved; an hour not sent (03:00) is kept.
        $this->assertSame(3, $logsheet->readings()->count());

        // Clearing an hour's cells empties that hour.
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['sheet' => ['02:00' => ['p_'.$load => '']]])->assertSessionHasNoErrors();
        $this->assertSame(2, $logsheet->readings()->count());

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['sheet' => ['01:00' => ['p_'.$load => 'abc']]])
            ->assertSessionHasErrors('sheet.01:00.p_'.$load);
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['sheet' => ['25:00' => ['p_'.$load => '1']]])->assertStatus(422);
        $this->actingAs($this->userWithRole(RoleName::SiteLeader, $unit))->post(route('operator.logsheet.sheet'), $period + ['sheet' => ['01:00' => []]])->assertForbidden();
    }

    public function test_a_new_sheet_takes_the_operators_regu_as_its_shift(): void
    {
        $unit = Unit::factory()->create();
        $engine = $this->engineForUnit($unit);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        Employee::factory()->create(['user_id' => $operator->id, 'unit_id' => $unit->id, 'regu' => 'b', 'is_active' => true]);
        $query = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10'];

        $this->actingAs($operator)->get(route('operator.logsheet.index', $query))
            ->assertInertia(fn ($page) => $page->where('header.shift', 'B'));

        // An account without an employee record (or a regu outside A–D) picks the shift itself.
        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))->get(route('operator.logsheet.index', $query))
            ->assertInertia(fn ($page) => $page->where('header.shift', null));
    }

    public function test_operator_only_sees_machines_of_their_own_unit(): void
    {
        $poasia = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $ownMachine = Machine::factory()->create(['unit_id' => $poasia->id, 'is_active' => true, 'name' => 'Cummins #1']);

        $otherUnit = Unit::factory()->create(['name' => 'PLTD Bau-Bau']);
        Machine::factory()->create(['unit_id' => $otherUnit->id, 'is_active' => true, 'name' => 'MAK #1']);

        $this->actingAs($this->userWithRole(RoleName::Operator, $poasia))
            ->get(route('operator.logsheet.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                // Only the operator's own unit and its machines are offered.
                ->has('options.units', 1)
                ->has('options.machines', 1)
                ->where('options.machines.0.id', $ownMachine->id),
            );
    }

    /**
     * The Super Admin phone shell picks the unit with ReviewPeriodBar (`unit_id`):
     * the Logsheet must follow it instead of staying on the first unit by name.
     */
    public function test_the_super_admin_reviews_the_logsheet_of_the_unit_picked_in_the_review_bar(): void
    {
        $bauBau = Unit::factory()->create(['name' => 'PLTD Bau-Bau']);
        Machine::factory()->create(['unit_id' => $bauBau->id, 'is_active' => true, 'name' => 'MAK #1']);
        $poasia = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $poasiaMachine = Machine::factory()->create(['unit_id' => $poasia->id, 'is_active' => true, 'name' => 'Cummins #1']);

        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);

        $this->actingAs($superAdmin)
            ->get(route('operator.logsheet.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.unit_id', $bauBau->id)
                ->where('reviewUnits', fn ($units): bool => collect($units)->pluck('id')->contains($poasia->id)),
            );

        $this->actingAs($superAdmin)
            ->get(route('operator.logsheet.index', ['unit_id' => $poasia->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.unit_id', $poasia->id)
                ->where('filters.engine_id', $poasiaMachine->id)
                ->has('options.machines', 1)
                ->where('options.machines.0.id', $poasiaMachine->id),
            );
    }

    public function test_an_invalid_shift_is_rejected(): void
    {
        $unit = Unit::factory()->create();
        $engine = $this->engineForUnit($unit);

        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))
            ->post(route('operator.logsheet.store'), [
                'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10',
                'shift' => 'Pagi', 'time_slot' => '01:00', 'values' => [],
            ])
            ->assertSessionHasErrors('shift');
    }

    public function test_a_previously_sent_sheet_stays_editable(): void
    {
        $unit = Unit::factory()->create();
        $engine = $this->engineForUnit($unit);
        $operator = $this->userWithRole(RoleName::Operator, $unit);

        // A sheet sent with the former "Kirim" button no longer locks the operator out.
        OperatorLogsheet::query()->create([
            'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10',
            'status' => LogsheetStatus::Submitted, 'submitted_at' => now(), 'input_by' => $operator->id,
        ]);

        $this->actingAs($operator)
            ->get(route('operator.logsheet.index', ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10']))
            ->assertInertia(fn ($page) => $page->where('can_write', true));

        $this->actingAs($operator)->post(route('operator.logsheet.store'), [
            'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10', 'time_slot' => '01:00', 'values' => [],
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_hours_past_their_time_are_locked(): void
    {
        $unit = Unit::factory()->create();
        $engine = $this->engineForUnit($unit);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $load = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->value('id');
        $period = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10'];

        // 05:10 WITA: 01:00–03:00 are over (+90 min); 03:00 locks at 04:30, 04:00 locks at 05:30, 05:00 at 06:30.
        $this->travelTo(Carbon::parse('2026-08-10 05:10', 'Asia/Makassar'));
        $this->actingAs($operator)->get(route('operator.logsheet.index', $period))
            ->assertInertia(fn ($page) => $page->where('locked_slots', ['01:00', '02:00', '03:00'])->where('lock_after_minutes', 90));

        $this->actingAs($operator)->post(route('operator.logsheet.store'), $period + ['time_slot' => '03:00', 'values' => ['p_'.$load => '100']])
            ->assertSessionHasErrors('time_slot');
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $period + ['time_slot' => '04:00', 'values' => ['p_'.$load => '100']])
            ->assertSessionHasNoErrors();

        // At 05:29 WITA (1h 29m after 04:00), 04:00 is still open.
        $this->travelTo(Carbon::parse('2026-08-10 05:29', 'Asia/Makassar'));
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $period + ['time_slot' => '04:00', 'values' => ['p_'.$load => '105']])
            ->assertSessionHasNoErrors();

        // At 05:30 WITA (exact +90 min), 04:00 is locked while 05:00 stays open.
        $this->travelTo(Carbon::parse('2026-08-10 05:30', 'Asia/Makassar'));
        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['sheet' => ['04:00' => ['p_'.$load => '100'], '05:00' => ['p_'.$load => '110']]])
            ->assertSessionHasErrors('sheet');
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $period + ['time_slot' => '04:00', 'values' => ['p_'.$load => '100']])
            ->assertSessionHasErrors('time_slot');

        $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $period + ['sheet' => ['05:00' => ['p_'.$load => '110']]])->assertSessionHasNoErrors();
        $this->assertSame(2, OperatorLogsheet::query()->sole()->readings()->count());

        // A past day is locked whole for the operator.
        $this->travelTo(Carbon::parse('2026-08-11 08:00', 'Asia/Makassar'));
        $this->actingAs($operator)->get(route('operator.logsheet.index', $period))->assertInertia(fn ($page) => $page->has('locked_slots', 24)->where('can_correct', false));

        // TL Operasi, TL Ophar, Project Leader (and Super Admin) open locked hours to correct them (user, 2026-11-24);
        // Koordinator Operasi too since 2026-12-05.
        foreach ([RoleName::TeamLeaderOperasi, RoleName::TeamLeaderOphar, RoleName::ProjectLeaderOperasi, RoleName::KoordinatorOperasi] as $i => $role) {
            $corrector = $this->userWithRole($role, $unit);
            $this->actingAs($corrector)->get(route('operator.logsheet.index', $period))
                ->assertInertia(fn ($page) => $page->where('can_write', true)->where('can_correct', true)
                    // The page still shows the hours locked; "Buka Akses Koreksi" opens them (user, 2026-12-05).
                    ->has('locked_slots', 24));
            $this->actingAs($corrector)->post(route('operator.logsheet.store'), $period + ['time_slot' => '03:00', 'values' => ['p_'.$load => (string) (100 + $i)]])
                ->assertSessionHasNoErrors();
        }
        $this->assertSame('103', rtrim(rtrim((string) OperatorLogsheet::query()->sole()->readings()->where('time_slot', '03:00')->value('value'), '0'), '.'));
        $this->actingAs($this->userWithRole(RoleName::SuperAdmin))->post(route('operator.logsheet.store'), $period + ['time_slot' => '03:00', 'values' => ['p_'.$load => '100']])
            ->assertSessionHasNoErrors();

        // The operator (no correction permission) still cannot write a locked hour.
        $this->actingAs($operator)->post(route('operator.logsheet.store'), $period + ['time_slot' => '03:00', 'values' => ['p_'.$load => '999']])
            ->assertSessionHasErrors('time_slot');
        $this->assertSame(100.0, (float) OperatorLogsheet::query()->sole()->readings()->where('time_slot', '03:00')->value('value'));
    }

    public function test_a_view_only_role_can_view_but_not_write(): void
    {
        $unit = Unit::factory()->create();
        $engine = $this->engineForUnit($unit);

        // Koordinator Operasi corrects since 2026-12-05; Manager UP still only watches.
        $this->actingAs($this->userWithRole(RoleName::ManagerUp))
            ->get(route('operator.logsheet.index', ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can_write', false));

        $this->actingAs($this->userWithRole(RoleName::ManagerUp))
            ->post(route('operator.logsheet.store'), [
                'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10', 'time_slot' => '01:00', 'values' => [],
            ])
            ->assertForbidden();
    }

    public function test_an_operator_cannot_save_for_a_foreign_unit(): void
    {
        $ownUnit = Unit::factory()->create();
        $foreignUnit = Unit::factory()->create();
        $foreignEngine = $this->engineForUnit($foreignUnit);

        $this->actingAs($this->userWithRole(RoleName::Operator, $ownUnit))
            ->post(route('operator.logsheet.store'), [
                'unit_id' => $foreignUnit->id, 'engine_id' => $foreignEngine->id, 'log_date' => '2026-08-10', 'time_slot' => '01:00', 'values' => [],
            ])
            ->assertForbidden();
    }

    public function test_the_logsheet_pdf_prints_the_day_sheet(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia']);
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Cummins #6']);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $parameter = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('is_active', true)->orderBy('sort_order')->firstOrFail();

        $this->actingAs($operator)->post(route('operator.logsheet.store'), [
            'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10',
            'shift' => 'A', 'time_slot' => '01:00', 'values' => ['p_'.$parameter->id => '250.5'],
        ])->assertRedirect();

        $query = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10'];
        $this->actingAs($operator)->get(route('operator.logsheet.pdf', $query))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $view = $this->actingAs($operator)->get(route('operator.logsheet.index', $query))->viewData('page');
        $this->assertSame('250.5', $view['props']['rows'][0]['values']['p_'.$parameter->id]);

        $foreign = Machine::factory()->create(['is_active' => true]);
        $this->actingAs($operator)->get(route('operator.logsheet.pdf', ['unit_id' => $foreign->unit_id, 'engine_id' => $foreign->id, 'log_date' => '2026-08-10']))->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::SiteLeader, $unit))->get(route('operator.logsheet.pdf', $query))->assertForbidden();
    }

    public function test_koordinator_tl_operasi_and_tl_ophar_can_view_operator_logsheet_results_and_pdf(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Poasia', 'is_active' => true]);
        $engine = $this->engineForUnit($unit);
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $parameter = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->firstOrFail();

        $this->actingAs($operator)->post(route('operator.logsheet.store'), [
            'unit_id' => $unit->id,
            'engine_id' => $engine->id,
            'log_date' => '2026-08-10',
            'shift' => 'A',
            'time_slot' => '01:00',
            'values' => ['p_'.$parameter->id => '345.5'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $query = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => '2026-08-10'];

        // Koordinator Operasi: views the operator logsheet & PDF and, since 2026-12-05,
        // opens late / locked hours to correct them (Mode koreksi).
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $this->actingAs($koordinator)->get(route('operator.logsheet.index', $query))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('can_write', true)
                ->where('can_correct', true)
                ->has('locked_slots')
                ->where('header.shift', 'A')
                ->where('header.input_by_name', $operator->name)
                ->where('rows.0.values.p_'.$parameter->id, '345.5')
                ->where('rows.0.filled', true),
            );
        $this->actingAs($koordinator)->get(route('operator.logsheet.pdf', $query))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // TL Operasi & TL Ophar: view results + PDF + correction mode.
        foreach ([RoleName::TeamLeaderOperasi, RoleName::TeamLeaderOphar] as $role) {
            $leader = $this->userWithRole($role, $unit);
            $this->actingAs($leader)->get(route('operator.logsheet.index', $query))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('can_write', true)
                    ->where('can_correct', true)
                    ->where('header.input_by_name', $operator->name)
                    ->where('rows.0.values.p_'.$parameter->id, '345.5'),
                );
            $this->actingAs($leader)->get(route('operator.logsheet.pdf', $query))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');
        }

        // Foreign unit remains scoped out on index and forbidden on PDF/store.
        $otherUnit = Unit::factory()->create(['is_active' => true]);
        $otherEngine = $this->engineForUnit($otherUnit);
        $this->actingAs($koordinator)
            ->get(route('operator.logsheet.index', ['unit_id' => $otherUnit->id, 'engine_id' => $otherEngine->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('filters.unit_id', $unit->id)->has('options.units', 1));
        $this->actingAs($koordinator)
            ->get(route('operator.logsheet.pdf', ['unit_id' => $otherUnit->id, 'engine_id' => $otherEngine->id]))
            ->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::TeamLeaderOperasi, $unit))
            ->get(route('operator.logsheet.pdf', ['unit_id' => $otherUnit->id, 'engine_id' => $otherEngine->id]))
            ->assertForbidden();

        // Migration restores operator.logsheet.view cleanly if detached without stripping other permissions.
        $viewPermission = Permission::query()->where('name', 'operator.logsheet.view')->firstOrFail();
        $koordinatorRole = Role::query()->where('name', RoleName::KoordinatorOperasi->value)->firstOrFail();
        $koordinatorRole->permissions()->detach($viewPermission->id);
        $koordinator->forgetAccessCache();
        $this->actingAs($koordinator->fresh())->get(route('operator.logsheet.index', $query))->assertForbidden();

        $migration = require database_path('migrations/2026_12_02_173000_ensure_operator_logsheet_view_for_operasi_leaders.php');
        $migration->up();
        $koordinator->forgetAccessCache();

        $this->actingAs($koordinator->fresh())->get(route('operator.logsheet.index', $query))->assertOk();
    }

    public function test_super_admin_tl_operasi_and_koordinator_operasi_open_review_mode_for_operating_and_stopped_machines(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Bau-Bau', 'is_active' => true]);
        $opsMachine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Mesin 01 OPS']);
        $foMachine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Mesin 02 FO']);
        Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Mesin 03 Kosong']);

        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $loadId = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->value('id');
        $today = '2026-08-10';

        // Operator records OPS reading on Mesin 01 OPS and marks Mesin 02 FO as non-operating (FO with reason).
        $this->actingAs($operator)->post(route('operator.logsheet.store'), [
            'unit_id' => $unit->id,
            'engine_id' => $opsMachine->id,
            'log_date' => $today,
            'shift' => 'A',
            'time_slot' => '01:00',
            'values' => ['p_'.$loadId => '420'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($operator)->post(route('operator.logsheet.status'), [
            'unit_id' => $unit->id,
            'engine_id' => $foMachine->id,
            'log_date' => $today,
            'machine_status' => 'FO',
            'machine_status_note' => 'Trip proteksi overspeed',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $query = ['unit_id' => $unit->id, 'engine_id' => $opsMachine->id, 'log_date' => $today];

        foreach ([
            $this->userWithRole(RoleName::SuperAdmin),
            $this->userWithRole(RoleName::TeamLeaderOperasi, $unit),
            $this->userWithRole(RoleName::TeamLeaderOphar, $unit),
            $this->userWithRole(RoleName::KoordinatorOperasi, $unit),
            $this->userWithRole(RoleName::ProjectLeaderOperasi, $unit),
        ] as $reviewer) {
            $this->actingAs($reviewer)->get(route('operator.logsheet.index', $query))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('review_mode', true)
                    ->where('status_required', false)
                    ->where('can_write', true)
                    ->where('can_correct', true)
                    ->whereNot('review_table', null)
                    ->has('machine_statuses', 3)
                    ->where('machine_statuses.0.name', 'Mesin 01 OPS')
                    ->where('machine_statuses.0.code', 'OPS')
                    ->where('machine_statuses.0.filled_slots', 1)
                    ->where('machine_statuses.0.peak_load', '420')
                    ->where('machine_statuses.0.input_by_name', $operator->name)
                    ->where('machine_statuses.1.name', 'Mesin 02 FO')
                    ->where('machine_statuses.1.code', 'FO')
                    ->where('machine_statuses.1.note', 'Trip proteksi overspeed')
                    ->where('machine_statuses.1.filled_slots', 0)
                    ->where('machine_statuses.2.name', 'Mesin 03 Kosong')
                    ->where('machine_statuses.2.code', null)
                    ->where('machine_statuses.2.filled_slots', 0));
        }

        // Operators keep the 2-step workflow (review_mode = false, status_required = true on today).
        $this->actingAs($operator)->get(route('operator.logsheet.index', $query))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('review_mode', false)
                ->where('review_table', null)
                ->where('status_required', true));
    }

    public function test_next_shift_operator_uses_their_own_regu_instead_of_previous_shifts_saved_shift(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $engine = $this->engineForUnit($unit);
        $loadId = LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->value('id');
        $today = '2026-08-10';
        $period = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => $today];

        $operatorB = $this->userWithRole(RoleName::Operator, $unit);
        Employee::factory()->create(['user_id' => $operatorB->id, 'unit_id' => $unit->id, 'regu' => 'B', 'is_active' => true]);

        $operatorA = $this->userWithRole(RoleName::Operator, $unit);
        Employee::factory()->create(['user_id' => $operatorA->id, 'unit_id' => $unit->id, 'regu' => 'A', 'is_active' => true]);

        // Shift B starts the day's logsheet by marking OPS and saving 01:00.
        $this->actingAs($operatorB)->post(route('operator.logsheet.status'), [
            'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => $today, 'machine_status' => 'OPS',
        ])->assertRedirect();

        $this->actingAs($operatorB)->post(route('operator.logsheet.store'), $period + [
            'time_slot' => '01:00', 'values' => ['p_'.$loadId => '250'],
        ])->assertRedirect();

        // Operator A opens the same machine later: header.shift shows last saved ('B'),
        // while header.operator_shift carries Operator A's assigned regu ('A').
        $this->actingAs($operatorA)->get(route('operator.logsheet.index', $period))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('header.shift', 'B')
                ->where('header.operator_shift', 'A')
                ->where('header.input_by_name', $operatorB->name),
            );

        // Saving without shift or with null falls back to Operator A's regu ('A').
        $this->actingAs($operatorA)->post(route('operator.logsheet.store'), $period + [
            'shift' => null, 'time_slot' => '02:00', 'values' => ['p_'.$loadId => '300'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $logsheet = OperatorLogsheet::query()->where('engine_id', $engine->id)->sole();
        $this->assertSame('A', $logsheet->shift);
        $this->assertSame($operatorA->id, $logsheet->input_by);

        // Updating status on the existing sheet by Operator B updates shift & input_by to B.
        $this->actingAs($operatorB)->post(route('operator.logsheet.status'), [
            'unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => $today, 'machine_status' => 'OPS',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $logsheet->refresh();
        $this->assertSame('B', $logsheet->shift);
        $this->assertSame($operatorB->id, $logsheet->input_by);
    }

    public function test_operator_regu_prefers_master_pegawai_over_stale_schedule_entry_and_supports_nip_fallback(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $engine = $this->engineForUnit($unit);
        $today = '2026-08-10';
        $query = ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => $today];

        // Employee moved to Regu A in Master Pegawai (Jadwal Shift), while historical entry still holds 'B'.
        $operator = $this->userWithRole(RoleName::Operator, $unit);
        $employee = Employee::factory()->create([
            'user_id' => $operator->id, 'unit_id' => $unit->id, 'regu' => 'A', 'is_active' => true,
        ]);
        $schedule = WorkSchedule::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'group_type' => ScheduleGroupType::Shift,
            'input_by' => $operator->id,
        ]);
        WorkScheduleEntry::query()->create([
            'work_schedule_id' => $schedule->id,
            'employee_id' => $employee->id,
            'work_date' => $today,
            'regu' => 'B',
        ]);

        $this->actingAs($operator)->get(route('operator.logsheet.index', $query))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('header.shift', 'A')
                ->where('header.operator_shift', 'A'),
            );

        // Account matched via employee_id == employees.nip when user_id is null.
        $nipOperator = $this->userWithRole(RoleName::Operator, $unit);
        $nipOperator->forceFill(['employee_id' => '99887766'])->save();
        Employee::factory()->create([
            'user_id' => null, 'nip' => '99887766', 'unit_id' => $unit->id, 'regu' => 'c', 'is_active' => true,
        ]);

        $this->actingAs($nipOperator)->get(route('operator.logsheet.index', $query))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('header.shift', 'C')
                ->where('header.operator_shift', 'C'),
            );
    }
}
