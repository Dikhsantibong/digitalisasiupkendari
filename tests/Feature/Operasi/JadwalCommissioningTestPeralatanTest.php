<?php

namespace Tests\Feature\Operasi;

use App\Enums\RoleName;
use App\Models\OperasiCommPeralatan;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Jadwal Commissioning Test Peralatan Pembangkit (moved from Pemeliharaan to
 * Operasi; replaces the old tests/Feature/Har version).
 */
class JadwalCommissioningTestPeralatanTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_unsaved_schedule_lists_the_default_equipment(): void
    {
        $unit = Unit::factory()->create(['name' => 'PLTD Containerized Poasia', 'is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        $this->actingAs($user)
            ->get(route('operasi.jadwal.commissioning-test-peralatan.index', ['unit_id' => $unit->id, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('operasi/jadwal/commissioning-test-peralatan/index')
                ->has('rows', 5)
                ->where('filters.unit_id', $unit->id)
                ->where('filters.year', 2026)
                ->where('rows.0.id', null)
                ->where('rows.0.nama_peralatan', 'COMPRESOR 1')
                ->where('rows.4.nama_peralatan', 'POMPA FUEL TRANSFER')
            );
    }

    public function test_unit_user_can_only_access_their_unit(): void
    {
        $unit1 = Unit::factory()->create(['name' => 'Unit 1', 'is_active' => true]);
        $unit2 = Unit::factory()->create(['name' => 'Unit 2', 'is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit1);

        $this->actingAs($user)
            ->get(route('operasi.jadwal.commissioning-test-peralatan.index', ['unit_id' => $unit1->id, 'year' => 2026]))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('operasi.jadwal.commissioning-test-peralatan.index', ['unit_id' => $unit2->id, 'year' => 2026]))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('operasi.jadwal.commissioning-test-peralatan.store'), [
                'unit_id' => $unit2->id,
                'year' => 2026,
                'rows' => [['nama_peralatan' => 'COMPRESOR 1']],
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('operasi_comm_peralatans', 0);
    }

    public function test_can_save_retrieve_and_replace_the_schedule(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        $this->actingAs($user)
            ->post(route('operasi.jadwal.commissioning-test-peralatan.store'), [
                'unit_id' => $unit->id,
                'year' => 2026,
                'rows' => [
                    [
                        'no_urut' => 1,
                        'nama_peralatan' => 'COMPRESOR 1',
                        'beban_50' => ['1-1', '6-2', '6-2', 'bukan-minggu'],
                        'beban_75' => ['1-2'],
                        'beban_100' => ['1-3', '12-4'],
                        'realisasi' => ['1-1'],
                        'keterangan' => 'Kondisi baik',
                    ],
                    [
                        'no_urut' => 2,
                        'nama_peralatan' => 'POMPA DRAINASE',
                        'beban_50' => ['3-1'],
                        'beban_75' => [],
                        'beban_100' => ['3-2'],
                        'keterangan' => '',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('toast.type', 'success');

        $saved = OperasiCommPeralatan::query()->where('unit_id', $unit->id)->where('year', 2026)->orderBy('sort_order')->get();
        $this->assertSame(['COMPRESOR 1', 'POMPA DRAINASE'], $saved->pluck('nama_peralatan')->all());
        // Week keys are "month-week"; duplicates and anything else are dropped.
        $this->assertSame(['1-1', '6-2'], $saved[0]->beban_50);
        $this->assertSame(['1-2'], $saved[0]->beban_75);
        $this->assertSame(['1-3', '12-4'], $saved[0]->beban_100);
        $this->assertSame(['1-1'], $saved[0]->realisasi);
        $this->assertSame('Kondisi baik', $saved[0]->keterangan);

        $this->actingAs($user)
            ->get(route('operasi.jadwal.commissioning-test-peralatan.index', ['unit_id' => $unit->id, 'year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->has('rows', 2)
                ->where('rows.0.id', $saved[0]->id)
                ->where('rows.1.nama_peralatan', 'POMPA DRAINASE')
            );

        // Saving again keeps the edited row and drops the row left out.
        $this->actingAs($user)
            ->post(route('operasi.jadwal.commissioning-test-peralatan.store'), [
                'unit_id' => $unit->id,
                'year' => 2026,
                'rows' => [['id' => $saved[0]->id, 'nama_peralatan' => 'COMPRESOR 1A', 'beban_50' => ['2-1']]],
            ])
            ->assertRedirect();

        $this->assertSame(
            [[$saved[0]->id, 'COMPRESOR 1A']],
            OperasiCommPeralatan::query()->where('unit_id', $unit->id)->get()->map(fn (OperasiCommPeralatan $r): array => [$r->id, $r->nama_peralatan])->all(),
        );
    }

    public function test_can_download_the_pdf(): void
    {
        $unit = Unit::factory()->create(['name' => 'ULPLTD Poasia', 'is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);

        OperasiCommPeralatan::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'no_urut' => 1,
            'nama_peralatan' => 'COMPRESOR 1',
            'beban_50' => ['1-1'],
            'beban_75' => ['1-2'],
            'beban_100' => ['1-3'],
            'sort_order' => 0,
            'input_by' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get(route('operasi.jadwal.commissioning-test-peralatan.pdf', ['unit_id' => $unit->id, 'year' => 2026]));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
    }
}
