<?php

namespace Tests\Feature\K3;

use App\Enums\AccidentCategory;
use App\Enums\RoleName;
use App\Models\AccidentReport;
use App\Models\FireExtinguisher;
use App\Models\FireExtinguisherCheck;
use App\Models\Inspection;
use App\Models\InspectionChecklist;
use App\Models\K3HydrantInspection;
use App\Models\K3MetodePengujianPeralatan;
use App\Models\K3PengusahaanHydrant;
use App\Models\P3kBox;
use App\Models\PatrolLocation;
use App\Models\SecurityPatrol;
use App\Models\Unit;
use App\Services\K3\PengusahaanProjectPull;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * "Tarik dari Input K3" on the Pengusahaan K3 sheets (user, 2026-12-11):
 * the Input Project K3 of the same unit & month, in the sheet's own format,
 * loaded only on request and never saved by itself.
 */
class PengusahaanProjectPullTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();
        $this->unit = Unit::factory()->create(['is_active' => true]);
    }

    private function pull(string $page): ?array
    {
        return app(PengusahaanProjectPull::class)->for($page, $this->unit, 2026, 8);
    }

    public function test_the_hydrant_page_loads_the_pull_only_on_request_and_saves_nothing(): void
    {
        K3HydrantInspection::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 1,
            'lokasi' => 'Depan Power House', 'jenis' => 'Pillar', 'tanggal' => '2026-08-06',
            'hose' => 'Baik', 'nozzle' => 'Rusak', 'box' => 'Baik', 'tekanan' => '7.2 Bar', 'keterangan' => 'Normal', 'sort_order' => 0,
        ]);

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderK3, $this->unit))
            ->get(route('k3.pengusahaan.hydrant.index', ['unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('pengusahaan/k3/hydrant/index')
                ->missing('project_pull')
                ->reloadOnly('project_pull', fn ($reload) => $reload
                    ->where('project_pull.source', 'Inspeksi Hydrant')
                    ->where('project_pull.count', 1)
                    ->where('project_pull.header.tanggal_periksa', '06/08/2026')
                    ->where('project_pull.items.0.lokasi', 'Depan Power House — Pillar')
                    ->where('project_pull.items.0.hose', 'Normal')
                    ->where('project_pull.items.0.nozzle', 'Rusak')
                    ->where('project_pull.items.0.kondisi_tekanan_air', 'Baik')
                    ->where('project_pull.items.0.keterangan', 'Tekanan 7.2 Bar · Normal')));

        $this->assertSame(0, K3PengusahaanHydrant::query()->count());
    }

    public function test_apar_rows_follow_the_master_and_the_checks_of_the_month(): void
    {
        $checked = FireExtinguisher::query()->create(['unit_id' => $this->unit->id, 'rfid' => 'A-01', 'location' => 'CCR', 'merk' => 'Yamato', 'jenis' => 'CO2', 'berat_kg' => 6, 'sort_order' => 1, 'is_active' => true]);
        FireExtinguisher::query()->create(['unit_id' => $this->unit->id, 'rfid' => 'A-02', 'location' => 'Gudang', 'merk' => 'Yamato', 'jenis' => 'Powder', 'berat_kg' => 3, 'sort_order' => 2, 'is_active' => true]);
        FireExtinguisherCheck::query()->create([
            'unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'fire_extinguisher_id' => $checked->id,
            'tgl_periksa' => '2026-08-05', 'kondisi_tabung' => 'Berkarat', 'kondisi_nozzle' => 'Baik',
            'indikator_tekanan' => 'Normal', 'kondisi_pin_segel' => 'Baik', 'exp_date' => '2027-12-31',
        ]);

        $pull = $this->pull('apar-apab');

        $this->assertSame(2, $pull['count']);
        $this->assertSame('05/08/2026', $pull['items'][0]['tgl_periksa']);
        $this->assertSame('berkarat', $pull['items'][0]['kondisi_tabung']);
        $this->assertSame('ok', $pull['items'][0]['indikator_tekanan']);
        // As in the Laporan Project K3: an unchecked tube stays blank.
        $this->assertSame('', $pull['items'][0]['keterangan']);
        $this->assertSame('Gudang', $pull['items'][1]['lokasi']);
        $this->assertSame('', $pull['items'][1]['kondisi_tabung']);
        $this->assertSame('', $pull['items'][1]['keterangan']);
    }

    public function test_nothing_is_pulled_for_an_empty_month_or_a_page_without_project_input(): void
    {
        $this->assertSame(0, $this->pull('apar-apab')['count']);
        $this->assertSame(0, $this->pull('fire-alarm')['count']);
        $this->assertNull($this->pull('buku-tamu'));
    }

    public function test_kecelakaan_takes_its_own_category_and_a_nihil_month(): void
    {
        AccidentReport::factory()->create(['unit_id' => $this->unit->id, 'category' => AccidentCategory::Instalasi, 'is_nihil' => false, 'incident_date' => '2026-08-09', 'fungsi' => 'Operasi', 'lokasi' => 'Switchyard', 'luka_ringan' => 1, 'kerugian_material' => 1500000]);
        AccidentReport::factory()->create(['unit_id' => $this->unit->id, 'category' => AccidentCategory::Masyarakat, 'is_nihil' => true]);

        $instalasi = $this->pull('kecelakaan-instalasi');
        $this->assertSame(1, $instalasi['count']);
        $this->assertFalse($instalasi['header']['is_nihil']);
        $this->assertSame('09/08/2026', $instalasi['items'][0]['tanggal_kejadian']);
        $this->assertSame('Switchyard', $instalasi['items'][0]['lokasi_kejadian']);

        $masyarakat = $this->pull('kecelakaan-masyarakat');
        $this->assertSame(1, $masyarakat['count']);
        $this->assertTrue($masyarakat['header']['is_nihil']);
        $this->assertSame([], $masyarakat['items']);
    }

    public function test_patrol_scans_are_summed_per_checkpoint_and_day(): void
    {
        $location = PatrolLocation::query()->create(['unit_id' => $this->unit->id, 'code' => 'POS1', 'name' => 'Pos 1', 'sort_order' => 1, 'is_active' => true]);
        SecurityPatrol::query()->create(['unit_id' => $this->unit->id, 'patrol_date' => '2026-08-03', 'patrol_location_id' => $location->id, 'scan_times' => ['08:00', '20:00'], 'total_scan' => 2]);
        SecurityPatrol::query()->create(['unit_id' => $this->unit->id, 'patrol_date' => '2026-08-04', 'patrol_location_id' => $location->id, 'scan_times' => ['08:00'], 'total_scan' => 1]);

        $item = $this->pull('patrol-security')['items'][0];

        $this->assertSame('POS1', $item['lokasi_kode']);
        $this->assertCount(31, $item['scans']);
        $this->assertSame(2, $item['scans']['3']);
        $this->assertSame(3, $item['total']);
    }

    public function test_inspeksi_tempat_kerja_and_p3k_come_from_the_inspection_forms(): void
    {
        $item = InspectionChecklist::query()->create(['unit_id' => $this->unit->id, 'form_code' => 'tempat-kerja', 'item_text' => 'B. LORONG DAN LANTAI — Lantai bersih', 'sort_order' => 1, 'is_active' => true]);
        $inspection = Inspection::factory()->create(['unit_id' => $this->unit->id, 'form_code' => 'tempat-kerja', 'inspector_team' => json_encode(['Andi', 'Budi']), 'ketua_tim' => 'Andi', 'keterangan' => 'Aman']);
        $inspection->results()->create(['item_ref' => (string) $item->id, 'kondisi' => 'T', 'catatan' => 'Licin', 'sort_order' => 1]);

        $tempatKerja = $this->pull('inspeksi-tempat-kerja');
        $this->assertSame('B. LORONG DAN LANTAI', $tempatKerja['items'][0]['category']);
        $this->assertSame('Lantai bersih', $tempatKerja['items'][0]['item']);
        $this->assertSame('N', $tempatKerja['items'][0]['status']);
        $this->assertSame('10/08/2026', $tempatKerja['header']['tanggal_inspeksi']);
        $this->assertSame('Budi', $tempatKerja['header']['inspektur']);

        P3kBox::query()->create(['unit_id' => $this->unit->id, 'code' => 'P3K-1', 'location' => 'Ruang CCR', 'sort_order' => 1, 'is_active' => true]);
        $kasa = InspectionChecklist::query()->create(['unit_id' => $this->unit->id, 'form_code' => 'isi-p3k', 'item_text' => 'Kasa steril', 'sort_order' => 1, 'is_active' => true]);
        $p3k = Inspection::factory()->create(['unit_id' => $this->unit->id, 'form_code' => 'isi-p3k']);
        $p3k->results()->create(['item_ref' => (string) $kasa->id, 'kondisi' => 'Ada', 'nilai' => json_encode(['P3K-1' => '4']), 'sort_order' => 1]);

        $pulled = $this->pull('pemeriksaan-p3k');
        $this->assertSame('Kasa steril', $pulled['items'][0]['nama_isi']);
        $this->assertSame(['Ruang CCR' => 4], $pulled['items'][0]['kondisi_lokasi']);
        $this->assertSame(['Ruang CCR'], $pulled['header']['locations']);
    }

    public function test_metode_pengujian_is_copied_as_is(): void
    {
        K3MetodePengujianPeralatan::query()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => '1', 'nama_peralatan' => 'Crane', 'uji_beban' => 'Memenuhi', 'sertifikasi_terakhir' => '2025-06-15', 'sort_order' => 0]);

        $row = $this->pull('metode-pengujian')['items'][0];

        $this->assertSame('Crane', $row['nama_peralatan']);
        $this->assertSame('Memenuhi', $row['uji_beban']);
        $this->assertSame('-', $row['uji_hydro']);
        $this->assertSame('2025-06-15', $row['sertifikasi_terakhir']);
    }
}
