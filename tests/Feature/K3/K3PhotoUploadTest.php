<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\K3CctvList;
use App\Models\K3FireAlarmInspection;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Photos of Daftar CCTV (terpasang & tampilan) and the eviden foto of Inspeksi
 * Fire Alarm are uploaded, not typed as links (user, 2026-12-03): each page
 * posts the image to its own upload route and saves the returned URL.
 */
class K3PhotoUploadTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
    }

    public function test_the_koordinator_k3_uploads_cctv_and_fire_alarm_photos(): void
    {
        Storage::fake('public');
        $user = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);

        foreach (['k3.input.cctv.upload' => 'k3/cctv/', 'k3.input.fire-alarm.upload' => 'k3/fire-alarm/'] as $route => $folder) {
            $response = $this->actingAs($user)->postJson(route($route), [
                'file' => UploadedFile::fake()->image('foto.jpg', 600, 400),
            ]);

            $response->assertOk()->assertJsonStructure(['url', 'path']);
            $this->assertStringStartsWith($folder, $response->json('path'));
            Storage::disk('public')->assertExists($response->json('path'));
        }
    }

    public function test_the_upload_rejects_non_images_and_users_without_input_write(): void
    {
        Storage::fake('public');
        $koordinator = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);

        $this->actingAs($koordinator)->postJson(route('k3.input.cctv.upload'), [
            'file' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');

        $operasi = $this->userWithRole(RoleName::StafOperasi, $this->unit);

        foreach (['k3.input.cctv.upload', 'k3.input.fire-alarm.upload'] as $route) {
            $this->actingAs($operasi)->postJson(route($route), [
                'file' => UploadedFile::fake()->image('foto.jpg'),
            ])->assertForbidden();
        }
    }

    public function test_the_uploaded_urls_are_saved_with_the_rows(): void
    {
        $user = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);
        $period = ['unit_id' => $this->unit->id, 'month' => 9, 'year' => 2026];

        $this->actingAs($user)->post(route('k3.input.cctv.store'), [
            ...$period,
            'rows' => [[
                'no_cctv' => 'CCTV-01',
                'titik_lokasi' => 'Gerbang',
                'status' => 'on',
                'foto_terpasang' => '/media/k3/cctv/terpasang.jpg',
                'foto_tampilan' => '/media/k3/cctv/tampilan.jpg',
            ]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->post(route('k3.input.fire-alarm.store'), [
            ...$period,
            'rows' => [[
                'lokasi' => 'Ruang Kontrol',
                'kondisi' => 'Baik',
                'foto_eviden' => '/media/k3/fire-alarm/eviden.jpg',
            ]],
        ])->assertSessionHasNoErrors();

        $cctv = K3CctvList::query()->sole();
        $this->assertSame('/media/k3/cctv/terpasang.jpg', $cctv->foto_terpasang);
        $this->assertSame('/media/k3/cctv/tampilan.jpg', $cctv->foto_tampilan);
        $this->assertSame('/media/k3/fire-alarm/eviden.jpg', K3FireAlarmInspection::query()->sole()->foto_eviden);

        $this->actingAs($user)->get(route('k3.input.fire-alarm.index', $period))
            ->assertInertia(fn ($page) => $page
                ->component('k3/input/fire-alarm/index')
                ->where('rows.0.foto_eviden', '/media/k3/fire-alarm/eviden.jpg'));
    }
}
