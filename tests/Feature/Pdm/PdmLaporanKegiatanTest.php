<?php

namespace Tests\Feature\Pdm;

use App\Enums\RoleName;
use App\Models\HarLaporanKegiatan;
use App\Models\PdmLaporanKegiatan;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan Kegiatan PdM (user, 2026-12-11): PdM's own report — the same form as
 * the Laporan Kegiatan Pemeliharaan for now, but separate data and access.
 */
class PdmLaporanKegiatanTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
    }

    public function test_koordinator_pdm_fills_its_own_laporan_kegiatan_apart_from_pemeliharaan(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['is_active' => true]);
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $unit);
        HarLaporanKegiatan::factory()->create(['unit_id' => $unit->id, 'month' => 12, 'year' => 2026]);

        $this->actingAs($pdm)
            ->get(route('pdm.input.laporan-kegiatan.index', ['unit_id' => $unit->id, 'month' => 12, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pdm/input/laporan-kegiatan/index')
                ->has('reports.mesin', 0)
                ->where('can_write', true));

        $this->actingAs($pdm)->post(route('pdm.input.laporan-kegiatan.store'), [
            'unit_id' => $unit->id, 'month' => 12, 'year' => 2026, 'category' => 'mesin',
            'entries' => [[
                'activity_date' => '2026-12-09',
                'groups' => [['mesin' => 'MAK#2', 'judul' => 'PENGUKURAN VIBRASI', 'jenis_har' => '-', 'uraian' => ['Ukur vibrasi bearing']]],
                'new_photos' => [UploadedFile::fake()->image('v.jpg')],
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $saved = PdmLaporanKegiatan::query()->sole();
        $this->assertSame('PENGUKURAN VIBRASI', $saved->groups[0]['judul']);
        $this->assertStringStartsWith('pdm-laporan-kegiatan/', $saved->photos[0]);
        Storage::disk('public')->assertExists($saved->photos[0]);
        $this->assertSame(1, HarLaporanKegiatan::query()->count());
    }

    public function test_pemeliharaan_roles_and_other_units_are_refused(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $foreign = Unit::factory()->create(['is_active' => true]);
        $harmes = $this->userWithRole(RoleName::Harmes, $unit);
        $pdm = $this->userWithRole(RoleName::KoordinatorPdm, $unit);

        $this->actingAs($harmes)->get(route('pdm.input.laporan-kegiatan.index', ['unit_id' => $unit->id]))->assertForbidden();
        $this->actingAs($pdm)->post(route('pdm.input.laporan-kegiatan.store'), [
            'unit_id' => $foreign->id, 'month' => 12, 'year' => 2026, 'category' => 'mesin', 'entries' => [],
        ])->assertForbidden();
    }
}
