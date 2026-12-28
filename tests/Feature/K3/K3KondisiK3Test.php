<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\K3KondisiK3;
use App\Models\Unit;
use App\Services\Dashboard\K3Dashboard;
use App\Services\Reports\SlaReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class K3KondisiK3Test extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
    }

    public function test_authorized_user_can_view_kondisi_k3_page(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $response = $this->actingAs($user)->get(route('k3.input.kondisi-k3.index', [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('k3/input/kondisi-k3/index')
            ->has('rows')
            ->has('options')
            ->where('filters.unit_id', $unit->id)
            ->where('filters.month', 8)
            ->where('filters.year', 2026)
        );
    }

    public function test_authorized_user_can_save_kondisi_k3_data(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $payload = [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
            'rows' => [
                [
                    'no_urut' => '1',
                    'periode' => '05/08/2026',
                    'kategori' => 'Unsafe Action',
                    'temuan' => 'Pekerja tidak menggunakan helm saat berada di area workshop',
                    'kondisi' => 'Terdapat aktivitas pengangkatan beban di dekat area',
                    'tindak_lanjut' => 'Diberikan teguran lisan dan langsung dipasangkan helm safety',
                    'rekomendasi' => 'Sosialisasi kepatuhan APD saat safety talk pagi',
                    'lokasi' => 'Ruang Workshop',
                    'keterangan' => 'Closed',
                    'eviden_sebelum' => 'https://example.com/foto1.jpg',
                    'eviden_sesudah' => 'https://example.com/foto2.jpg',
                    'sort_order' => 0,
                ],
                [
                    'no_urut' => '2',
                    'periode' => '12/08/2026',
                    'kategori' => 'Unsafe Condition',
                    'temuan' => 'Kabel pompa transfer BBM terkelupas',
                    'kondisi' => 'Berpotensi bahaya korsleting dan percikan api dekat tangki',
                    'tindak_lanjut' => 'Pompa dimatikan sementara dan diisolasi',
                    'rekomendasi' => 'Penggantian kabel power berisolasi ganda',
                    'lokasi' => 'Area Tangki BBM',
                    'keterangan' => 'On Progress',
                    'eviden_sebelum' => 'https://example.com/foto3.jpg',
                    'eviden_sesudah' => null,
                    'sort_order' => 1,
                ],
            ],
            'meta' => [
                'catatan' => 'Semua temuan bulan Agustus telah ditindaklanjuti secara bertahap.',
            ],
        ];

        $response = $this->actingAs($user)->post(route('k3.input.kondisi-k3.store'), $payload);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('k3.input.kondisi-k3.index', [
            'unit_id' => $unit->id,
            'month' => 8,
            'year' => 2026,
        ]));

        $this->assertDatabaseHas('k3_kondisi_k3s', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'kategori' => 'Unsafe Action',
            'temuan' => 'Pekerja tidak menggunakan helm saat berada di area workshop',
            'keterangan' => 'Closed',
        ]);

        $this->assertDatabaseHas('k3_kondisi_k3s', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'kategori' => 'Unsafe Condition',
            'temuan' => 'Kabel pompa transfer BBM terkelupas',
            'keterangan' => 'On Progress',
        ]);

        $this->assertDatabaseHas('k3_kondisi_k3_meta', [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'catatan' => 'Semua temuan bulan Agustus telah ditindaklanjuti secara bertahap.',
        ]);
    }

    /** User (2026-12-28): every temuan needs its eviden sebelum, a closed one its eviden sesudah too. */
    public function test_a_temuan_needs_its_eviden_photos(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];
        $save = fn (array $row) => $this->actingAs($user)->post(route('k3.input.kondisi-k3.store'), $period + ['rows' => [
            [...['kategori' => 'Unsafe Action', 'temuan' => 'Helm tidak dipakai', 'keterangan' => 'Open'], ...$row],
        ]]);

        $save([])->assertSessionHasErrors(['rows.0.eviden_sebelum' => 'Foto eviden wajib diunggah: eviden sebelum temuan no. 1 (Helm tidak dipakai).']);
        $this->assertSame(0, K3KondisiK3::query()->count());

        $save(['eviden_sebelum' => 'k3/kondisi/a.jpg'])->assertSessionHasNoErrors();
        $save(['eviden_sebelum' => 'k3/kondisi/a.jpg', 'keterangan' => 'Closed'])->assertSessionHasErrors('rows.0.eviden_sesudah')->assertSessionDoesntHaveErrors('rows.0.eviden_sebelum');
        $save(['eviden_sebelum' => 'k3/kondisi/a.jpg', 'eviden_sesudah' => 'k3/kondisi/b.jpg', 'keterangan' => 'Closed'])->assertSessionHasNoErrors();
        $save(['eviden_sesudah' => 'k3/kondisi/b.jpg', 'keterangan' => 'Closed'])->assertSessionHasErrors('rows.0.eviden_sebelum');

        // Saved without photos before the rule: still savable.
        K3KondisiK3::query()->update(['eviden_sebelum' => null, 'eviden_sesudah' => null]);
        $save(['keterangan' => 'Closed', 'tindak_lanjut' => 'Ditegur'])->assertSessionHasNoErrors();
        $this->assertSame('Ditegur', K3KondisiK3::query()->sole()->tindak_lanjut);
    }

    public function test_authorized_user_can_upload_eviden_image(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);

        $file = UploadedFile::fake()->image('eviden_temuan.jpg', 600, 400);

        $response = $this->actingAs($user)->postJson(route('k3.input.kondisi-k3.upload'), [
            'file' => $file,
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['url', 'path']);

        $path = $response->json('path');
        Storage::disk('public')->assertExists($path);
    }

    public function test_k3_dashboard_and_sla_read_kondisi_k3(): void
    {
        Carbon::setTestNow('2026-08-20 09:00:00');
        $unit = Unit::factory()->create(['is_active' => true]);

        K3KondisiK3::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'kategori' => 'Unsafe Action',
            'temuan' => 'Helm tidak dipakai',
            'keterangan' => 'Open',
        ]);
        K3KondisiK3::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'kategori' => 'Unsafe Condition',
            'temuan' => 'Kabel terkelupas',
            'keterangan' => 'Closed',
        ]);

        $dashboard = app(K3Dashboard::class)->build(Unit::query()->whereKey($unit->id)->get(), Carbon::now());
        $unsafeKpi = collect($dashboard['kpis'])->firstWhere('key', 'unsafe');
        $this->assertSame(1, $unsafeKpi['value']);

        $sla = app(SlaReport::class)->build('k3', $unit, 8, 2026);
        $unsafeSla = collect($sla['rows'])->first(fn (array $r): bool => str_contains(strtolower($r['kriteria']), 'unsafe action'));
        $this->assertSame(['Inspeksi', 'Kondisi K3 (Unsafe Action & Condition)'], array_column($unsafeSla['sources'], 'label'));
        $this->assertSame(50, $unsafeSla['percent']);

        Carbon::setTestNow();
    }

    public function test_the_new_categories_and_the_date_picker_are_saved(): void
    {
        $unit = Unit::factory()->create();
        $user = $this->userWithRole(RoleName::KoordinatorK3, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)->get(route('k3.input.kondisi-k3.index', $period))
            ->assertInertia(fn ($page) => $page->where('options.categories', [
                'Unsafe Action', 'Unsafe Condition', 'Near Miss', 'Safety Suggestion', 'Accident', 'Positive Action',
            ]));

        $row = fn (string $kategori, string $temuan, ?string $periode, ?string $lama = null): array => [
            'kategori' => $kategori, 'temuan' => $temuan, 'periode' => $periode, 'periode_lama' => $lama, 'keterangan' => 'Open', 'eviden_sebelum' => 'k3/kondisi/a.jpg',
        ];

        $this->actingAs($user)->post(route('k3.input.kondisi-k3.store'), $period + ['rows' => [
            $row('Near Miss', 'Hampir terpeleset di tangga', '2026-08-14'),
            $row('Positive Action', 'Pekerja memasang barikade', null, 'MINGGU KE - 1'),
            $row('Safety Suggestion', 'Tambah rambu', null),
            // An older client typing the date by hand.
            $row('Accident', 'Tangan tergores', '05/08/2026'),
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(
            ['2026-08-14', 'MINGGU KE - 1', '-', '2026-08-05'],
            K3KondisiK3::query()->orderBy('sort_order')->pluck('periode')->all(),
        );
        $this->assertSame(
            ['Near Miss', 'Positive Action', 'Safety Suggestion', 'Accident'],
            K3KondisiK3::query()->orderBy('sort_order')->pluck('kategori')->all(),
        );

        // The page gets a Y-m-d for the picker and keeps the old free text aside.
        $this->actingAs($user)->get(route('k3.input.kondisi-k3.index', $period))
            ->assertInertia(fn ($page) => $page
                ->where('rows.0.periode', '2026-08-14')
                ->where('rows.0.periode_lama', null)
                ->where('rows.1.periode', null)
                ->where('rows.1.periode_lama', 'MINGGU KE - 1')
                ->where('rows.2.periode', null)
                ->where('rows.2.periode_lama', null)
                ->where('rows.3.periode', '2026-08-05'));
    }
}
