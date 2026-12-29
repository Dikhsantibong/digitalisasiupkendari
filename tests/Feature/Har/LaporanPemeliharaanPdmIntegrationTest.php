<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Models\HarDailyMeeting;
use App\Models\HarDocumentRecord;
use App\Models\HarLaporanGangguan;
use App\Models\HarLogbookMutasi;
use App\Models\HarPrelubeTest;
use App\Models\HarVibration;
use App\Models\Machine;
use App\Models\PdmFormDocument;
use App\Models\PdmFormItem;
use App\Models\PdmInstruksiKerja;
use App\Models\PdmJadwal5s5r;
use App\Models\PdmJadwalHarian;
use App\Models\PdmJadwalMeeting;
use App\Models\PdmJadwalPatrolCheck;
use App\Models\PdmKesiapanApd;
use App\Models\PdmPermitToWork;
use App\Models\PdmRealisasiPrediktif;
use App\Models\PdmSampleMonitoring;
use App\Models\PdmSampleMonitoringItem;
use App\Models\ServiceUnit;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan Pemeliharaan (Akses 2 / non-project, per UL) tetap memuat 13
 * formulir teknis lintas unit dalam satu UL, tanpa menyisipkan bagian Laporan
 * Project (Formulir Project HAR: Daily Meeting, Logbook Mutasi, LH-05; maupun
 * Jadwal & Input PdM). Bagian project tersebut tetap berada di Laporan Project
 * Pemeliharaan dan Laporan Project PdM masing-masing.
 */
class LaporanPemeliharaanPdmIntegrationTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private ServiceUnit $ul;

    private Unit $induk;

    private Unit $unit2;

    private Machine $machine1;

    private Machine $machine2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();

        $this->ul = ServiceUnit::factory()->create(['name' => 'UL PLTD Uji Terpadu']);
        $this->induk = Unit::factory()->forServiceUnit($this->ul)->create(['name' => 'PLTD Uji A', 'is_active' => true]);
        $this->unit2 = Unit::factory()->forServiceUnit($this->ul)->create(['name' => 'PLTD Uji B', 'is_active' => true]);
        $this->machine1 = Machine::factory()->forUnit($this->induk)->create(['name' => 'MAK #1', 'is_active' => true]);
        $this->machine2 = Machine::factory()->forUnit($this->unit2)->create(['name' => 'CUMMINS #2', 'is_active' => true]);
    }

    public function test_laporan_pemeliharaan_embeds_formulir_pdm_formulir_har_and_all_pdm_jadwal_and_inputs_across_ul(): void
    {
        // 1. Formulir PdM (2 entries on Machine 1 + 1 entry on Machine 2 across the UL).
        HarPrelubeTest::query()->create([
            'unit_id' => $this->induk->id,
            'machine_id' => $this->machine1->id,
            'test_date' => '2026-08-05',
            'checklist_items' => [],
            'notes' => 'Prelube awal bulan aman',
        ]);
        HarPrelubeTest::query()->create([
            'unit_id' => $this->induk->id,
            'machine_id' => $this->machine1->id,
            'test_date' => '2026-08-21',
            'checklist_items' => [],
            'notes' => 'Prelube akhir bulan aman',
        ]);
        HarVibration::query()->create([
            'unit_id' => $this->unit2->id,
            'machine_id' => $this->machine2->id,
            'test_date' => '2026-08-18',
            'measurements' => [],
            'conclusion_text' => 'Vibrasi CUMMINS #2 dalam batas standar',
        ]);

        // 2. Formulir Pemeliharaan (Daily Meeting, Logbook Mutasi Harian, LH-05) across both units.
        HarDailyMeeting::query()->create([
            'unit_id' => $this->induk->id,
            'year' => 2026,
            'month' => 8,
            'tanggal' => '2026-08-10',
            'acara' => 'Briefing Pemeliharaan Gabungan UL',
            'peserta' => [['uid' => 'u1', 'nama' => 'Teknisi Uji', 'asal' => 'HAR', 'jabatan' => 'Mekanik', 'ttd' => null, 'hadir_pada' => null, 'via' => 'manual']],
            'eviden' => [],
        ]);
        HarLogbookMutasi::query()->create([
            'unit_id' => $this->unit2->id,
            'year' => 2026,
            'month' => 8,
            'tanggal' => '2026-08-11',
            'absensi' => [['nama' => 'Personel Logbook Unit 2', 'jabatan' => 'Harlist', 'keterangan' => 'Hadir', 'paraf' => null]],
            'apd' => [['item' => 'Helm', 'keterangan' => 'Baik']],
            'rutin' => [['uraian' => 'Cek Panel Kontrol', 'keterangan' => 'Normal']],
            'non_rutin' => [['uraian' => 'Pembersihan AVR Unit 2', 'keterangan' => 'Selesai']],
            'kondisi_k3' => [],
        ]);
        HarLaporanGangguan::query()->create([
            'unit_id' => $this->unit2->id,
            'year' => 2026,
            'tanggal_laporan' => '2026-08-12',
            'gejala' => 'Gangguan LH05 Sensor Suhu Unit 2',
        ]);

        // 3. Jadwal PdM (4 schedules across units of the UL).
        PdmJadwalHarian::query()->create([
            'unit_id' => $this->induk->id,
            'year' => 2026,
            'month' => 8,
            'kategori' => 'I. Harian',
            'is_category_header' => false,
            'no_urut' => '1',
            'kegiatan' => 'Monitoring Vibrasi Rutin PdM',
            'target' => 20,
            'jadwal' => [1, 2],
            'sort_order' => 1,
        ]);
        PdmJadwalPatrolCheck::query()->create([
            'unit_id' => $this->unit2->id,
            'year' => 2026,
            'month' => 8,
            'kategori' => 'TIM A',
            'is_category_header' => false,
            'no_urut' => '1',
            'nama' => 'Petugas Patrol PdM Unit 2',
            'target' => 10,
            'jadwal' => [3, 4],
            'sort_order' => 1,
        ]);
        PdmJadwal5s5r::query()->create([
            'unit_id' => $this->induk->id,
            'year' => 2026,
            'month' => 8,
            'no_urut' => 1,
            'uraian' => 'Penerapan 5S5R Area PdM',
            'rencana' => [5],
            'realisasi' => [5],
            'target' => 1,
            'sort_order' => 1,
        ]);
        PdmJadwalMeeting::query()->create([
            'unit_id' => $this->unit2->id,
            'year' => 2026,
            'month' => 8,
            'no_urut' => 1,
            'uraian' => 'Evaluasi Bulanan PdM KIT',
            'rencana' => [7],
            'realisasi' => [7],
            'target' => 1,
            'sort_order' => 1,
        ]);

        // 4. Input PdM + Instruksi Kerja PdM (including multi-unit Sample Monitoring merge).
        PdmKesiapanApd::query()->create([
            'unit_id' => $this->induk->id,
            'year' => 2026,
            'month' => 8,
            'kelompok' => 'APD',
            'no_urut' => 1,
            'inspeksi' => 'Earplug Ruang Mesin PdM',
            'jumlah' => 6,
            'satuan' => 'Pasang',
            'sort_order' => 1,
        ]);

        $sample1 = PdmSampleMonitoring::factory()->create(['unit_id' => $this->induk->id, 'month' => 8, 'year' => 2026, 'lokasi' => 'Lab Induk Poasia']);
        PdmSampleMonitoringItem::query()->create([
            'pdm_sample_monitoring_id' => $sample1->id,
            'unit_id' => $this->induk->id,
            'section' => 'pengiriman',
            'data' => ['tanggal_pengiriman' => '2026-08-03', 'jenis_sample' => 'Sample Oli', 'unit_peralatan' => 'Sampel Unit Induk MAK #1', 'status_pengiriman' => 'Dikirim'],
            'sort_order' => 1,
        ]);
        $sample2 = PdmSampleMonitoring::factory()->create(['unit_id' => $this->unit2->id, 'month' => 8, 'year' => 2026, 'lokasi' => 'Lab Unit Kedua']);
        PdmSampleMonitoringItem::query()->create([
            'pdm_sample_monitoring_id' => $sample2->id,
            'unit_id' => $this->unit2->id,
            'section' => 'pengiriman',
            'data' => ['tanggal_pengiriman' => '2026-08-09', 'jenis_sample' => 'Sample Oli', 'unit_peralatan' => 'Sampel Unit Kedua CUMMINS #2', 'status_pengiriman' => 'Dikirim'],
            'sort_order' => 1,
        ]);

        PdmPermitToWork::query()->create([
            'unit_id' => $this->unit2->id,
            'year' => 2026,
            'month' => 8,
            'no_urut' => 1,
            'uraian' => 'PTW Pengambilan Sample Oli Panas',
            'tanggal' => '2026-08-15',
            'status' => 'close',
        ]);

        $doc5s5r = PdmFormDocument::query()->create([
            'unit_id' => $this->induk->id,
            'form' => 'checklist-5s5r',
            'year' => 2026,
            'month' => 8,
            'subject' => '',
            'header' => ['nama_pembangkit' => 'UL PLTD Uji Terpadu'],
        ]);
        PdmFormItem::query()->create([
            'pdm_form_document_id' => $doc5s5r->id,
            'unit_id' => $this->induk->id,
            'section' => 'ringkas',
            'data' => ['item' => 'Alat vibrasi tertata rapi', 'rencana' => '1', 'realisasi' => '1'],
            'sort_order' => 1,
        ]);

        $docVibrasi = PdmFormDocument::query()->create([
            'unit_id' => $this->unit2->id,
            'form' => 'vibrasi',
            'year' => 2026,
            'month' => 8,
            'subject' => (string) $this->machine2->id,
            'header' => ['kesimpulan' => 'Vibrasi input PdM normal'],
        ]);
        PdmFormItem::query()->create([
            'pdm_form_document_id' => $docVibrasi->id,
            'unit_id' => $this->unit2->id,
            'section' => 'titik',
            'data' => ['titik' => 'A1', 'v_max' => '1.8', 'keterangan' => 'Titik A1 Unit 2'],
            'sort_order' => 1,
        ]);

        PdmRealisasiPrediktif::query()->create([
            'unit_id' => $this->unit2->id,
            'year' => 2026,
            'month' => 8,
            'no_urut' => 1,
            'uraian' => 'Thermography Panel Kubikel',
            'mesin' => 'CUMMINS #2',
            'rencana' => [6, 20],
            'realisasi' => [6],
            'sort_order' => 1,
        ]);

        PdmInstruksiKerja::factory()->create([
            'unit_id' => $this->unit2->id,
            'judul' => 'IK PENGAMBILAN SAMPEL PELUMAS PDM UJI',
        ]);

        // Stale v10 saved document containing embedded project HTML must be ignored and rebuilt cleanly.
        HarDocumentRecord::query()->create([
            'unit_id' => $this->induk->id,
            'type' => 'pengusahaan',
            'month' => 8,
            'year' => 2026,
            'format' => 'html',
            'content_version' => 10,
            'content_html' => '<div id="pdm-part-jadwal-harian">Old embedded project HTML</div>',
        ]);

        // Open Laporan Pemeliharaan (Akses 2 / non-project) for the UL.
        $tlHar = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->induk);
        $this->actingAs($tlHar)
            ->get(route('har.laporan.pengusahaan.edit', ['service_unit_id' => $this->ul->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('har/laporan/pengusahaan')
                ->where('has_saved', false)
                ->loadDeferredProps('document', fn ($page) => $page
                    ->where('content', function (string $content): bool {
                        $expectedStrings = [
                            // 13 Formulir Teknis: both entries on Machine 1 & Unit 2's Vibration.
                            'Formulir Checklist Prelube Test — MAK #1 (05/08/2026)',
                            'Formulir Checklist Prelube Test — MAK #1 (21/08/2026)',
                            'Prelube awal bulan aman',
                            'Prelube akhir bulan aman',
                            'Vibrasi CUMMINS #2 dalam batas standar',
                        ];

                        foreach ($expectedStrings as $needle) {
                            if (! str_contains($content, $needle)) {
                                return false;
                            }
                        }

                        $excludedProjectStrings = [
                            'Old embedded project HTML',
                            'id="har-formulir-daily-meeting"',
                            'Briefing Pemeliharaan Gabungan UL',
                            'id="har-formulir-logbook-mutasi"',
                            'Pembersihan AVR Unit 2',
                            'id="har-formulir-laporan-gangguan-lh05-',
                            'Gangguan LH05 Sensor Suhu Unit 2',
                            'id="pdm-part-jadwal-harian"',
                            'Monitoring Vibrasi Rutin PdM',
                            'id="pdm-part-jadwal-patrol-check"',
                            'Petugas Patrol PdM Unit 2',
                            'id="pdm-part-jadwal-5s5r"',
                            'id="pdm-part-jadwal-meeting"',
                            'id="pdm-part-kesiapan-apd"',
                            'Earplug Ruang Mesin PdM',
                            'id="pdm-part-sample-monitoring"',
                            'id="pdm-part-permit-to-work"',
                            'id="pdm-part-checklist-5s5r"',
                            'id="pdm-part-vibrasi"',
                            'id="pdm-part-realisasi-prediktif"',
                            'id="pdm-part-instruksi-kerja"',
                            'IK PENGAMBILAN SAMPEL PELUMAS PDM UJI',
                        ];

                        foreach ($excludedProjectStrings as $needle) {
                            if (str_contains($content, $needle)) {
                                return false;
                            }
                        }

                        // Unsaved Formulir Teknis (e.g. Hydrotest) renders 1 blank sheet instead of 1 per machine.
                        return substr_count($content, 'Formulir Checklist Hydrotest —') === 1;
                    })
                    ->where('content_styles', fn (string $styles): bool => ! str_contains($styles, '.pdm-v-')
                        && ! str_contains($styles, '.har-v-')),
                ),
            );

        // Laporan Project Pemeliharaan still carries its HAR project formulirs (Daily Meeting, etc.).
        $koordinatorHar = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $this->induk);
        $this->actingAs($koordinatorHar)
            ->get(route('har.laporan.document.edit', ['unit_id' => $this->induk->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('document', fn ($page) => $page
                    ->where('content', fn (string $content): bool => str_contains($content, 'Briefing Pemeliharaan Gabungan UL')
                        && ! str_contains($content, 'id="pdm-part-jadwal-harian"')),
                ),
            );

        // Laporan Project PdM still carries its own PdM schedules and inputs.
        $koordinatorPdm = $this->userWithRole(RoleName::KoordinatorPdm, $this->induk);
        $this->actingAs($koordinatorPdm)
            ->get(route('pdm.laporan.document.edit', ['unit_id' => $this->induk->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->loadDeferredProps('document', fn ($page) => $page
                    ->where('content', fn (string $content): bool => str_contains($content, 'Monitoring Vibrasi Rutin PdM')
                        && str_contains($content, 'Earplug Ruang Mesin PdM')),
                ),
            );
    }

    public function test_laporan_pemeliharaan_pdf_exports_cleanly(): void
    {
        $tlHar = $this->userWithRole(RoleName::TeamLeaderPemeliharaan, $this->induk);

        $response = $this->actingAs($tlHar)
            ->get(route('har.laporan.pengusahaan.pdf', [
                'service_unit_id' => $this->ul->id,
                'month' => 8,
                'year' => 2026,
                'download' => 1,
            ]));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));

        $reader = new Fpdi;
        $pages = $reader->setSourceFile(StreamReader::createByString((string) $response->getContent()));
        $this->assertGreaterThan(10, $pages);

        $orientations = collect(range(1, $pages))
            ->map(fn (int $page): string => $reader->getTemplateSize($reader->importPage($page))['orientation']);

        $this->assertSame('P', $orientations->first(), 'cover page must be portrait');
        $this->assertSame(['P'], $orientations->unique()->values()->all());
    }
}
