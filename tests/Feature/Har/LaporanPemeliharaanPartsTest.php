<?php

namespace Tests\Feature\Har;

use App\Enums\RoleName;
use App\Http\Controllers\Har\DailyMeetingController;
use App\Http\Controllers\Har\DocumentController;
use App\Http\Controllers\Har\LembarController;
use App\Http\Controllers\Har\Program5s5rController;
use App\Models\HarDailyMeeting;
use App\Models\HarInstruksiKerja;
use App\Models\HarLaporanGangguan;
use App\Models\HarLogbookMutasi;
use App\Models\HarProgram5s5rEvidence;
use App\Models\HarProgram5s5rItem;
use App\Models\KondisiAbnormal;
use App\Models\Machine;
use App\Models\Unit;
use App\Services\Har\HarDocumentBuilder;
use App\Services\Har\HarDocumentGridBuilder;
use App\Services\Reports\SectionPdfRenderer;
use App\Support\HarLembar\HarLembars;
use App\Support\PdfPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Laporan Pemeliharaan Pembangkit carries the HAR formulir & input data
 * (Logbook Mutasi, LH-05, Daily Meeting, Rekap & Abnormal Gangguan, Patrol
 * Check) and prints portrait + landscape pages merged into one PDF.
 */
class LaporanPemeliharaanPartsTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    public function test_saved_formulir_and_input_data_reach_the_report(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $machine = Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'Mesin Uji #3']);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        $period = ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026];

        $this->actingAs($user)->post(route('har.formulir.logbook-mutasi.store'), [
            'unit_id' => $unit->id, 'tanggal' => '2026-08-12',
            'absensi' => [['nama' => 'Mekanik Logbook', 'jabatan' => 'Mekanik']],
            'apd' => [['item' => 'HELM', 'keterangan' => 'Lengkap']],
            'rutin' => [['uraian' => 'PATROL CEK', 'keterangan' => 'Normal']],
            'non_rutin' => [['uraian' => 'Overhaul pompa transfer logbook', 'keterangan' => 'Selesai']],
            'kondisi_k3' => [],
        ])->assertSessionHasNoErrors();

        Storage::fake('public');

        $this->actingAs($user)->post(route('har.formulir.daily-meeting.store'), [
            'unit_id' => $unit->id,
            'tanggal' => '2026-08-14',
            'acara' => 'Meeting HAR Uji',
            'peserta' => [['nama' => 'Peserta Meeting Uji']],
            'eviden' => [UploadedFile::fake()->image('meeting.jpg', 1200, 900)],
        ])->assertSessionHasNoErrors();

        HarLaporanGangguan::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'tanggal_laporan' => '2026-08-20', 'gejala' => 'Gejala LH05 getaran tinggi',
        ]);
        HarLaporanGangguan::query()->create([
            'unit_id' => $unit->id, 'year' => 2026, 'tanggal_laporan' => '2026-07-20', 'gejala' => 'Gejala bulan lain',
        ]);

        $this->actingAs($user)->post(route('har.input.laporan-gangguan.store'), $period + ['rows' => [
            ['tanggal_kejadian' => '2026-08-08', 'no_unit' => 'CUM #7', 'tindakan' => 'Ganti O ring rekap', 'sistem' => 'Sistem Pelumas', 'status' => 'Close'],
        ]])->assertSessionHasNoErrors();

        $this->actingAs($user)->post(route('har.input.abnormal-gangguan.store'), $period + ['rows' => [
            ['uraian' => 'Bocor BBM abnormal uji', 'jenis' => 'MESIN', 'tanggal' => '2026-08-20', 'abnormal' => 1, 'durasi_abnormal' => 2, 'eviden_file' => UploadedFile::fake()->image('abnormal.jpg', 800, 600)],
        ]])->assertSessionHasNoErrors();

        $this->actingAs($user)->post(route('har.input.lembar.store', ['lembar' => 'patrol-check-pemeliharaan']), $period + [
            'machine_id' => $machine->id,
            'rows' => [['section' => 'fuel', 'fields' => ['peralatan' => 'PT Pump'], 'cells' => ['main' => ['d3' => 'N']]]],
            'evidence_files' => [UploadedFile::fake()->image('patrol.jpg', 800, 600)],
        ])->assertSessionHasNoErrors();

        $builder = app(HarDocumentBuilder::class);
        $data = $builder->build($unit, 8, 2026);
        $parts = collect($data['parts'])->keyBy('key');

        foreach (['daily-meeting', 'logbook-mutasi', 'tabel-laporan-gangguan', 'tabel-abnormal-gangguan', "lembar-patrol-check-pemeliharaan-{$machine->id}"] as $key) {
            $this->assertTrue($parts[$key]['saved'], $key);
        }
        $this->assertSame('portrait', $parts['logbook-mutasi']['orientation']);
        $this->assertSame('landscape', $parts['tabel-laporan-gangguan']['orientation']);
        // Only the LH-05 of the selected month is embedded.
        $this->assertCount(1, $parts->filter(fn (array $part): bool => str_starts_with($part['key'], 'laporan-gangguan-lh05')));

        $body = $builder->bodyHtml($data);
        foreach (['Overhaul pompa transfer logbook', 'Peserta Meeting Uji', 'Gejala LH05 getaran tinggi', 'Ganti O ring rekap', 'Bocor BBM abnormal uji', 'PT Pump', 'Mesin Uji #3'] as $text) {
            $this->assertStringContainsString($text, $body);
        }
        $this->assertStringNotContainsString('Gejala bulan lain', $body);
        // No rowspan body cells in the 5S5R table (dompdf breaks them across pages) and
        // tabel columns sized in % so they fit the report's margins.
        $this->assertStringNotContainsString('<td rowspan', $parts['program-5s5r']['body']);
        $this->assertDoesNotMatchRegularExpression('/<th[^>]*width: \d+px/', $parts['tabel-laporan-gangguan']['body']);
        $this->assertStringContainsString('href="#part-logbook-mutasi"', $body);
        $this->assertStringContainsString('class="har-section har-landscape" id="sec-5"', $body);

        // The editor gets each fragment's scoped styles; the grid carries the tables.
        $this->assertStringContainsString('.'.$parts['logbook-mutasi']['scope'], $builder->contentStyles($data));
        $this->assertStringContainsString('Ganti O ring rekap', json_encode(app(HarDocumentGridBuilder::class)->build($data)));
    }

    public function test_the_pdf_merges_portrait_and_landscape_pages(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);

        $response = $this->actingAs($this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit))
            ->get(route('har.laporan.document.pdf', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $reader = new Fpdi;
        $pages = $reader->setSourceFile(StreamReader::createByString((string) $response->getContent()));
        $orientations = collect(range(1, $pages))->map(fn (int $page): string => $reader->getTemplateSize($reader->importPage($page))['orientation']);

        $this->assertSame('P', $orientations->first(), 'cover is portrait');
        $this->assertEqualsCanonicalizing(['P', 'L'], $orientations->unique()->values()->all());
    }

    public function test_multi_entry_parts_are_split_per_item_with_single_toc_entry(): void
    {
        Storage::fake('public');
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);

        // Two Daily Meetings
        foreach ([['2026-08-03', 'Meeting Pertama'], ['2026-08-17', 'Meeting Kedua']] as [$date, $acara]) {
            HarDailyMeeting::query()->create([
                'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'tanggal' => $date,
                'acara' => $acara, 'peserta' => [], 'eviden' => [], 'input_by' => $user->id,
            ]);
        }

        // Two Logbook Mutasi days
        foreach ([['2026-08-04', 'Rutin Logbook Hari 4'], ['2026-08-18', 'Rutin Logbook Hari 18']] as [$date, $uraian]) {
            HarLogbookMutasi::query()->create([
                'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'tanggal' => $date,
                'absensi' => [], 'apd' => [], 'rutin' => [['uraian' => $uraian, 'keterangan' => 'OK']],
                'non_rutin' => [], 'kondisi_k3' => [], 'input_by' => $user->id,
            ]);
        }

        // Two Program 5S5R days
        foreach ([5, 19] as $day) {
            HarProgram5s5rItem::query()->create([
                'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'day' => $day,
                'tanggal' => sprintf('2026-08-%02d', $day), 'minggu' => max(1, (int) ceil($day / 7)),
                'shift' => 'Pagi', 'program' => 'ringkas', 'detail' => "Detail 5S5R Hari {$day}",
                'pic' => 'Pemeliharaan', 'kondisi_awal' => 'Baik', 'input_by' => $user->id,
            ]);
        }

        // Two Instruksi Kerja docs
        foreach (['IK Pertama Uji', 'IK Kedua Uji'] as $idx => $judul) {
            HarInstruksiKerja::query()->create([
                'unit_id' => $unit->id, 'kop' => 'INSTRUKSI KERJA', 'judul' => $judul,
                'tanggal' => sprintf('2026-08-%02d', 10 + $idx), 'sort_order' => $idx + 1,
                'sections' => [['judul' => 'ALAT', 'bernomor' => true, 'gaya' => 'bullet', 'lanjut' => false, 'pengantar' => '', 'butir' => [['teks' => "Alat {$judul}", 'sub' => []]]]],
                'input_by' => $user->id,
            ]);
        }

        $builder = app(HarDocumentBuilder::class);
        $data = $builder->build($unit, 8, 2026);
        $parts = collect($data['parts']);

        $meetingParts = $parts->filter(fn (array $p): bool => $p['key'] === 'daily-meeting' || str_starts_with($p['key'], 'daily-meeting-'))->values();
        $logbookParts = $parts->filter(fn (array $p): bool => $p['key'] === 'logbook-mutasi' || str_starts_with($p['key'], 'logbook-mutasi-'))->values();
        $fiveSParts = $parts->filter(fn (array $p): bool => $p['key'] === 'program-5s5r' || str_starts_with($p['key'], 'program-5s5r-d'))->values();
        $ikParts = $parts->filter(fn (array $p): bool => $p['key'] === 'instruksi-kerja' || str_starts_with($p['key'], 'instruksi-kerja-'))->values();

        $this->assertCount(2, $meetingParts);
        $this->assertCount(2, $logbookParts);
        $this->assertCount(2, $fiveSParts);
        $this->assertCount(2, $ikParts);

        foreach ([$meetingParts, $logbookParts, $fiveSParts, $ikParts] as $group) {
            $this->assertTrue($group[0]['toc']);
            $this->assertFalse($group[1]['toc']);
        }

        $body = $builder->bodyHtml($data);
        foreach ([
            'Meeting Pertama', 'Meeting Kedua',
            'Rutin Logbook Hari 4', 'Rutin Logbook Hari 18',
            'Detail 5S5R Hari 5', 'Detail 5S5R Hari 19',
            'IK Pertama Uji', 'IK Kedua Uji',
        ] as $text) {
            $this->assertStringContainsString($text, $body);
        }

        foreach (['#part-daily-meeting', '#part-logbook-mutasi', '#part-program-5s5r', '#part-instruksi-kerja'] as $href) {
            $this->assertSame(1, substr_count($body, 'href="'.$href.'"'), "Expected single TOC link for {$href}");
        }
        $this->assertStringNotContainsString('href="#part-daily-meeting-', $body);
        $this->assertStringNotContainsString('href="#part-logbook-mutasi-', $body);
        $this->assertStringNotContainsString('href="#part-program-5s5r-d', $body);
        $this->assertStringNotContainsString('href="#part-instruksi-kerja-', $body);

        $response = $this->actingAs($user)
            ->get(route('har.laporan.document.pdf', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]));
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    /**
     * User (2026-12-31): the PDF waited minutes on "Bagian 40 dari 41", one table holding the whole month.
     */
    public function test_a_long_month_prints_as_several_sheets_but_stays_one_table_in_the_document(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);
        KondisiAbnormal::query()->insert(array_map(fn (int $number): array => [
            'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'no_urut' => $number,
            'uraian_kondisi' => sprintf('Temuan uji %03d', $number), 'tanggal' => '2026-08-10', 'is_abnormal' => 1,
        ], range(1, 85)));

        $data = app(HarDocumentBuilder::class)->build($unit, 8, 2026);
        $limits = (new \ReflectionClassConstant(DocumentController::class, 'ROWS_PER_SHEET'))->getValue();
        // A renamed view would silently print as one table again.
        $this->assertSame([], array_diff(array_keys($limits), array_column($data['parts'], 'scope')));
        $this->assertCount(1, array_filter($data['parts'], fn (array $part): bool => str_contains($part['body'], 'Temuan uji')));

        $printed = [];
        $recorder = new class($printed) extends SectionPdfRenderer
        {
            /** @param  list<string>  $printed */
            public function __construct(private array &$printed) {}

            public function renderMany(string $styles, array $parts): array
            {
                array_push($this->printed, ...array_column($parts, 'html'));

                return parent::renderMany($styles, $parts);
            }
        };
        $this->app->instance(SectionPdfRenderer::class, $recorder);

        $this->actingAs($user)
            ->get(route('har.laporan.document.pdf', ['unit_id' => $unit->id, 'month' => 8, 'year' => 2026]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $sheets = array_values(array_filter($printed, fn (string $html): bool => str_contains($html, 'Temuan uji')));
        $this->assertCount(2, $sheets);
        preg_match_all('/Temuan uji (\d+)/', implode('', $sheets), $rows);
        $this->assertSame(range(1, 85), array_map(intval(...), $rows[1]));
        $this->assertStringContainsString('id="part-tabel-abnormal-gangguan"', $sheets[0]);
        $this->assertStringNotContainsString('id="part-tabel-abnormal-gangguan"', $sheets[1]);
        $this->assertStringContainsString('TOTAL', $sheets[1]);
    }

    public function test_har_photos_are_resized_and_daily_meeting_signatures_are_flattened(): void
    {
        Storage::fake('public');
        $cacheDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pdf-photo-har-test-'.uniqid();
        config()->set('reports.pdf_photo_cache', $cacheDir);

        try {
            $unit = Unit::factory()->create(['is_active' => true]);
            $user = $this->userWithRole(RoleName::KoordinatorPemeliharaan, $unit);

            // Large JPEG photo (1400x1050) for Daily Meeting, 5S5R, and Patrol Check evidence.
            $photo = imagecreatetruecolor(1400, 1050);
            imagefill($photo, 0, 0, imagecolorallocate($photo, 40, 110, 190));
            ob_start();
            imagejpeg($photo, null, 90);
            $photoBytes = (string) ob_get_clean();
            imagedestroy($photo);

            // Transparent PNG canvas signature (600x200).
            $sig = imagecreatetruecolor(600, 200);
            imagealphablending($sig, false);
            imagesavealpha($sig, true);
            imagefill($sig, 0, 0, imagecolorallocatealpha($sig, 0, 0, 0, 127));
            imageline($sig, 40, 100, 560, 120, imagecolorallocatealpha($sig, 0, 0, 0, 0));
            ob_start();
            imagepng($sig, null, 6);
            $sigBytes = (string) ob_get_clean();
            imagedestroy($sig);

            Storage::disk('public')->put('har-daily-meeting/test/eviden.jpg', $photoBytes);
            Storage::disk('public')->put('har-daily-meeting/test/sig.png', $sigBytes);
            Storage::disk('public')->put('har-5s5r/test/eviden.jpg', $photoBytes);
            Storage::disk('public')->put('har-lembar/test/eviden.jpg', $photoBytes);

            $meeting = HarDailyMeeting::query()->create([
                'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'tanggal' => '2026-08-10',
                'acara' => 'Uji Foto',
                'peserta' => [['uid' => 'u1', 'nama' => 'Tester', 'asal' => 'PLN', 'jabatan' => 'HAR', 'ttd' => 'har-daily-meeting/test/sig.png']],
                'eviden' => ['har-daily-meeting/test/eviden.jpg'],
                'input_by' => $user->id,
            ]);

            [, $meetingData] = app(DailyMeetingController::class)->pdfView($unit, collect([$meeting]));
            $evidenUri = $meetingData['meetings'][0]['eviden_images'][0];
            $sigUri = $meetingData['meetings'][0]['ttd_images'][0];

            $evidenSize = getimagesizefromstring((string) base64_decode(explode(',', $evidenUri, 2)[1]));
            $this->assertLessThanOrEqual(PdfPhoto::MAX_SIDE, max($evidenSize[0], $evidenSize[1]));

            $sigRaw = (string) base64_decode(explode(',', $sigUri, 2)[1]);
            $sigImg = imagecreatefromstring($sigRaw);
            $this->assertLessThanOrEqual(320, max(imagesx($sigImg), imagesy($sigImg)));
            $corner = imagecolorsforindex($sigImg, imagecolorat($sigImg, 0, 0));
            $this->assertSame(255, $corner['red']);
            $this->assertSame(255, $corner['green']);
            $this->assertSame(255, $corner['blue']);
            $this->assertSame(0, $corner['alpha'], 'signature PNG must be flattened on opaque white');
            imagedestroy($sigImg);

            HarProgram5s5rEvidence::query()->create([
                'unit_id' => $unit->id, 'year' => 2026, 'month' => 8, 'day' => 10,
                'tanggal' => '2026-08-10', 'minggu' => 2, 'shift' => 'Pagi',
                'path' => 'har-5s5r/test/eviden.jpg', 'sort_order' => 0, 'input_by' => $user->id,
            ]);
            [, $fiveSData] = app(Program5s5rController::class)->pdfView($unit, 8, 2026);
            $fiveSUri = $fiveSData['slots'][0]['evidence'][0]['url'];
            $fiveSSize = getimagesizefromstring((string) base64_decode(explode(',', $fiveSUri, 2)[1]));
            $this->assertLessThanOrEqual(PdfPhoto::MAX_SIDE, max($fiveSSize[0], $fiveSSize[1]));

            $lembar = HarLembars::find('patrol-check-pemeliharaan');
            $machine = Machine::factory()->create(['unit_id' => $unit->id]);
            $this->actingAs($user)->post(route('har.input.lembar.store', ['lembar' => $lembar->key()]), [
                'unit_id' => $unit->id, 'month' => 8, 'year' => 2026, 'machine_id' => $machine->id,
                'rows' => [['section' => 'fuel', 'fields' => ['peralatan' => 'Pump'], 'cells' => ['main' => ['d1' => 'N']]]],
                'evidence_files' => [UploadedFile::fake()->image('patrol.jpg', 1400, 1050)],
            ])->assertSessionHasNoErrors();
            [, $lembarData] = app(LembarController::class)->pdfView($lembar, $unit, 8, 2026, $machine);
            $patrolUri = $lembarData['evidence'][0]['url'];
            $patrolSize = getimagesizefromstring((string) base64_decode(explode(',', $patrolUri, 2)[1]));
            $this->assertLessThanOrEqual(PdfPhoto::MAX_SIDE, max($patrolSize[0], $patrolSize[1]));
        } finally {
            array_map('unlink', glob($cacheDir.DIRECTORY_SEPARATOR.'*') ?: []);
            @rmdir($cacheDir);
        }
    }

    public function test_document_builders_skip_unused_report_sections(): void
    {
        $unit = Unit::factory()->create(['is_active' => true]);
        $builder = app(HarDocumentBuilder::class);

        $project = $builder->build($unit, 8, 2026);
        $this->assertSame([], $project['report']['formulir']);
        $this->assertNotEmpty($project['report']['jadwal']);

        $pengusahaan = $builder->buildPengusahaan($unit, 8, 2026);
        $this->assertSame([], $pengusahaan['report']['jadwal']);
        $this->assertNotEmpty($pengusahaan['report']['formulir']);
    }
}
