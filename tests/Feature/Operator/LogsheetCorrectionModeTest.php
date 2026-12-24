<?php

namespace Tests\Feature\Operator;

use App\Enums\RoleName;
use App\Models\ActivityLog;
use App\Models\LogsheetParameter;
use App\Models\LogsheetTemplate;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operator\LogsheetCorrectionMode;
use Database\Seeders\LogsheetParameterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Mode koreksi opened by the Super Admin counts for every unit (user, 2026-12-24).
 */
class LogsheetCorrectionModeTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    /** A past day: every hour of it is locked for an operator. */
    private const DAY = '2026-08-10';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->seed(LogsheetParameterSeeder::class);
        $this->travelTo(Carbon::parse('2026-08-11 08:00', 'Asia/Makassar'));
        app(LogsheetCorrectionMode::class)->close();
    }

    protected function tearDown(): void
    {
        app(LogsheetCorrectionMode::class)->close();

        parent::tearDown();
    }

    /**
     * @return array{unit_id: int, engine_id: int, log_date: string}
     */
    private function sheetOf(Unit $unit): array
    {
        $engine = Machine::factory()->create(['unit_id' => $unit->id, 'is_active' => true]);

        return ['unit_id' => $unit->id, 'engine_id' => $engine->id, 'log_date' => self::DAY];
    }

    private function loadKey(): string
    {
        return 'p_'.LogsheetParameter::query()->ofTemplate(LogsheetTemplate::default())->where('code', 'LOAD')->value('id');
    }

    private function toggle(User $user, bool $open): void
    {
        $this->actingAs($user)->put(route('operator.logsheet.correction'), ['open' => $open])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_operators_of_every_unit_correct_locked_hours_only_while_it_is_open(): void
    {
        $load = $this->loadKey();
        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $teams = array_map(function (): array {
            $unit = Unit::factory()->create();

            return [$this->userWithRole(RoleName::Operator, $unit), $this->sheetOf($unit)];
        }, range(1, 2));

        $refused = function () use ($teams, $load): void {
            foreach ($teams as [$operator, $sheet]) {
                $this->actingAs($operator)->post(route('operator.logsheet.store'), $sheet + ['time_slot' => '03:00', 'values' => [$load => '999']])
                    ->assertSessionHasErrors('time_slot');
                $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $sheet + ['sheet' => ['04:00' => [$load => '999']]])
                    ->assertSessionHasErrors('sheet');
            }
        };

        $refused();
        $this->assertSame(0, OperatorLogsheet::query()->count());

        $this->toggle($superAdmin, true);
        foreach ($teams as [$operator, $sheet]) {
            $this->actingAs($operator)->get(route('operator.logsheet.index', $sheet))->assertInertia(fn ($page) => $page
                ->where('can_write', true)->where('can_correct', false)->has('locked_slots', 24)
                ->where('correction_mode', [
                    'open' => true, 'opened_by' => $superAdmin->name, 'opened_at' => '11/08/2026 08:00', 'can_toggle' => false,
                ]));
            // One hour (the phone) and several hours with their own status (the desktop table).
            $this->actingAs($operator)->post(route('operator.logsheet.store'), $sheet + ['time_slot' => '03:00', 'values' => [$load => '100']])
                ->assertSessionHasNoErrors();
            $this->actingAs($operator)->post(route('operator.logsheet.sheet'), $sheet + [
                'sheet' => ['02:00' => [], '04:00' => [$load => '110']], 'statuses' => ['02:00' => 'FO', '04:00' => 'OPS'],
            ])->assertSessionHasNoErrors();

            $saved = OperatorLogsheet::query()->where('engine_id', $sheet['engine_id'])->sole();
            $this->assertSame(['03:00' => 100.0, '04:00' => 110.0], $saved->readings()->orderBy('time_slot')->pluck('value', 'time_slot')->map(fn ($value): float => (float) $value)->all());
            $this->assertSame('FO', $saved->slot_statuses['02:00']);
        }

        // It opens hours, not units: another unit's logsheet stays out of reach.
        $this->actingAs($teams[0][0])->post(route('operator.logsheet.store'), $teams[1][1] + ['time_slot' => '06:00', 'values' => [$load => '1']])->assertForbidden();

        $this->toggle($superAdmin, false);
        $refused();
        $this->actingAs($teams[0][0])->get(route('operator.logsheet.index', $teams[0][1]))
            ->assertInertia(fn ($page) => $page->where('correction_mode.open', false)->where('correction_mode.opened_by', null));
        $this->assertSame(4, OperatorLogsheet::query()->withCount('readings')->get()->sum('readings_count'));
    }

    public function test_only_the_super_admin_opens_and_closes_it(): void
    {
        $unit = Unit::factory()->create();
        $sheet = $this->sheetOf($unit);
        $mode = app(LogsheetCorrectionMode::class);

        foreach ([RoleName::Operator, RoleName::TeamLeaderOperasi, RoleName::KoordinatorOperasi, RoleName::ProjectLeaderOperasi, RoleName::ManagerUp] as $role) {
            $user = $this->userWithRole($role, $role === RoleName::ManagerUp ? null : $unit);
            $this->actingAs($user)->put(route('operator.logsheet.correction'), ['open' => true])->assertForbidden();
            $this->assertFalse($mode->isOpen(), $role->value);
        }

        $superAdmin = $this->userWithRole(RoleName::SuperAdmin);
        $this->actingAs($superAdmin)->get(route('operator.logsheet.index', $sheet))
            ->assertInertia(fn ($page) => $page->where('correction_mode.open', false)->where('correction_mode.can_toggle', true));
        $this->actingAs($superAdmin)->put(route('operator.logsheet.correction'), [])->assertSessionHasErrors('open');
        $this->toggle($superAdmin, true);

        // A role that only watches still cannot write.
        $this->actingAs($this->userWithRole(RoleName::ManagerUp))->post(route('operator.logsheet.store'), $sheet + ['time_slot' => '01:00', 'values' => []])->assertForbidden();
        $this->actingAs($this->userWithRole(RoleName::Operator, $unit))->put(route('operator.logsheet.correction'), ['open' => false])->assertForbidden();
        $this->assertTrue($mode->isOpen());
    }

    public function test_opening_it_again_keeps_who_opened_it_and_is_logged_once(): void
    {
        $first = $this->userWithRole(RoleName::SuperAdmin);
        $this->toggle($first, true);
        $this->travel(2)->hours();
        $this->toggle($this->userWithRole(RoleName::SuperAdmin), true);

        $this->assertSame(['open' => true, 'opened_by' => $first->name, 'opened_at' => '11/08/2026 08:00'], app(LogsheetCorrectionMode::class)->state());

        $this->toggle($first, false);
        $this->toggle($first, false);
        $this->assertSame(
            ['Membuka mode koreksi Logsheet Operator untuk semua unit', 'Menutup mode koreksi Logsheet Operator untuk semua unit'],
            ActivityLog::query()->where('description', 'like', '%mode koreksi%')->orderBy('id')->pluck('description')->all(),
        );
    }
}
