<?php

namespace Tests\Feature\K3;

use App\Enums\RoleName;
use App\Models\Holiday;
use App\Models\K3PengusahaanCertificate;
use App\Models\K3PengusahaanEmergencyFacility;
use App\Models\K3PengusahaanEvaluasiPengujian;
use App\Models\K3PengusahaanEvaluasiPengujianMeta;
use App\Models\K3PengusahaanFireAlarm;
use App\Models\K3PengusahaanInventarisApd;
use App\Models\K3PengusahaanJamKerja;
use App\Models\K3PengusahaanPatrolSecurity;
use App\Models\K3PengusahaanPemeriksaanP3k;
use App\Models\K3PengusahaanTimeFrame;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Services\K3\K3DocumentBuilder;
use App\Services\K3\K3PengusahaanReport;
use App\Services\Reports\UlReportScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The Laporan K3 & KAM prints what the Akses 2 — K3 input pages store, in their
 * layout, with black table lines (user, 2026-12-27).
 */
class K3PengusahaanReportTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $unit;

    private Unit $sibling;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessControl();

        $ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Uji']);
        $this->unit = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Uji', 'is_active' => true]);
        $this->sibling = Unit::factory()->forServiceUnit($ul)->create(['name' => 'PLTD Uji Containerized', 'is_active' => true]);
    }

    public function test_dates_are_printed_day_first_and_free_text_stays_as_typed(): void
    {
        $record = K3PengusahaanFireAlarm::factory()->create(['unit_id' => $this->unit->id, 'tanggal_dokumen' => '2026-08-05']);
        foreach (['05/11/2026', '2026-08-13', '13 Agustus', ''] as $i => $date) {
            $record->items()->create(['no_urut' => $i + 1, 'lokasi' => "Lokasi {$i}", 'tanggal_periksa' => $date, 'kondisi' => 'Baik', 'sort_order' => $i]);
        }

        $sheet = $this->sheet('fire-alarm');

        $this->assertSame(['05/11/2026', '13/08/2026', '13 Agustus', '-'], array_map(fn (array $row): string => $row[2]['t'], $sheet['rows']));
        $this->assertSame('5 Agustus 2026', $sheet['document']['Tanggal']);
    }

    public function test_the_document_box_is_the_one_saved_on_the_input_page(): void
    {
        K3PengusahaanFireAlarm::factory()->create(['unit_id' => $this->unit->id, 'no_dokumen' => 'FA-UJI-9', 'revisi' => '07', 'tanggal_dokumen' => '23 SEPTEMBER 2019']);
        K3PengusahaanJamKerja::factory()->create(['unit_id' => $this->unit->id, 'no_dokumen' => 'JK-UJI-1', 'tgl_berlaku' => '15 Okt 2014', 'revisi' => '0.0', 'halaman' => '1 dari 2']);
        K3PengusahaanEvaluasiPengujian::factory()->create(['unit_id' => $this->unit->id]);
        K3PengusahaanEvaluasiPengujianMeta::query()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'nomor_dokumen' => 'EV-UJI-3', 'tanggal_terbit' => '2 Januari 2026', 'revisi' => '02', 'halaman' => '1', 'catatan' => 'Catatan evaluasi']);

        $this->assertSame(['No. Dokumen' => 'FA-UJI-9', 'Revisi' => '07', 'Tanggal' => '23 SEPTEMBER 2019'], $this->sheet('fire-alarm')['document']);
        $this->assertSame(['No. Dokumen' => 'JK-UJI-1', 'Revisi' => '0.0', 'Tgl. Berlaku' => '15 Okt 2014', 'Halaman' => '1 dari 2'], $this->sheet('jam-kerja')['document']);

        $evaluasi = $this->sheet('evaluasi-pengujian');
        $this->assertSame('EV-UJI-3', $evaluasi['number']);
        $this->assertSame('Catatan evaluasi', $evaluasi['note']);

        // A page without a document box gets no made-up number.
        $this->assertSame([], $this->sheet('time-frame')['document']);
        $this->assertSame('', $this->sheet('patrol-security')['number']);
    }

    public function test_the_units_of_a_ul_are_combined_without_doubling(): void
    {
        foreach ([$this->unit, $this->sibling] as $unit) {
            K3PengusahaanJamKerja::factory()->create([
                'unit_id' => $unit->id, 'karyawan_tetap' => 4, 'karyawan_tetap_shift' => 0, 'karyawan_tidak_tetap' => 0, 'karyawan_tidak_tetap_shift' => 0,
                'lembur_tidak_tetap_shift' => 10, 'ijin_jam' => 8, 'sakit_jam' => 0,
            ]);
            $p3k = K3PengusahaanPemeriksaanP3k::factory()->create(['unit_id' => $unit->id, 'locations' => ['CCR', 'Lobby']]);
            $p3k->items()->create(['no_urut' => 1, 'nama_isi' => 'Kasa', 'standar_jumlah' => 2, 'satuan' => 'buah', 'kondisi_lokasi' => ['CCR' => 2, 'Lobby' => 1], 'sort_order' => 0]);
        }

        $rows = collect($this->sheet('jam-kerja')['rows'])->keyBy(fn (array $row): string => $row[0]['t']);
        $this->assertSame('8', $rows['Jumlah karyawan'][1]['t']);
        // Days and hours of one person are not added up.
        $this->assertSame('22', $rows['Hari kerja'][1]['t']);
        $this->assertSame('8', $rows['Jam kerja'][1]['t']);
        $this->assertSame('1.408', $rows['Karyawan × hari kerja × jam kerja'][5]['t']);
        // C + D - E = 1.408 + 20 - 16.
        $this->assertSame('1.412', $rows['Jumlah jam kerja orang + lembur – absensi (C + D – E)'][1]['t']);

        $p3k = $this->sheet('pemeriksaan-p3k');
        $this->assertSame(['CCR', 'Lobby'], array_column($p3k['head'][1], 't'));
        $this->assertSame(['1', '2'], array_map(fn (array $row): string => $row[0]['t'], $p3k['rows']));
    }

    public function test_the_patrol_total_and_percentages_come_from_the_scans_and_its_photos_print(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('k3/patrol/uji.jpg', 'foto');
        // A photo whose file is gone is left out.
        $patrol = K3PengusahaanPatrolSecurity::factory()->create(['unit_id' => $this->unit->id, 'evidence' => ['k3/patrol/uji.jpg', 'k3/patrol/hilang.jpg']]);
        // A stale stored total does not win from the scans.
        $patrol->items()->create(['lokasi_kode' => 'P1', 'lokasi_nama' => 'Pos 1', 'scans' => ['1' => 3], 'total' => 99, 'sort_order' => 0]);
        $patrol->items()->create(['lokasi_kode' => 'P2', 'lokasi_nama' => 'Pos 2', 'scans' => ['2' => 1], 'total' => 0, 'sort_order' => 1]);

        $sheet = $this->sheet('patrol-security');

        $this->assertSame([['3', '75,00%'], ['1', '25,00%'], ['4', '100,00%']], array_map(fn (array $row): array => array_column(array_slice($row, -2), 't'), $sheet['rows']));
        $this->assertCount(1, $sheet['photos']);
        $this->assertStringContainsString('/media/public/k3/patrol/uji.jpg', $sheet['photos'][0]);
    }

    public function test_the_certificate_list_shows_the_status_of_every_alat(): void
    {
        $this->travelTo('2026-08-20');
        foreach (['A' => '2027-01-01', 'B' => '2026-08-01', 'C' => null] as $jenis => $date) {
            K3PengusahaanCertificate::factory()->create(['unit_id' => $this->unit->id, 'jenis' => $jenis, 'uji_ulang_tanggal' => $date]);
        }

        $sheet = $this->sheet('certificate');

        $this->assertSame(['AKTIF', 'EXPIRED', 'BELUM'], array_map(fn (array $row): string => $row[13]['t'], $sheet['rows']));
        $this->assertSame(['01/01/2027', '01/08/2026', '-'], array_map(fn (array $row): string => $row[12]['t'], $sheet['rows']));
    }

    public function test_time_frame_days_off_are_sundays_and_national_holidays(): void
    {
        Holiday::factory()->create(['year' => 2026, 'date' => '2026-08-17']);
        K3PengusahaanTimeFrame::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'rencana' => [3], 'realisasi' => []]);

        $days = $this->sheet('time-frame')['head'][1];

        $this->assertSame(['2', '9', '16', '17', '23', '30'], array_values(array_column(array_filter($days, fn (array $day): bool => $day['red']), 't')));
    }

    public function test_emergency_facility_and_inventaris_follow_the_groups_of_the_page(): void
    {
        K3PengusahaanEmergencyFacility::factory()->create(['unit_id' => $this->sibling->id, 'no_dokumen' => 'EF-ANAK', 'nama_peralatan' => 'Pompa Anak']);
        K3PengusahaanEmergencyFacility::factory()->create(['unit_id' => $this->unit->id, 'no_dokumen' => 'EF-INDUK', 'nama_peralatan' => 'Pompa Induk']);
        $apd = K3PengusahaanInventarisApd::factory()->create(['unit_id' => $this->unit->id, 'month' => 8]);
        $apd->items()->createMany([
            ['kategori' => 'I', 'no_grup' => 1, 'nama_grup' => 'Sarung Tangan', 'nama_alat' => 'Kain', 'jumlah' => 2, 'sort_order' => 0],
            ['kategori' => 'I', 'no_grup' => 1, 'nama_grup' => 'Sarung Tangan', 'nama_alat' => 'Karet', 'jumlah' => 3, 'sort_order' => 1],
            ['kategori' => 'I', 'no_grup' => 2, 'nama_grup' => null, 'nama_alat' => 'Helm', 'jumlah' => 4, 'sort_order' => 2],
            ['kategori' => 'II', 'no_grup' => 1, 'nama_grup' => null, 'nama_alat' => 'Tangga', 'jumlah' => 1, 'sort_order' => 3],
        ]);

        $emergency = $this->sheet('emergency-facility');
        $this->assertSame('EF-INDUK', $emergency['number']);
        $this->assertSame(['Periode M1', 'Fire Pump', '1', '2'], array_map(fn (array $row): string => $row[0]['t'], $emergency['rows']));
        $this->assertSame('Pompa Induk', $emergency['rows'][2][1]['t']);

        $this->assertSame([
            ['I', 'Peralatan Keselamatan Kerja Utama'], ['1', 'Sarung Tangan'], ['', 'Kain'], ['', 'Karet'], ['2', 'Helm'],
            ['II', 'Peralatan Keselamatan Kerja Pelengkap'], ['1', 'Tangga'],
        ], array_map(fn (array $row): array => [$row[0]['t'], $row[1]['t']], $this->sheet('inventaris-apd')['rows']));
    }

    public function test_the_document_lists_every_form_and_its_tables_have_black_lines(): void
    {
        K3PengusahaanTimeFrame::factory()->create(['unit_id' => $this->unit->id, 'year' => 2026, 'month' => 8, 'rencana' => [3], 'realisasi' => [3]]);
        $builder = app(K3DocumentBuilder::class);
        $html = UlReportScope::run($this->unit, fn (): string => $builder->pengusahaanBodyHtml($builder->buildPengusahaan($this->unit, 8, 2026)));

        foreach (K3PengusahaanReport::SHEETS as $key) {
            $this->assertStringContainsString('<a href="#bab-'.$key.'">', $html);
            $this->assertStringContainsString('id="bab-'.$key.'"', $html);
        }
        // Cover, Daftar Isi and one lembar per form. Without a master, a saved month or a built-in list 11 forms stay empty.
        $this->assertSame(count(K3PengusahaanReport::SHEETS) + 2, substr_count($html, 'class="k3-p-section'));
        $this->assertSame(11, substr_count($html, 'Belum diisi pada periode ini.'));
        $this->assertStringContainsString('UNIT LAYANAN PUSAT LISTRIK TENAGA DIESEL UJI', $html);
        // Helvetica prints ✓ as "?".
        $this->assertStringContainsString('<span class="k3p-symbol">✓</span>', $html);

        $styles = $builder->pengusahaanStyles();
        // Time Frame: light cells with a black tick, never dark ones (user, 2026-12-28).
        $this->assertStringContainsString('td.k3p-rencana { background-color: #bfdbfe; }', $styles);
        $this->assertStringContainsString('.k3p-kop td, .k3p-table th, .k3p-table td { border: 1px solid #000;', $styles);
        $this->assertSame(1, preg_match_all('/\.k3p-[^{}]*\{[^}]*border/', $styles) - preg_match_all('/\.k3p-[^{}]*\{[^}]*border-collapse/', $styles));
    }

    public function test_the_menu_pdf_prints_the_same_sheet(): void
    {
        K3PengusahaanFireAlarm::factory()->create(['unit_id' => $this->unit->id]);

        $this->actingAs($this->userWithRole(RoleName::TeamLeaderK3, $this->unit))
            ->get(route('k3.pengusahaan.pdf', ['page' => 'fire-alarm', 'unit_id' => $this->unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    /**
     * @return array<string, mixed>
     */
    private function sheet(string $key): array
    {
        return UlReportScope::run($this->unit, fn (): array => app(K3PengusahaanReport::class)->sheet($key, $this->unit, 8, 2026));
    }
}
