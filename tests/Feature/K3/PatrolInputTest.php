<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\K3PatrolEvidence;
use App\Models\PatrolLocation;
use App\Models\SecurityPatrol;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class PatrolInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seedAccessControl();
    }

    public function test_a_role_without_k3_permission_is_forbidden(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Operator, Unit::factory()->create()))
            ->get(route('k3.input.patrol.index'))
            ->assertForbidden();
    }

    public function test_tl_sees_a_row_per_patrol_location_with_day_columns(): void
    {
        $unit = Unit::factory()->create();
        PatrolLocation::factory()->forUnit($unit)->count(2)->create();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))
            ->get(route('k3.input.patrol.index', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('k3/input/patrol/index')
                ->where('days', 31)
                ->has('rows', 2),
            );
    }

    public function test_saving_stores_a_scan_count_per_location_and_day(): void
    {
        $unit = Unit::factory()->create();
        $location = PatrolLocation::factory()->forUnit($unit)->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $save = fn (array $data) => $this->actingAs($user)->post(route('k3.input.patrol.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'rows' => [['location_id' => $location->id, 'days' => ['1' => '3', '2' => '0', '5' => '2']]],
            ...$data,
        ]);

        // The month needs a foto patroli (user, 2026-12-28).
        $save([])->assertSessionHasErrors('evidence_files');
        $this->assertSame(0, SecurityPatrol::query()->count());
        $save(['evidence_files' => [UploadedFile::fake()->image('patroli.jpg')]])->assertRedirect()->assertSessionHasNoErrors();
        $save(['keep_evidence' => []])->assertSessionHasErrors('evidence_files');
        $this->assertSame(1, K3PatrolEvidence::query()->count());

        // Saved without a photo before the rule: savable until a new scan is added.
        K3PatrolEvidence::query()->delete();
        $save([])->assertSessionHasNoErrors();
        $save(['rows' => [['location_id' => $location->id, 'days' => ['1' => '3', '5' => '2', '6' => '1']]]])->assertSessionHasErrors('evidence_files');

        // Positive counts are stored; a zero is not.
        $this->assertSame(2, SecurityPatrol::query()->where('patrol_location_id', $location->id)->count());

        $first = SecurityPatrol::query()->where('patrol_location_id', $location->id)->where('total_scan', 3)->firstOrFail();
        $this->assertSame('2026-08-01', $first->patrol_date->toDateString());

        $fifth = SecurityPatrol::query()->where('patrol_location_id', $location->id)->where('total_scan', 2)->firstOrFail();
        $this->assertSame('2026-08-05', $fifth->patrol_date->toDateString());
    }

    public function test_a_user_cannot_save_for_a_foreign_unit(): void
    {
        $ownUnit = Unit::factory()->create();
        $foreignUnit = Unit::factory()->create();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $ownUnit))
            ->post(route('k3.input.patrol.store'), [
                'unit_id' => $foreignUnit->id, 'month' => 8, 'year' => 2026, 'rows' => [],
            ])
            ->assertForbidden();
    }

    public function test_the_table_edits_adds_and_removes_patrol_locations(): void
    {
        $unit = Unit::factory()->create();
        $edited = PatrolLocation::factory()->forUnit($unit)->create(['code' => 'POA1', 'name' => 'Gerbang']);
        $removed = PatrolLocation::factory()->forUnit($unit)->create(['code' => 'POA2', 'name' => 'Gudang']);
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $scan = fn (string $date): SecurityPatrol => SecurityPatrol::query()->create([
            'unit_id' => $unit->id, 'patrol_location_id' => $removed->id, 'patrol_date' => $date, 'total_scan' => 3,
        ]);
        $july = $scan('2026-07-10');
        $scan('2026-08-10');

        $this->actingAs($user)->post(route('k3.input.patrol.store'), [
            'unit_id' => $unit->id, 'month' => 8, 'year' => 2026,
            'removed' => [$removed->id],
            'rows' => [
                ['location_id' => $edited->id, 'code' => 'POA1', 'name' => 'Gerbang Utama', 'days' => ['1' => 2]],
                ['location_id' => null, 'code' => 'POA9', 'name' => 'Intake', 'days' => ['2' => 4]],
                ['location_id' => null, 'code' => '', 'name' => '', 'days' => ['3' => 1]],
            ],
            'evidence_files' => [UploadedFile::fake()->image('patroli.jpg')],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Gerbang Utama', $edited->fresh()->name);
        $this->assertFalse($removed->fresh()->is_active);
        $this->assertNotNull($july->fresh());
        $this->assertSame(0, SecurityPatrol::query()->where('patrol_location_id', $removed->id)->whereMonth('patrol_date', 8)->count());

        $new = PatrolLocation::query()->where('unit_id', $unit->id)->where('code', 'POA9')->firstOrFail();
        $this->assertSame('Intake', $new->name);
        $this->assertSame(4, (int) SecurityPatrol::query()->where('patrol_location_id', $new->id)->value('total_scan'));
        $this->assertSame(3, PatrolLocation::query()->where('unit_id', $unit->id)->count());
    }
}
