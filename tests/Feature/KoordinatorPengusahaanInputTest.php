<?php

namespace Tests\Feature;

use App\Enums\MesinHarianJenis;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Machine;
use App\Models\OperasiMesinHarian;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\K3\K3PengusahaanReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The Koordinator Operasi, Pemeliharaan and K3 also fill the inputs of Akses 2
 * (user, 2026-12-29); the Berita Acara and the Formulir K3 stay with TL &
 * Staf. The Laporan per bidang is theirs to submit (user, 2026-12-30).
 */
class KoordinatorPengusahaanInputTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    /** The pages of the menu Berita Acara. */
    private const BERITA_ACARA = ['berita-acara', 'ba-fisik-pelumas', 'tug-pelumas', 'tug-bbm'];

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create(['is_active' => true]);
    }

    /**
     * @return array{unit_id: int, month: int, year: int}
     */
    private function period(?Unit $unit = null): array
    {
        return ['unit_id' => ($unit ?? $this->unit)->id, 'month' => 9, 'year' => 2026];
    }

    /**
     * The page keys behind `{module}.pengusahaan.{page}.{action}`.
     *
     * @return Collection<int, string>
     */
    private function pages(string $module, string $action): Collection
    {
        return collect(Route::getRoutes()->getRoutesByName())
            ->keys()
            ->filter(fn (string $name): bool => preg_match("/^{$module}\\.pengusahaan\\.[a-z0-9-]+\\.{$action}$/", $name) === 1)
            ->map(fn (string $name): string => explode('.', $name)[2])
            ->values();
    }

    public function test_the_koordinator_operasi_fills_every_input_operasi(): void
    {
        $machine = Machine::factory()->forUnit($this->unit)->create(['is_active' => true]);
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);
        $inputs = $this->pages('operasi', 'index')->diff(self::BERITA_ACARA);
        $this->assertGreaterThan(25, $inputs->count());

        $this->actingAs($koordinator)->get(route('operasi.pengusahaan.index', 'input'))->assertOk();
        foreach ($inputs as $page) {
            $this->actingAs($koordinator)->get(route("operasi.pengusahaan.{$page}.index", $this->period()))->assertOk();
        }

        // FJK Mesin too, which the operators do not get.
        $this->actingAs($koordinator)->get(route('operasi.pengusahaan.fjk.index', $this->period()))
            ->assertInertia(fn ($page) => $page->where('can_write', true));
        $this->actingAs($koordinator)->post(route('operasi.pengusahaan.tara-kalor.store'), $this->period() + [
            'readings' => [$machine->id => ['1' => 2618]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, OperasiMesinHarian::query()->where('unit_id', $this->unit->id)->where('jenis', MesinHarianJenis::TaraKalor)->count());
    }

    public function test_the_berita_acara_stay_with_tl_and_staf_while_the_laporan_operasi_opens(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->unit);

        $this->actingAs($koordinator)->get(route('operasi.pengusahaan.index', 'formulir'))->assertForbidden();
        $this->actingAs($koordinator)->get(route('operasi.pengusahaan.berita-acara.index', $this->period()))->assertForbidden();
        foreach (self::BERITA_ACARA as $page) {
            $this->actingAs($koordinator)->post(route("operasi.pengusahaan.{$page}.store"), $this->period())->assertForbidden();
        }
        $this->actingAs($koordinator)->get(route('operasi.laporan.pengusahaan.edit', $this->period()))
            ->assertOk()->assertInertia(fn ($page) => $page->where('can_write', true)->where('workflow.can.submit', true));
        $this->actingAs($koordinator)->post(route('operasi.laporan.pengusahaan.store'), $this->period() + ['format' => 'html', 'content_html' => '<p>x</p>'])
            ->assertRedirect()->assertSessionHasNoErrors();

        // Whoever wrote the BA Fisik Pelumas & TUG 9 before still does.
        foreach ([RoleName::StafOperasi, RoleName::ProjectLeaderOperasi] as $role) {
            $this->actingAs($this->userWithRole($role, $this->unit))->get(route('operasi.pengusahaan.tug-bbm.index', $this->period()))
                ->assertOk()->assertInertia(fn ($page) => $page->where('can_write', true));
        }
    }

    public function test_the_operators_switch_of_a_unit_does_not_close_the_inputs_to_its_koordinator(): void
    {
        $container = Unit::factory()->forServiceUnit($this->unit->serviceUnit)->create(['is_active' => true, 'operator_pengusahaan' => false]);
        $koordinator = $this->userWithRole(RoleName::KoordinatorOperasi, $container);

        $this->actingAs($koordinator)->get(route('operasi.pengusahaan.tara-kalor.index', $this->period($container)))
            ->assertOk()->assertInertia(fn ($page) => $page->where('can_write', true));
        $this->actingAs($koordinator)->post(route('operasi.pengusahaan.tara-kalor.store'), $this->period($container) + ['readings' => []])
            ->assertRedirect()->assertSessionHasNoErrors();

        // Another UL stays closed.
        $elsewhere = Unit::factory()->forServiceUnit(ServiceUnit::factory()->create())->create(['is_active' => true]);
        $this->actingAs($koordinator)->post(route('operasi.pengusahaan.tara-kalor.store'), $this->period($elsewhere) + ['readings' => []])->assertForbidden();
    }

    public function test_the_koordinator_k3_fills_every_input_k3_but_not_the_formulir(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);
        $inputs = $this->pages('k3', 'index')->diff(K3PengusahaanReport::FORMULIR);
        $this->assertCount(19, $inputs);

        $this->actingAs($koordinator)->get(route('k3.pengusahaan.index', 'input'))->assertOk();
        foreach ($inputs as $page) {
            $this->actingAs($koordinator)->get(route("k3.pengusahaan.{$page}.index", $this->period()))
                ->assertOk()->assertInertia(fn ($inertia) => $inertia->where('can_write', true));
        }

        $this->actingAs($koordinator)->post(route('k3.pengusahaan.time-frame.store'), $this->period() + ['rows' => [
            ['no_urut' => 1, 'uraian_pelaporan' => 'Inspeksi P3K', 'pic' => 'K3', 'rencana' => [13], 'realisasi' => [13], 'keterangan' => 'Selesai', 'sort_order' => 1],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('k3_pengusahaan_time_frames', ['unit_id' => $this->unit->id, 'month' => 9, 'uraian_pelaporan' => 'Inspeksi P3K']);
        $this->actingAs($koordinator)->get(route('k3.pengusahaan.pdf', ['page' => 'time-frame', 'layout' => 1] + $this->period()))->assertOk();

        $this->actingAs($koordinator)->get(route('k3.pengusahaan.index', 'formulir'))->assertForbidden();
        foreach (K3PengusahaanReport::FORMULIR as $page) {
            $this->actingAs($koordinator)->get(route("k3.pengusahaan.{$page}.index", $this->period()))->assertForbidden();
            $this->actingAs($koordinator)->post(route("k3.pengusahaan.{$page}.store"), $this->period())->assertForbidden();
            $this->actingAs($koordinator)->get(route('k3.pengusahaan.pdf', ['page' => $page] + $this->period()))->assertForbidden();
        }
        $this->actingAs($koordinator)->get(route('k3.laporan.pengusahaan.edit', $this->period()))
            ->assertOk()->assertInertia(fn ($page) => $page->where('can_write', true)->where('workflow.can.submit', true));
    }

    public function test_the_koordinator_pemeliharaan_fills_every_input_pemeliharaan(): void
    {
        $koordinator = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->unit);

        $this->actingAs($koordinator)->get(route('har.pengusahaan.index', 'input'))->assertOk();
        foreach (['har.pengusahaan.rencana-realisasi.index', 'har.pengusahaan.laporan-kegiatan.index', 'har.pengusahaan.input-logistik.index', 'har.input.work-order.index', 'har.input.service-request.index'] as $route) {
            $this->actingAs($koordinator)->get(route($route, $this->period()))
                ->assertOk()->assertInertia(fn ($page) => $page->where('can_write', true));
        }
        $this->actingAs($koordinator)->get(route('har.laporan.pengusahaan.edit', $this->period()))
            ->assertOk()->assertInertia(fn ($page) => $page->where('can_write', true)->where('workflow.can.submit', true));
    }

    public function test_each_koordinator_reaches_only_its_own_divisi(): void
    {
        foreach ([[RoleName::KoordinatorOperasi, 'operasi'], [RoleName::KoordinatorPemeliharaan, 'har'], [RoleName::KoordinatorK3, 'k3']] as [$role, $own]) {
            $koordinator = $this->userWithRole($role, $this->unit);
            foreach (['operasi', 'har', 'k3'] as $module) {
                $response = $this->actingAs($koordinator)->get(route("{$module}.pengusahaan.index", 'input'));
                $module === $own ? $response->assertOk() : $response->assertForbidden();
            }
        }
    }

    public function test_the_migration_adds_the_inputs_to_the_koordinator_of_an_existing_database(): void
    {
        $new = [PermissionName::OperasiPengusahaanInputAll->value, PermissionName::K3PengusahaanInput->value];
        Permission::query()->whereIn('name', $new)->delete();
        // A choice made in Role & Akses, which the migration must leave alone.
        $staf = Role::query()->where('name', RoleName::StafK3->value)->firstOrFail();
        $staf->permissions()->detach(Permission::query()->where('name', PermissionName::K3PengusahaanWrite->value)->value('id'));

        $migration = require database_path('migrations/2026_12_29_130000_grant_pengusahaan_inputs_to_koordinator.php');
        $migration->up();
        $migration->up();

        $holders = fn (string $permission): array => Role::query()
            ->whereHas('permissions', fn ($query) => $query->where('name', $permission))
            ->where('name', '!=', RoleName::SuperAdmin->value)
            ->pluck('name')->all();
        $this->assertSame([RoleName::KoordinatorOperasi->value], $holders($new[0]));
        $this->assertSame([RoleName::KoordinatorK3->value], $holders($new[1]));
        $this->assertNotContains(RoleName::StafK3->value, $holders(PermissionName::K3PengusahaanWrite->value));
        $this->assertContains(RoleName::KoordinatorPemeliharaan->value, $holders(PermissionName::HarLapanganInputLogistik->value));

        $migration->down();
        $this->assertSame(0, Permission::query()->whereIn('name', $new)->count());
    }
}
