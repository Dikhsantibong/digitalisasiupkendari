<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\K3ActivityPlan;
use App\Models\K3ActivityType;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Time Frame K3L, Jadwal On Call, Jadwal Instruksi Kerja K3L, Jadwal Kegiatan
 * Rutin, Daftar Inventaris APD and Monitoring K3 were removed from the K3 menu
 * (user, 2026-12-05): old links land on their hub and the saved data is kept.
 */
class TimeFrameInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function removedMenus(): array
    {
        return [
            'time frame' => ['/k3/input/time-frame', '/k3/jadwal'],
            'on call' => ['/k3/jadwal/on-call', '/k3/jadwal'],
            'instruksi kerja k3l' => ['/k3/jadwal/instruksi-kerja', '/k3/jadwal'],
            'pekerjaan rutin 11 kit' => ['/k3/jadwal/pekerjaan-rutin', '/k3/jadwal'],
            'inventaris apd' => ['/k3/input/apd-inventory', '/k3/input'],
            'monitoring k3' => ['/k3/monitoring', '/k3/input'],
        ];
    }

    #[DataProvider('removedMenus')]
    public function test_a_removed_menu_redirects_to_its_hub(string $from, string $to): void
    {
        $unit = Unit::factory()->create();

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))
            ->get($from)
            ->assertRedirect($to);
    }

    public function test_the_removed_routes_are_no_longer_named(): void
    {
        foreach (['k3.input.time-frame.index', 'k3.input.time-frame.store', 'k3.jadwal.on-call.index', 'k3.jadwal.instruksi-kerja.index', 'k3.jadwal.pekerjaan-rutin.index', 'k3.jadwal.pekerjaan-rutin.store', 'k3.input.apd-inventory.index', 'k3.monitoring.index'] as $name) {
            $this->assertFalse(app('router')->has($name), $name);
        }
    }

    public function test_the_hubs_no_longer_link_the_removed_menus(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $jadwal = $this->actingAs($user)->get(route('k3.jadwal.index'))->assertOk();
        $input = $this->actingAs($user)->get(route('k3.input.index'))->assertOk();

        $this->assertStringNotContainsString('k3/jadwal/on-call', (string) $jadwal->getContent());
        $this->assertStringNotContainsString('k3/input/apd-inventory', (string) $input->getContent());
    }

    public function test_saved_time_frame_data_is_kept(): void
    {
        $unit = Unit::factory()->create();
        $type = K3ActivityType::factory()->forUnit($unit)->create();
        K3ActivityPlan::query()->create([
            'unit_id' => $unit->id,
            'k3_activity_type_id' => $type->id,
            'year' => 2026,
            'month' => 8,
            'plan_days' => ['1' => 'v'],
            'real_days' => ['1' => 'v'],
        ]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $unit))
            ->get('/k3/input/time-frame')
            ->assertRedirect('/k3/jadwal');

        $this->assertSame(1, K3ActivityPlan::query()->count());
    }
}
