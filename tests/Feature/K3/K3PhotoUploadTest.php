<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\K3ApdInventory;
use App\Models\K3CctvList;
use App\Models\K3FireAlarmInspection;
use App\Models\K3HydrantInspection;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Seluruh inputan foto modul K3 (Daftar CCTV, Inspeksi Fire Alarm, Inspeksi
 * Hydrant, dan Daftar Inventaris APD) mengunggah foto lewat endpoint upload
 * masing-masing dan dilayani via PublicMediaController (`/media/k3/...`).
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

    public function test_koordinator_k3_uploads_and_views_photos_for_all_k3_inputs(): void
    {
        Storage::fake('public');
        $user = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);

        $routes = [
            'k3.input.cctv.upload' => 'k3/cctv/',
            'k3.input.fire-alarm.upload' => 'k3/fire-alarm/',
            'k3.input.hydrant.upload' => 'k3/hydrant/',
            'k3.input.apd-inventory.upload' => 'k3/apd-inventory/',
        ];

        foreach ($routes as $route => $folder) {
            $response = $this->actingAs($user)->postJson(route($route), [
                'file' => UploadedFile::fake()->image('foto.jpg', 600, 400),
            ]);

            $response->assertOk()->assertJsonStructure(['url', 'path']);
            $path = (string) $response->json('path');
            $url = (string) $response->json('url');

            $this->assertStringStartsWith($folder, $path);
            Storage::disk('public')->assertExists($path);

            // Uploaded media URL must be reachable via PublicMediaController (200 OK).
            $this->actingAs($user)->get($url)->assertOk();
        }
    }

    public function test_the_upload_rejects_non_images_and_users_without_input_write(): void
    {
        Storage::fake('public');
        $koordinator = $this->userWithRole(RoleName::KoordinatorK3, $this->unit);

        $routes = [
            'k3.input.cctv.upload',
            'k3.input.fire-alarm.upload',
            'k3.input.hydrant.upload',
            'k3.input.apd-inventory.upload',
        ];

        foreach ($routes as $route) {
            $this->actingAs($koordinator)->postJson(route($route), [
                'file' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
            ])->assertUnprocessable()->assertJsonValidationErrors('file');
        }

        $operasi = $this->userWithRole(RoleName::StafOperasi, $this->unit);

        foreach ($routes as $route) {
            $this->actingAs($operasi)->postJson(route($route), [
                'file' => UploadedFile::fake()->image('foto.jpg'),
            ])->assertForbidden();
        }
    }

    public function test_the_uploaded_urls_are_saved_and_reloaded_across_all_k3_rows(): void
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

        $this->actingAs($user)->post(route('k3.input.hydrant.store'), [
            ...$period,
            'rows' => [[
                'lokasi' => 'Area Sentral',
                'jenis' => 'Hydrant Box',
                'hose' => 'Baik',
                'nozzle' => 'Baik',
                'box' => 'Baik',
                'tekanan' => 'Baik',
                'foto' => '/media/k3/hydrant/hydrant.jpg',
            ]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->post(route('k3.input.apd-inventory.store'), [
            ...$period,
            'rows' => [[
                'grup' => 'Peralatan Keselamatan Kerja Utama',
                'subkategori' => 'Helm Safety',
                'nama' => 'Helm safety putih',
                'jumlah' => 5,
                'satuan' => 'buah',
                'lokasi' => 'Pos K3',
                'foto' => '/media/k3/apd-inventory/helm.jpg',
            ]],
        ])->assertSessionHasNoErrors();

        $cctv = K3CctvList::query()->sole();
        $this->assertSame('/media/k3/cctv/terpasang.jpg', $cctv->foto_terpasang);
        $this->assertSame('/media/k3/cctv/tampilan.jpg', $cctv->foto_tampilan);
        $this->assertSame('/media/k3/fire-alarm/eviden.jpg', K3FireAlarmInspection::query()->sole()->foto_eviden);
        $this->assertSame('/media/k3/hydrant/hydrant.jpg', K3HydrantInspection::query()->sole()->foto);
        $this->assertSame('/media/k3/apd-inventory/helm.jpg', K3ApdInventory::query()->sole()->foto);

        $this->actingAs($user)->get(route('k3.input.fire-alarm.index', $period))
            ->assertInertia(fn ($page) => $page
                ->component('k3/input/fire-alarm/index')
                ->where('rows.0.foto_eviden', '/media/k3/fire-alarm/eviden.jpg'));

        $this->actingAs($user)->get(route('k3.input.hydrant.index', $period))
            ->assertInertia(fn ($page) => $page
                ->component('k3/input/hydrant/index')
                ->where('rows.0.foto', '/media/k3/hydrant/hydrant.jpg'));

        $this->actingAs($user)->get(route('k3.input.apd-inventory.index', $period))
            ->assertInertia(fn ($page) => $page
                ->component('k3/input/apd-inventory/index')
                ->where('rows.0.foto', '/media/k3/apd-inventory/helm.jpg'));
    }
}
