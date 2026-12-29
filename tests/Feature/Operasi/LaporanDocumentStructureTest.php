<?php

namespace Tests\Feature\Operasi;

use App\Enums\FuelType;
use App\Enums\RoleName;
use App\Enums\ScheduleGroupType;
use App\Http\Controllers\Operasi\DataTeknisController;
use App\Http\Controllers\Operasi\FlmMonitoringController;
use App\Http\Controllers\Operasi\InventarisController;
use App\Http\Controllers\Operasi\KondisiAbnormalController;
use App\Http\Controllers\Operasi\LaporanDocumentController;
use App\Http\Controllers\Operasi\MeetingShiftController;
use App\Http\Controllers\Operasi\PembuatanIkController;
use App\Models\AttendanceCode;
use App\Models\Employee;
use App\Models\EmployeePresence;
use App\Models\K3KondisiK3;
use App\Models\KondisiAbnormal;
use App\Models\Machine;
use App\Models\Operasi5s5rJadwal;
use App\Models\OperasiBlackstartJadwal;
use App\Models\OperasiCommissioningTest;
use App\Models\OperasiCommPeralatan;
use App\Models\OperasiDataTeknis;
use App\Models\OperasiFlmJadwal;
use App\Models\OperasiFlmMonitoring;
use App\Models\OperasiInventarisJadwal;
use App\Models\OperasiJadwalKegiatan;
use App\Models\OperasiMeetingShiftJadwal;
use App\Models\OperasiPatrolCheckEntry;
use App\Models\OperasiPatrolCheckMesin;
use App\Models\OperasiPatrolCheckTemplate;
use App\Models\OperasiPembuatanIk;
use App\Models\OperasiProgram5s5rItem;
use App\Models\OperasiReportDocument;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleEntry;
use App\Services\Operasi\OperasiReportTables;
use App\Services\Reports\Chart3d;
use App\Services\Reports\OrientationPdfMerger;
use App\Services\Reports\ReportWorkflowService;
use App\Services\Reports\ScopedHtmlFragment;
use App\Support\PdfPhoto;
use App\Support\PrintLogo;
use Database\Seeders\AttendanceCodeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Mockery;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * The Laporan Operasi Pembangkit document follows the official Daftar Isi:
 * I. Sampul, II. Daftar Isi, III. Lembar Pengesahan, IV. Resume Statistik
 * (with 3D charts), V. 17 Laporan Operasi points (landscape; point 10
 * Pembuatan Data Teknis removed because Jadwal Pembuatan Data Teknis KIT #sec-4-7
 * already prints it, Unsafe Action & Condition #sec-4-13 removed; the jadwal &
 * input points embed their own PDF view, Patrol Check & 5S5R print a compact
 * recap), VI. Lampiran (+ the full daily sheets in the downloaded PDF only).
 */
class LaporanDocumentStructureTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const REPORT = 'laporan-operasi-bulanan';

    /** @var list<int> */
    private const ACTIVE_POINTS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 11, 12, 14, 15, 16, 17, 18, 19];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_the_document_follows_the_daftar_isi_order(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $html = $this->content($unit, $engine);

        $ids = ['sec-1', 'sec-2', 'sec-pengesahan', 'sec-3'];
        foreach (self::ACTIVE_POINTS as $point) {
            $ids[] = 'sec-4-'.$point;
        }
        $ids[] = 'sec-5';

        $positions = array_map(fn (string $id): int|false => strpos($html, 'id="'.$id.'"'), $ids);

        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);
        $this->assertStringNotContainsString('id="sec-4-10"', $html);
        $this->assertStringNotContainsString('- Pembuatan data teknis', $html);
        // Unsafe Action & Unsafe Condition is no longer part of the Laporan Operasi.
        $this->assertStringNotContainsString('id="sec-4-13"', $html);
        $this->assertStringNotContainsString('Unsafe', $html);
    }

    public function test_every_laporan_operasi_point_is_landscape_and_the_jadwal_tables_are_always_printed(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $html = $this->content($unit, $engine);

        $this->assertStringNotContainsString('id="sec-4-10"', $html);

        foreach (self::ACTIVE_POINTS as $point) {
            $this->assertStringContainsString('<div class="op-section op-landscape" id="sec-4-'.$point.'">', $html, 'sec-4-'.$point);
        }

        // Jadwal & input points embed their own PDF view — never a red line.
        foreach ([2, 3, 4, 5, 6, 7, 8, 9, 11, 15, 17, 18, 19] as $point) {
            $section = $this->section($html, 'sec-4-'.$point);
            $this->assertStringNotContainsString('op-red-line', $section, 'sec-4-'.$point);
            $this->assertStringContainsString('class="op-v-', $section, 'sec-4-'.$point);
        }

        // Pembuatan patrol check: no Patrol Check Mesin saved this month → red line.
        $this->assertStringContainsString('op-red-line', $this->section($html, 'sec-4-12'));
        $this->assertStringContainsString('<div class="op-section" id="sec-5">', $html);
    }

    public function test_the_pengesahan_takes_its_signatories_from_the_employees(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $unit->update(['service_unit_id' => ServiceUnit::factory()->create()->id]);
        Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Adi Yusuf Sanjani N', 'position' => 'Team Leader Operasi']);
        Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Eric Agus Hasti Pradana', 'position' => 'Koordinator Operasi']);
        Employee::factory()->create(['unit_id' => null, 'service_unit_id' => $unit->service_unit_id, 'is_active' => true, 'name' => 'Zulkiflin', 'position' => 'Manager UL']);
        Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Fajar Project Leader', 'position' => 'Project Leader']);
        Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Gita Office Operasi', 'position' => 'Office Operasi']);
        // A free-text look-alike jabatan is never picked as signer.
        Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'name' => 'Bukan Penanda Tangan', 'position' => 'TL Operasi']);

        $section = $this->section($this->content($unit, $engine), 'sec-pengesahan');

        $this->assertStringContainsString('LEMBAR PENGESAHAN', $section);
        $this->assertStringContainsString('ADI YUSUF SANJANI N', $section);
        $this->assertStringContainsString('ERIC AGUS HASTI PRADANA', $section);
        $this->assertStringContainsString('ZULKIFLIN', $section);
        $this->assertStringContainsString('FAJAR PROJECT LEADER', $section);
        $this->assertStringNotContainsString('BUKAN PENANDA TANGAN', $section);
        $this->assertStringContainsString('Kendari, 1 September 2026', $section);

        // Tanda tangan laporan on the Resume Statistik (2026-12-16): Project Leader + Koordinator Operasi, no Office (staf).
        $resume = $this->section($this->content($unit, $engine), 'sec-3');
        $this->assertMatchesRegularExpression('/FAJAR PROJECT LEADER.*ERIC AGUS HASTI PRADANA/s', $resume);
        $this->assertStringNotContainsString('GITA OFFICE OPERASI', $resume);
    }

    public function test_a_point_with_data_shows_its_table_and_feeds_the_resume(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        Operasi5s5rJadwal::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 1,
            'pelaksana' => 'Regu A', 'rencana' => [1, 8], 'realisasi' => [1], 'target' => 2,
        ]);
        KondisiAbnormal::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 1,
            'uraian_kondisi' => 'Trip mesin #1', 'tanggal' => '2026-08-05',
            'is_gangguan' => 1, 'durasi_gangguan' => 2.5,
        ]);

        $html = $this->content($unit, $engine);

        foreach (['sec-4-3', 'sec-4-14'] as $id) {
            $section = $this->section($html, $id);
            $this->assertStringNotContainsString('op-red-line', $section, $id);
            $this->assertStringContainsString('Regu A', $section, $id);
        }

        $kondisi = $this->section($html, 'sec-4-15');
        $this->assertStringNotContainsString('op-red-line', $kondisi);
        $this->assertStringContainsString('Trip mesin #1', $kondisi);

        $resume = $this->section($html, 'sec-3');
        $this->assertStringContainsString('Jadwal 5S5R', $resume);
        $this->assertStringContainsString('50%', $resume);
        $this->assertSame(2, substr_count($resume, 'data:image/png;base64'), 'the 3D gauge & capaian charts');
        $this->assertMatchesRegularExpression('/<div class="op-section op-landscape" id="sec-3"/', $html);
        $this->assertStringContainsString('op-resume-note', $resume);
        $this->assertMatchesRegularExpression('/Capaian (tertinggi|setiap kegiatan)/', $resume);
    }

    public function test_the_resume_without_any_schedule_says_so_instead_of_showing_a_failure(): void
    {
        $kesimpulan = new \ReflectionMethod(OperasiReportTables::class, 'kesimpulan');

        $this->assertSame('Belum ada kegiatan operasi yang dijadwalkan bulan ini.', $kesimpulan->invoke(null, [['label' => 'FLM', 'target' => 0, 'realisasi' => 0]]));
        $this->assertSame('Capaian tertinggi: FLM (100%). Terendah: IK (50%).', $kesimpulan->invoke(null, [
            ['label' => 'IK', 'target' => 4, 'realisasi' => 2], ['label' => 'FLM', 'target' => 2, 'realisasi' => 2],
        ]));
        $this->assertSame('Capaian tertinggi: FLM (100%). Belum ada realisasi: IK.', $kesimpulan->invoke(null, [
            ['label' => 'IK', 'target' => 4, 'realisasi' => 0], ['label' => 'FLM', 'target' => 2, 'realisasi' => 2],
        ]));
        $this->assertSame(['kosong', 'kurang', 'kurang', 'cukup', 'cukup', 'baik'], array_map(Chart3d::capaianStatus(...), [null, 0.0, 59.4, 60.0, 89.4, 89.5]));
    }

    public function test_non_shift_starts_on_its_own_sheet_when_one_sheet_is_too_short(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $this->seed(AttendanceCodeSeeder::class);
        Employee::factory()->count(3)->create(['unit_id' => $unit->id, 'is_active' => true, 'regu' => 'A', 'position' => 'Operator']);
        Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'regu' => null, 'position' => 'Project Leader']);

        $this->assertSame(1, substr_count($this->section($this->content($unit, $engine), 'sec-4-1'), '<table class="op-js"'));

        Employee::factory()->count(20)->create(['unit_id' => $unit->id, 'is_active' => true, 'regu' => 'B', 'position' => 'Operator']);

        $this->assertSame(2, substr_count($this->section($this->content($unit, $engine), 'sec-4-1'), '<table class="op-js"'));
    }

    public function test_every_jadwal_and_input_source_renders_its_table(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $period = ['unit_id' => $unit->id, 'year' => 2026, 'month' => 8];

        OperasiFlmJadwal::query()->create($period + ['section' => 'rutin', 'shift' => 'A', 'label' => 'REALISASI FLM', 'row_type' => 'mark', 'days' => ['1' => 'v', '2' => 'v'], 'target' => 4]);
        OperasiMeetingShiftJadwal::query()->create($period + ['label' => 'Meeting Regu B', 'row_type' => 'mark', 'days' => ['3' => 'v'], 'target' => 2]);
        OperasiInventarisJadwal::query()->create($period + ['uraian' => 'Inventaris Tools', 'shift' => 'C', 'rencana' => [5], 'realisasi' => [5], 'target' => 1]);
        OperasiPembuatanIk::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'nama' => 'IK Start Mesin', 'pic' => 'Andi', 'months' => ['8' => '1']]);
        OperasiDataTeknis::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'nama' => 'Data Teknis Genset', 'pic' => 'Budi', 'months' => ['8' => '1']]);
        OperasiBlackstartJadwal::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'uraian' => 'Cek Baterai Blackstart', 'rencana' => ['8-1'], 'realisasi' => ['8-1']]);
        OperasiCommPeralatan::query()->create(['unit_id' => $unit->id, 'year' => 2026, 'nama_peralatan' => 'COMPRESOR 1', 'beban_50' => ['8-2']]);
        OperasiCommissioningTest::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $engine->id,
            'year' => 2026,
            'no_urut' => 1,
            'nama_mesin' => mb_strtoupper($engine->name),
            'section' => 'A. PEMBUATAN DATA TEKNIKS',
            'beban_50' => ['8-2'],
            'beban_75' => ['8-2'],
            'beban_100' => ['8-2'],
        ]);
        K3KondisiK3::query()->create($period + ['kategori' => 'Unsafe Condition', 'temuan' => 'Kabel terkelupas', 'lokasi' => 'Ruang Panel', 'keterangan' => 'Open']);
        OperasiFlmMonitoring::factory()->create($period + ['mesin' => 'Sensor Coolant Temp']);

        $html = $this->content($unit, $engine);

        $expected = [
            'sec-4-2' => 'REALISASI FLM',
            'sec-4-2-monitoring' => 'Sensor Coolant Temp',
            'sec-4-4' => 'Meeting Regu B',
            'sec-4-5' => 'Inventaris Tools',
            'sec-4-6' => 'IK Start Mesin',
            'sec-4-7' => 'Data Teknis Genset',
            'sec-4-8' => 'Cek Baterai Blackstart',
            'sec-4-9' => 'COMPRESOR 1',
            'sec-4-11' => mb_strtoupper($engine->name),
        ];
        // The K3 unsafe condition is reported by K3, not in the Laporan Operasi.
        $this->assertStringNotContainsString('Kabel terkelupas', $html);

        $this->assertStringNotContainsString('id="sec-4-10"', $html);

        foreach ($expected as $id => $text) {
            $section = $this->section($html, $id);
            $this->assertStringNotContainsString('op-red-line', $section, $id);
            $this->assertStringContainsString($text, $section, $id);
        }

        $resume = $this->section($html, 'sec-3');
        $this->assertStringContainsString('Jadwal First Line Maintenance (Rutin)', $resume);
        $this->assertStringContainsString('Jadwal Pemeriksaan Instalasi Blackstart', $resume);
    }

    public function test_the_pdf_merges_portrait_and_landscape_pages(): void
    {
        [$unit, $engine] = $this->unitWithEngine();

        $response = $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))
            ->get(route('operasi.laporan.document.pdf', [
                'report' => self::REPORT, 'unit_id' => $unit->id, 'engine_id' => $engine->id,
                'month' => 8, 'year' => 2026,
            ]));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');

        $reader = new Fpdi;
        $count = $reader->setSourceFile(StreamReader::createByString((string) $response->getContent()));
        $orientations = '';
        for ($page = 1; $page <= $count; $page++) {
            $orientations .= $reader->getTemplateSize($reader->importPage($page))['orientation'];
        }

        // Sampul, Daftar Isi, Pengesahan portrait; Resume, the 18 active points + monitoring/kegiatan landscape; Lampiran portrait.
        $this->assertMatchesRegularExpression('/^P{3,}L{19,}P$/', $orientations);
    }

    /**
     * @return array{0: Unit, 1: Machine}
     */
    public function test_the_pembuatan_patrol_check_shows_the_patrol_check_mesin_of_every_machine(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        foreach (['DEUTZ BV #1', 'DAIHATSU #3'] as $name) {
            OperasiPatrolCheckMesin::query()->create([
                'unit_id' => $unit->id, 'machine_id' => null, 'nama_mesin' => $name, 'year' => 2026, 'month' => 8,
                'items' => [['no' => 1, 'system' => 'LUBRICATING SYSTEM', 'peralatan' => 'Lube Oil Line Pipe', 'checks' => ['1' => 'v']]],
                'shift_pagi' => [], 'shift_sore' => [], 'shift_malam' => [], 'catatan' => 'Kebocoran kecil',
            ]);
        }
        // Another month and another unit stay out.
        OperasiPatrolCheckMesin::query()->create(['unit_id' => $unit->id, 'nama_mesin' => 'MESIN JULI', 'year' => 2026, 'month' => 7, 'items' => []]);

        $section = $this->section($this->content($unit, $engine), 'sec-4-12');

        // The report body prints the compact recap per machine — not the full forms.
        $this->assertStringNotContainsString('op-red-line', $section);
        $this->assertStringNotContainsString('op-v-operasi-input-patrol-check-mesin-pdf', $section);
        $this->assertStringContainsString('Rekapitulasi Patrol Check per Mesin', $section);
        $this->assertStringContainsString('DAIHATSU #3', $section);
        $this->assertStringContainsString('DEUTZ BV #1', $section);
        $this->assertStringContainsString('Kebocoran kecil', $section);
        $this->assertStringContainsString('VI. Lampiran', $section);
        $this->assertStringNotContainsString('MESIN JULI', $section);
        $this->assertLessThan(strpos($section, 'DEUTZ BV #1'), strpos($section, 'DAIHATSU #3'));

        // The full form of every machine is a Lampiran of the downloaded PDF.
        $lampiran = app(OperasiReportTables::class)->lampiran($unit, 8, 2026)['html'];
        $this->assertStringContainsString('id="sec-lampiran-patrol"', $lampiran);
        $this->assertStringContainsString('class="op-v-operasi-input-patrol-check-mesin-pdf"', $lampiran);
        $this->assertStringContainsString('Lube Oil Line Pipe', $lampiran);
        $this->assertStringNotContainsString('MESIN JULI', $lampiran);
        $this->assertStringNotContainsString('id="sec-lampiran-5s5r"', $lampiran);
    }

    public function test_the_pembuatan_patrol_check_includes_poasia_checklist_entries_without_signatures(): void
    {
        $unit = Unit::factory()->create(['code' => 'PLTD-POASIA', 'name' => 'PLTD Poasia', 'is_active' => true]);
        $template = OperasiPatrolCheckTemplate::query()->where('code', 'poasia-checklist')->firstOrFail();
        $engine = Machine::factory()->forUnit($unit)->create([
            'name' => 'MIRRLEES #1',
            'fuel_type' => FuelType::HsdOnly,
            'patrol_check_template_id' => $template->id,
        ]);

        $parent = OperasiPatrolCheckMesin::query()->create([
            'unit_id' => $unit->id,
            'machine_id' => $engine->id,
            'nama_mesin' => $engine->name,
            'year' => 2026,
            'month' => 8,
            'format' => OperasiPatrolCheckMesin::FORMAT_CHECKLIST,
        ]);

        OperasiPatrolCheckEntry::query()->create([
            'patrol_check_mesin_id' => $parent->id,
            'tanggal' => '2026-08-10',
            'shift' => 'Pagi',
            'jam' => '09:00',
            'operator_name' => 'Budi Poasia',
            'items' => [[
                'no' => 1,
                'system' => 'MESIN',
                'peralatan' => 'Block Cam',
                'applicable' => ['getar' => true, 'bunyi' => true, 'suhu' => true, 'tek_level' => false, 'bocor_visual' => true],
                'checked' => ['getar' => true, 'bunyi' => true, 'suhu' => true, 'tek_level' => false, 'bocor_visual' => true],
                'status' => 'TN',
                'catatan' => 'Perlu pengecekan baut',
            ]],
            'catatan' => 'Tindak lanjut shift sore',
        ]);

        $section = $this->section($this->content($unit, $engine), 'sec-4-12');

        // Recap: the Tidak Normal finding with its petugas & note.
        $this->assertStringNotContainsString('op-red-line', $section);
        $this->assertStringContainsString('Temuan Tidak Normal', $section);
        $this->assertStringContainsString('Budi Poasia', $section);
        $this->assertStringContainsString('Block Cam', $section);
        $this->assertStringContainsString('Perlu pengecekan baut', $section);
        $this->assertStringNotContainsString('Mengetahui,', $section);

        $lampiran = app(OperasiReportTables::class)->lampiran($unit, 8, 2026)['html'];
        $this->assertStringContainsString('POA-OPR-CHK-01', $lampiran);
        $this->assertStringNotContainsString('Mengetahui,', $lampiran);
    }

    public function test_the_laporan_5s5r_section_includes_per_shift_per_day_program_5s5r_input(): void
    {
        [$unit, $engine] = $this->unitWithEngine();

        OperasiProgram5s5rItem::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'day' => 10,
            'shift' => 'Sore',
            'tanggal' => '2026-08-10',
            'minggu' => 2,
            'program' => 'resik',
            'detail' => 'Membersihkan area ruang mesin',
            'pic' => 'Operator Shift B (Sore)',
            'kondisi_awal' => 'Kurang Baik',
            'membersihkan' => true,
            'merapikan' => true,
            'progres' => '76-100',
            'kondisi_akhir' => 'Baik',
            'jumlah' => 3,
            'keterangan' => 'Pembersihan lantai mesin Mirrlees shift sore',
        ]);

        $section = $this->section($this->content($unit, $engine), 'sec-4-14');

        // Recap: matrix per program x tanggal, per-shift summary and the Kurang Baik finding.
        $this->assertStringNotContainsString('op-red-line', $section);
        $this->assertStringNotContainsString('op-v-operasi-input-program-5s5r-pdf', $section);
        $this->assertStringContainsString('12. Laporan Pelaksanaan 5S5R', $section);
        $this->assertStringContainsString('Matriks Pelaksanaan', $section);
        $this->assertStringContainsString('10 Agustus 2026', $section);
        $this->assertStringContainsString('Shift Sore', $section);
        $this->assertStringContainsString('Operator Shift B (Sore)', $section);
        $this->assertStringContainsString('Pembersihan lantai mesin Mirrlees shift sore', $section);

        // The daily sheet (all shifts, with eviden photos) is a Lampiran of the downloaded PDF.
        $lampiran = app(OperasiReportTables::class)->lampiran($unit, 8, 2026)['html'];
        $this->assertStringContainsString('id="sec-lampiran-5s5r"', $lampiran);
        $this->assertStringContainsString('class="op-v-operasi-input-program-5s5r-pdf"', $lampiran);
        $this->assertStringContainsString('Membersihkan area ruang mesin', $lampiran);
    }

    public function test_an_unchanged_report_pdf_is_rendered_in_the_background_once_and_then_served_from_disk(): void
    {
        $this->useBackgroundPdfs();
        [$unit, $engine] = $this->unitWithEngine();
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $url = route('operasi.laporan.document.pdf', [
            'report' => self::REPORT, 'unit_id' => $unit->id, 'engine_id' => $engine->id, 'month' => 8, 'year' => 2026,
        ]);

        // The first visit gets the waiting page at once; the render runs after the response.
        $this->actingAs($user)->get($url)->assertOk()->assertSee('Menyiapkan PDF laporan', false);
        $this->actingAs($user)->get($url.'&pdf_status=1')->assertOk()->assertExactJson(['state' => 'ready']);
        $this->assertCount(1, Storage::disk('local')->allFiles('report-pdfs'));

        $merger = $this->mock(OrientationPdfMerger::class);
        $merger->shouldNotReceive('renderSections');

        $response = $this->actingAs($user)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertStringStartsWith('attachment;', (string) $this->actingAs($user)->get($url.'&download=1')->headers->get('Content-Disposition'));
    }

    public function test_a_failed_render_with_fewer_pages_than_sections_is_not_kept(): void
    {
        $this->useBackgroundPdfs();
        [$unit, $engine] = $this->unitWithEngine();
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $url = route('operasi.laporan.document.pdf', [
            'report' => self::REPORT, 'unit_id' => $unit->id, 'engine_id' => $engine->id, 'month' => 8, 'year' => 2026,
        ]);
        $blank = (new Fpdi)->Output('S');

        $merger = $this->mock(OrientationPdfMerger::class);
        $merger->shouldReceive('renderSections')->twice()->andReturn($blank);

        $this->actingAs($user)->get($url)->assertOk();
        $this->actingAs($user)->get($url.'&pdf_status=1')->assertExactJson(['state' => 'failed']);
        $this->actingAs($user)->get($url)->assertOk()->assertSee('PDF gagal dibuat', false)->assertSee('Coba lagi', false);

        // "Coba lagi" renders again.
        $this->actingAs($user)->get($url.'&pdf_retry=1')->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles('report-pdfs'));
    }

    public function test_the_pdf_renders_inline_when_background_rendering_is_off(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $user = $this->userWithRole(RoleName::KoordinatorOperasi, $unit);
        $url = route('operasi.laporan.document.pdf', [
            'report' => self::REPORT, 'unit_id' => $unit->id, 'engine_id' => $engine->id, 'month' => 8, 'year' => 2026,
        ]);

        $response = $this->actingAs($user)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_the_pdf_page_count_reads_fpdf_output(): void
    {
        $pdf = new Fpdi;
        $pdf->AddPage();
        $pdf->AddPage('L');
        $pdf->AddPage();

        $this->assertSame(3, LaporanDocumentController::pdfPageCount($pdf->Output('S')));
    }

    public function test_the_pdf_lampiran_links_print_a_dash_when_the_sheet_has_no_data(): void
    {
        $content = '<a href="#sec-lampiran-patrol">…</a><a href="#sec-lampiran-5s5r">…</a>';

        $this->assertSame('--', LaporanDocumentController::withPdfLampiran($content, ''));

        $lampiran = '<div class="op-section op-landscape" id="sec-lampiran-5s5r">LEMBAR</div>';
        $merged = LaporanDocumentController::withPdfLampiran($content, $lampiran);
        $this->assertStringStartsWith('-<a href="#sec-lampiran-5s5r">…</a>', $merged);
        $this->assertStringEndsWith($lampiran, $merged);
        $this->assertStringContainsString('<div class="page-break"></div>', $merged);
    }

    /** Background PDFs as in production, with the deferred render run at once. */
    private function useBackgroundPdfs(): void
    {
        config(['reports.pdf_background' => true, 'cache.stores.file' => ['driver' => 'array']]);
        Storage::fake('local');
        $this->withoutDefer();
    }

    private function unitWithEngine(): array
    {
        $unit = Unit::factory()->create();

        return [$unit, Machine::factory()->forUnit($unit)->create(['fuel_type' => FuelType::HsdOnly])];
    }

    private function content(Unit $unit, Machine $engine): string
    {
        $content = '';

        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))
            ->get(route('operasi.laporan.document.edit', [
                'report' => self::REPORT, 'unit_id' => $unit->id, 'engine_id' => $engine->id,
                'month' => 8, 'year' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$content): void {
                $page->loadDeferredProps('document', function (AssertableInertia $page) use (&$content): void {
                    $content = (string) $page->toArray()['props']['content'];
                });
            });

        return $content;
    }

    /**
     * The markup of one report section, up to the next one.
     */
    private function section(string $html, string $id): string
    {
        $start = strpos($html, 'id="'.$id.'"');
        $this->assertNotFalse($start, $id);
        $end = strpos($html, 'class="op-section', $start);

        return substr($html, $start, $end === false ? null : $end - $start);
    }

    public function test_the_jadwal_kegiatan_operasi_is_in_the_report_with_its_four_groups(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        OperasiJadwalKegiatan::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'grup' => 'harian', 'kegiatan' => 'Serah terima shift unik', 'target' => 20, 'jadwal' => [3, 4, 5]]);
        OperasiJadwalKegiatan::factory()->create(['unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'grup' => 'non_rutin', 'kegiatan' => 'Penanganan gangguan unik', 'target' => 0, 'jadwal' => [12], 'sort_order' => 1]);

        $html = $this->content($unit, $engine);

        $this->assertStringContainsString('href="#sec-4-1-kegiatan"', $html);
        $this->assertTrue(strpos($html, 'id="sec-4-1"') < strpos($html, 'id="sec-4-1-kegiatan"') && strpos($html, 'id="sec-4-1-kegiatan"') < strpos($html, 'id="sec-4-2"'));
        $section = $this->section($html, 'sec-4-1-kegiatan');
        $this->assertStringContainsString('class="op-v-', $section);
        foreach (['Serah terima shift unik', 'Penanganan gangguan unik', 'HARIAN', 'MINGGUAN', 'BULANAN', 'NON RUTIN'] as $text) {
            $this->assertStringContainsStringIgnoringCase($text, $section, $text);
        }

        $tables = app(OperasiReportTables::class)->build($unit, 8, 2026);
        $resume = collect($tables['resume']['rows'])->keyBy('deskripsi')['Jadwal Kegiatan Operasi (Harian, Mingguan, Bulanan & Non Rutin)'];
        $this->assertSame([20, 4], [$resume['target'], $resume['realisasi']]);
    }

    public function test_the_jadwal_shift_operator_carries_the_real_attendance(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $this->seed(AttendanceCodeSeeder::class);
        $operator = Employee::factory()->create(['unit_id' => $unit->id, 'is_active' => true, 'regu' => 'A', 'position' => 'Operator']);

        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $unit))->post(route('operator.absensi.store'), [
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8,
            'cells' => [['employee_id' => $operator->id, 'day' => 3, 'code' => 'P'], ['employee_id' => $operator->id, 'day' => 4, 'code' => 'P']],
        ])->assertRedirect();
        EmployeePresence::factory()->create(['unit_id' => $unit->id, 'employee_id' => $operator->id, 'work_date' => '2026-08-03', 'check_in_at' => '2026-08-03 00:00:00']);

        $section = $this->section($this->content($unit, $engine), 'sec-4-1');

        $this->assertStringContainsString('% Hadir', $section);
        $this->assertStringContainsString('op-js-mark-hadir', $section);
        $this->assertStringContainsString('op-absent', $section);
        $this->assertStringContainsString('50,0%', $section);
    }

    public function test_jadwal_shift_operator_includes_both_kerja_shift_and_non_shift_schedules(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $this->seed(AttendanceCodeSeeder::class);

        $shiftOp = Employee::factory()->create([
            'unit_id' => $unit->id,
            'is_active' => true,
            'regu' => 'A',
            'name' => 'Budi Shift Operator',
            'position' => 'Operator',
        ]);
        $nonShiftStaff = Employee::factory()->create([
            'unit_id' => $unit->id,
            'is_active' => true,
            'regu' => null,
            'name' => 'Siti Non Shift PL',
            'position' => 'Project Leader',
        ]);

        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $unit))->post(route('operator.absensi.store'), [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'cells' => [
                ['employee_id' => $shiftOp->id, 'day' => 1, 'code' => 'P'],
                ['employee_id' => $shiftOp->id, 'day' => 2, 'code' => 'S'],
                ['employee_id' => $nonShiftStaff->id, 'day' => 1, 'code' => 'P'],
                ['employee_id' => $nonShiftStaff->id, 'day' => 2, 'code' => 'OFF'],
            ],
        ])->assertRedirect();

        $section = $this->section($this->content($unit, $engine), 'sec-4-1');

        $this->assertStringNotContainsString('op-red-line', $section);
        $this->assertStringContainsString('KERJA SHIFT', $section);
        $this->assertStringContainsString('NON SHIFT', $section);
        $this->assertStringContainsString('Budi Shift Operator', $section);
        $this->assertStringContainsString('Siti Non Shift PL', $section);
        $this->assertStringContainsString('>S<', $section);
        $this->assertStringContainsString('>OFF<', $section);
    }

    public function test_jadwal_shift_operator_recovers_entries_saved_under_another_group_type(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $this->seed(AttendanceCodeSeeder::class);

        $operator = Employee::factory()->create([
            'unit_id' => $unit->id,
            'is_active' => true,
            'regu' => 'B',
            'name' => 'Andi Pindah Regu',
            'position' => 'Operator',
        ]);

        $nonShiftSchedule = WorkSchedule::query()->create([
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'group_type' => ScheduleGroupType::NonShift,
        ]);
        $malamCode = AttendanceCode::query()->where('code', 'M')->firstOrFail();

        WorkScheduleEntry::query()->create([
            'work_schedule_id' => $nonShiftSchedule->id,
            'employee_id' => $operator->id,
            'work_date' => '2026-08-05',
            'attendance_code_id' => $malamCode->id,
        ]);

        $section = $this->section($this->content($unit, $engine), 'sec-4-1');

        $this->assertStringNotContainsString('op-red-line', $section);
        $this->assertStringContainsString('Andi Pindah Regu', $section);
        $this->assertStringContainsString('>M<', $section);
    }

    public function test_saved_laporan_project_operasi_live_refreshes_jadwal_shift_section(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $this->seed(AttendanceCodeSeeder::class);

        $operator = Employee::factory()->create([
            'unit_id' => $unit->id,
            'is_active' => true,
            'regu' => 'C',
            'name' => 'Rudi Live Refresh',
            'position' => 'Operator',
        ]);

        OperasiReportDocument::query()->create([
            'unit_id' => $unit->id,
            'report_code' => self::REPORT,
            'engine_id' => $engine->id,
            'month' => 8,
            'year' => 2026,
            'format' => 'html',
            'content_version' => 15,
            'content_html' => '<div class="op-section op-landscape" id="sec-4-1"><div class="op-red-line"></div><div class="op-no-data-text">Belum ada jadwal shift operator untuk periode ini.</div></div><div class="page-break"></div><div class="op-section op-landscape" id="sec-4-1-kegiatan"><p>KEGIATAN</p></div>'
                .'<div class="page-break"></div><div class="op-section op-landscape" id="sec-4-12"><p>OLD PATROL SHEET</p></div>'
                .'<div class="page-break"></div><div class="op-section op-landscape" id="sec-4-14"><p>OLD 5S5R SHEET</p></div>'
                .'<div class="page-break"></div><div class="op-section op-landscape" id="sec-4-15"><p>KONDISI</p></div>',
        ]);

        $this->actingAs($this->userWithRole(RoleName::ProjectLeaderOperasi, $unit))->post(route('operator.absensi.store'), [
            'unit_id' => $unit->id,
            'year' => 2026,
            'month' => 8,
            'cells' => [
                ['employee_id' => $operator->id, 'day' => 6, 'code' => 'S'],
            ],
        ])->assertRedirect();

        $section = $this->section($this->content($unit, $engine), 'sec-4-1');

        $this->assertStringNotContainsString('Belum ada jadwal shift operator untuk periode ini.', $section);
        $this->assertStringContainsString('Rudi Live Refresh', $section);
        $this->assertStringContainsString('>S<', $section);

        // Points 11 & 12 of a saved document are re-rendered as the live recap.
        $content = $this->content($unit, $engine);
        $this->assertStringNotContainsString('OLD PATROL SHEET', $content);
        $this->assertStringNotContainsString('OLD 5S5R SHEET', $content);
        $this->assertStringContainsString('11. Pembuatan Patrol Check', $this->section($content, 'sec-4-12'));
        $this->assertStringContainsString('12. Laporan Pelaksanaan 5S5R', $this->section($content, 'sec-4-14'));
        $this->assertStringContainsString('KONDISI', $content);

        $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))
            ->get(route('operasi.laporan.document.pdf', [
                'report' => self::REPORT,
                'unit_id' => $unit->id,
                'engine_id' => $engine->id,
                'month' => 8,
                'year' => 2026,
            ]))
            ->assertOk();
    }

    public function test_unsaved_jadwal_tables_print_the_default_rows_of_their_page(): void
    {
        [$unit] = $this->unitWithEngine();

        [, $meeting] = app(MeetingShiftController::class)->pdfView($unit, 8, 2026);
        $this->assertSame(
            ['Serah Terima Tugas (PAGI)', 'Meeting Shift (PAGI)', 'Serah Terima Tugas (SORE)', 'Meeting Shift (SORE)', 'PAGI (07.00 - 15.00)', 'SORE (15.00 - 23.00)'],
            array_column($meeting['rows'], 'label'),
        );
        $this->assertSame(31, $meeting['rows'][0]['target']);

        [, $inventaris] = app(InventarisController::class)->pdfView($unit, 8, 2026);
        $this->assertSame(['Inventarisasi Tools & Material Operasi — JADWAL'], array_column($inventaris['rows'], 'pelaksana'));

        [, $ik] = app(PembuatanIkController::class)->pdfView($unit, 8, 2026);
        $this->assertSame(['IK Pengoperasian Mesin', 'IK Penggantian filter bbm'], array_column($ik['rows'], 'nama'));

        [, $dataTeknis] = app(DataTeknisController::class)->pdfView($unit, 8, 2026);
        $this->assertCount(7, $dataTeknis['rows']);
        $this->assertFalse($dataTeknis['has_saved']);

        $tables = app(OperasiReportTables::class)->build($unit, 8, 2026)['tables'];
        $this->assertStringContainsString('Serah Terima Tugas (PAGI)', $tables['meeting_shift']['body']);
        $this->assertStringContainsString('Inventarisasi Tools &amp; Material Operasi', $tables['inventarisasi']['body']);
        $this->assertStringContainsString('IK Penggantian filter bbm', $tables['pembuatan_ik']['body']);

        // A saved jadwal still prints only its own rows.
        OperasiMeetingShiftJadwal::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => 1, 'label' => 'Meeting Shift Khusus',
            'row_type' => 'mark', 'days' => ['3' => '1'], 'target' => 4, 'sort_order' => 0,
        ]);
        [, $meeting] = app(MeetingShiftController::class)->pdfView($unit, 8, 2026);
        $this->assertSame(['Meeting Shift Khusus'], array_column($meeting['rows'], 'label'));
        $this->assertSame([1, 25], [$meeting['rows'][0]['realisasi'], $meeting['rows'][0]['performance']]);
    }

    public function test_the_wide_landscape_tables_size_their_columns_to_the_page(): void
    {
        [$unit] = $this->unitWithEngine();

        foreach ([FlmMonitoringController::class, KondisiAbnormalController::class] as $controller) {
            [$view, $data] = app($controller)->pdfView($unit, 8, 2026);
            $html = view($view, $data)->render();

            $this->assertStringContainsString('table-layout: fixed', $html, $controller);
            $this->assertDoesNotMatchRegularExpression('/<th[^>]*style="width: \d+px/', $html, $controller);
            // Every column has its share; the grouping headers (colspan) have none.
            preg_match_all('/<th[^>]*style="width: ([\d.]+)%/', $html, $widths);
            $total = array_sum(array_map('floatval', $widths[1]));
            $this->assertEqualsWithDelta(100, $total, 0.5, $controller);
        }
    }

    public function test_the_lampiran_prints_every_patrol_entry_and_5s5r_day_as_its_own_section(): void
    {
        $unit = Unit::factory()->create(['code' => 'PLTD-POASIA', 'name' => 'PLTD Poasia', 'is_active' => true]);
        $template = OperasiPatrolCheckTemplate::query()->where('code', 'poasia-checklist')->firstOrFail();
        $engine = Machine::factory()->forUnit($unit)->create(['name' => 'MIRRLEES #1', 'fuel_type' => FuelType::HsdOnly, 'patrol_check_template_id' => $template->id]);
        $parent = OperasiPatrolCheckMesin::query()->create([
            'unit_id' => $unit->id, 'machine_id' => $engine->id, 'nama_mesin' => $engine->name,
            'year' => 2026, 'month' => 8, 'format' => OperasiPatrolCheckMesin::FORMAT_CHECKLIST,
        ]);
        foreach (['2026-08-10', '2026-08-11'] as $tanggal) {
            OperasiPatrolCheckEntry::query()->create([
                'patrol_check_mesin_id' => $parent->id, 'tanggal' => $tanggal, 'shift' => 'Pagi', 'jam' => '09:00',
                'operator_name' => 'Petugas '.$tanggal, 'items' => [], 'catatan' => '',
            ]);
        }
        foreach ([10, 11] as $day) {
            OperasiProgram5s5rItem::query()->create([
                'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'day' => $day, 'shift' => 'Pagi',
                'tanggal' => sprintf('2026-08-%02d', $day), 'minggu' => 2, 'program' => 'resik',
                'detail' => 'Resik hari '.$day, 'pic' => 'Operator', 'kondisi_awal' => 'Baik',
                'progres' => '76-100', 'kondisi_akhir' => 'Baik', 'jumlah' => 1,
            ]);
        }

        $html = app(OperasiReportTables::class)->lampiran($unit, 8, 2026)['html'];

        // 2 patrol entries + 2 days of 5S5R, each its own section; the id & kop only on the first sheet.
        $this->assertSame(4, substr_count($html, 'class="op-section op-landscape"'));
        $this->assertSame(1, substr_count($html, 'id="sec-lampiran-patrol"'));
        $this->assertSame(1, substr_count($html, 'id="sec-lampiran-5s5r"'));
        $this->assertSame(1, substr_count($html, 'LAMPIRAN — DOKUMEN PATROL CHECK MESIN'));
        // "Hal. n" keeps the earlier sheets unchanged when a new entry is added.
        $this->assertStringContainsString('Hal. 1', $html);
        $this->assertStringContainsString('Hal. 2', $html);
        $this->assertStringNotContainsString('Hal. 1/2', $html);
        $this->assertLessThan(strpos($html, 'Resik hari 11'), strpos($html, 'Resik hari 10'));
    }

    public function test_the_jadwal_shift_operator_looks_like_the_operator_sheet(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $this->seed(AttendanceCodeSeeder::class);
        Employee::factory()->create([
            'unit_id' => $unit->id, 'is_active' => true, 'regu' => 'A', 'is_shift_leader' => true,
            'name' => 'Budi Leader', 'position' => 'Operator', 'nip' => '7726114KDN',
        ]);

        $section = $this->section($this->content($unit, $engine), 'sec-4-1');

        $this->assertStringContainsString('class="op-js"', $section);
        foreach (['NIP', 'Jabatan', 'Rekap Jadwal', 'Kehadiran (Absen)', '% Hadir', '7726114KDN', 'Regu A', 'Leader', 'KERJA SHIFT', '· 1 ORANG'] as $text) {
            $this->assertStringContainsString($text, $section);
        }
        // 1 Aug 2026 is a Saturday, 2 Aug a Sunday: highlighted like the page.
        $this->assertMatchesRegularExpression('/op-js-weekend[^>]*>Sab</', $section);
        $this->assertMatchesRegularExpression('/op-js-weekend[^>]*>Min</', $section);
    }

    public function test_static_styles_cover_every_scope_and_saved_pdf_renders_without_rebuilding_body(): void
    {
        [$unit, $engine] = $this->unitWithEngine();
        $tables = app(OperasiReportTables::class);
        $staticCss = $tables->staticStyles();
        $built = $tables->build($unit, 8, 2026);

        $scopes = array_values(array_unique(array_column($built['tables'], 'scope')));
        $this->assertNotEmpty($scopes);
        foreach ($scopes as $scope) {
            $this->assertStringContainsString('.'.$scope.' ', $staticCss, $scope);
        }

        // Save a document matching the current version so pdf() takes the saved-HTML fast path.
        $savedHtml = $this->content($unit, $engine);
        OperasiReportDocument::query()->create([
            'unit_id' => $unit->id,
            'report_code' => self::REPORT,
            'engine_id' => $engine->id,
            'month' => 8,
            'year' => 2026,
            'format' => 'html',
            'content_version' => 17,
            'content_html' => $savedHtml,
        ]);

        // Mock build() to verify the saved HTML PDF path never rebuilds all 15 tables & 3D charts.
        $mock = Mockery::mock(OperasiReportTables::class, [
            app(ScopedHtmlFragment::class),
            app(Chart3d::class),
            app(ReportWorkflowService::class),
        ])->makePartial();
        $mock->shouldNotReceive('build');
        $this->instance(OperasiReportTables::class, $mock);

        $response = $this->actingAs($this->userWithRole(RoleName::KoordinatorOperasi, $unit))
            ->get(route('operasi.laporan.document.pdf', [
                'report' => self::REPORT,
                'unit_id' => $unit->id,
                'engine_id' => $engine->id,
                'month' => 8,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_pdf_thumbnails_are_right_sized_and_un_inline_logos_reverts_print_logo(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(1200, 900);
        imagefilledrectangle($image, 0, 0, 1200, 900, imagecolorallocate($image, 20, 80, 160));
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        Storage::disk('public')->put('test-evidence/sample.png', $png);

        foreach ([280, 480] as $maxSide) {
            $uri = PdfPhoto::dataUri('test-evidence/sample.png', maxSide: $maxSide);
            $this->assertNotNull($uri);
            $raw = base64_decode(substr($uri, strpos($uri, ',') + 1), true);
            $size = getimagesizefromstring((string) $raw);
            $this->assertIsArray($size);
            $this->assertLessThanOrEqual($maxSide, max($size[0], $size[1]));
        }

        $logoUri = PrintLogo::dataUri('logo/sidebar-logo.png', 'image/png');
        $this->assertNotNull($logoUri);
        $fragment = app(ScopedHtmlFragment::class)->extract('<body><img src="'.$logoUri.'"></body>', 'test-scope');
        $this->assertSame('<img src="/logo/sidebar-logo.png">', $fragment['body']);
    }
}
