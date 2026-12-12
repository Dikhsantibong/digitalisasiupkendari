<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\K3HydrantInspection;
use App\Models\K3PengusahaanEmergencyFacility;
use App\Models\K3PengusahaanHydrant;
use App\Models\K3PengusahaanInspeksiRambu;
use App\Models\K3PengusahaanInspeksiRambuItem;
use App\Models\K3RambuInspection;
use App\Models\Unit;
use App\Services\K3\K3InputTables;
use App\Services\K3\K3PengusahaanReport;
use App\Services\K3\PengusahaanProjectSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The pullable Pengusahaan K3 sheets follow the Laporan Project K3 (user,
 * 2026-12-11: "ikut data yang ada di laporan project").
 */
class PengusahaanProjectSyncTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
    }

    public function test_saving_input_rambu_rewrites_the_pengusahaan_sheet_and_keeps_its_document_fields(): void
    {
        $sheet = K3PengusahaanInspeksiRambu::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 11,
            'no_dokumen' => 'DOK-UNIT', 'revisi' => '05', 'tanggal_dokumen' => '1 Januari 2026',
        ]);
        K3PengusahaanInspeksiRambuItem::query()->create([
            'laporan_id' => $sheet->id, 'no_id' => 1, 'rambu_k3' => 'Rambu lama', 'lokasi' => 'Power House',
            'tingkat_pelanggaran' => 'Nihil', 'keterangan' => 'Baik', 'sort_order' => 0,
        ]);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorK3, $this->unit))
            ->post(route('k3.input.rambu.store'), [
                'unit_id' => $this->unit->id, 'month' => 11, 'year' => 2026,
                'rows' => [
                    ['rambu' => 'Wajib Earplug', 'lokasi' => 'Pintu Power House', 'kondisi' => 'Baik', 'keterangan' => 'Terbaca jelas'],
                    ['rambu' => 'Dilarang Merokok', 'lokasi' => 'Tangki BBM', 'kondisi' => 'Rusak', 'keterangan' => 'Pudar'],
                ],
            ])
            ->assertRedirect();

        $sheet->refresh();
        $items = $sheet->items()->orderBy('sort_order')->get();

        $this->assertSame('DOK-UNIT', $sheet->no_dokumen);
        $this->assertSame('05', $sheet->revisi);
        $this->assertSame(['Wajib Earplug', 'Dilarang Merokok'], $items->pluck('rambu_k3')->all());
        $this->assertSame(['Pintu Power House', 'Tangki BBM'], $items->pluck('lokasi')->all());
        $this->assertSame(['Nihil', 'Ringan'], $items->pluck('tingkat_pelanggaran')->all());
        $this->assertSame(['Terbaca jelas', 'Pudar'], $items->pluck('keterangan')->all());

        // Same rows, same order as the Laporan Project K3 table.
        $project = app(K3InputTables::class)->tables('rambu', $this->unit, 11, 2026)[0]['rows'];
        $this->assertSame($items->pluck('rambu_k3')->all(), array_map(fn (array $row): string => $row['cells'][1], $project));
    }

    public function test_the_laporan_pengusahaan_shows_the_synced_rows(): void
    {
        foreach (['APAR Rambu' => 'CCR', 'Dilarang Merokok' => 'Tangki BBM'] as $rambu => $lokasi) {
            K3RambuInspection::query()->create([
                'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 11, 'no_urut' => 1,
                'rambu' => $rambu, 'lokasi' => $lokasi, 'kondisi' => 'Baik', 'sort_order' => 0,
            ]);
        }
        K3HydrantInspection::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 11, 'no_urut' => 1,
            'lokasi' => 'Depan Power House', 'jenis' => 'Pillar', 'tanggal' => '2026-11-06',
            'hose' => 'Baik', 'nozzle' => 'Baik', 'box' => 'Baik', 'tekanan' => '7', 'sort_order' => 0,
        ]);
        $sync = app(PengusahaanProjectSync::class);
        $sync->afterInputSaved('rambu', $this->unit, 2026, 11);
        $sync->afterInputSaved('hydrant', $this->unit, 2026, 11);

        $sections = collect(app(K3PengusahaanReport::class)->sections($this->unit, 11, 2026))->keyBy('key');
        $text = fn (string $key): string => json_encode($sections[$key]['rows'], JSON_UNESCAPED_UNICODE);

        $this->assertTrue($sections['inspeksi-rambu']['filled']);
        $this->assertStringContainsString('APAR Rambu', $text('inspeksi-rambu'));
        $this->assertStringContainsString('Dilarang Merokok', $text('inspeksi-rambu'));
        $this->assertStringContainsString('Depan Power House', $text('hydrant'));
    }

    public function test_a_month_without_project_data_is_left_alone(): void
    {
        $this->assertSame(0, app(PengusahaanProjectSync::class)->sync('inspeksi-rambu', $this->unit, 2026, 11));
        $this->assertSame(0, K3PengusahaanInspeksiRambu::query()->count());
    }

    public function test_a_new_sheet_takes_the_form_defaults_and_the_header_from_the_project(): void
    {
        K3HydrantInspection::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 11, 'no_urut' => 1,
            'lokasi' => 'Depan Power House', 'jenis' => 'Pillar', 'tanggal' => '2026-11-06',
            'hose' => 'Baik', 'nozzle' => 'Baik', 'box' => 'Baik', 'tekanan' => '7', 'sort_order' => 0,
        ]);

        app(PengusahaanProjectSync::class)->sync('hydrant', $this->unit, 2026, 11);

        $sheet = K3PengusahaanHydrant::query()->sole();
        $this->assertSame('SMT-FM-AK3-12.06', $sheet->no_dokumen);
        $this->assertSame('06/11/2026', $sheet->tanggal_periksa);
        $this->assertSame(1, $sheet->items()->count());
    }

    public function test_the_command_syncs_every_month_with_project_data(): void
    {
        K3RambuInspection::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 10, 'no_urut' => 1,
            'rambu' => 'APAR', 'lokasi' => 'CCR', 'kondisi' => 'Baik', 'sort_order' => 0,
        ]);

        $this->artisan('app:sync-pengusahaan-k3', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, K3PengusahaanInspeksiRambu::query()->count());

        $this->artisan('app:sync-pengusahaan-k3')->assertSuccessful();
        $this->assertSame('APAR', K3PengusahaanInspeksiRambu::query()->sole()->items()->value('rambu_k3'));
        // The emergency sheet needs counts from the month's inputs: none here, nothing written.
        $this->assertSame(0, K3PengusahaanEmergencyFacility::query()->count());
    }

    public function test_the_unused_k3_tables_are_dropped(): void
    {
        foreach (['k3_apd_inventories', 'k3_instruksi_kerjas', 'k3_pekerjaan_rutins', 'k3_jadwal_on_calls'] as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
    }
}
