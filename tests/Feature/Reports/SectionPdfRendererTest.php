<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Services\Reports\OrientationPdfMerger;
use App\Services\Reports\SectionPdfRenderer;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class SectionPdfRendererTest extends TestCase
{
    private string $cache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cache = storage_path('framework/testing/report-pdf-parts-'.bin2hex(random_bytes(4)));
        config(['reports.pdf_part_cache' => $this->cache, 'reports.pdf_workers' => 1]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->cache);

        parent::tearDown();
    }

    public function test_each_section_is_kept_by_content_and_reused(): void
    {
        $parts = [
            ['html' => '<div id="a">Satu</div>', 'orientation' => 'portrait', 'track' => ['a']],
            ['html' => '<div>Dua</div><div style="page-break-before: always">Tiga</div>', 'orientation' => 'landscape', 'track' => []],
        ];

        $first = app(SectionPdfRenderer::class)->renderMany('body{font-size:12px}', $parts);

        $this->assertSame([1, 2], array_column($first, 'pages'));
        $this->assertSame(['a' => 1], $first[0]['anchors']);
        $this->assertCount(4, File::allFiles($this->cache));

        // Kept parts are served as they are, without dompdf.
        foreach (File::allFiles($this->cache) as $file) {
            if ($file->getExtension() === 'pdf') {
                file_put_contents($file->getPathname(), '%PDF-kept');
            }
        }
        $again = app(SectionPdfRenderer::class)->renderMany('body{font-size:12px}', $parts);
        $this->assertSame(['%PDF-kept', '%PDF-kept'], array_column($again, 'pdf'));
        $this->assertSame(['a' => 1], $again[0]['anchors']);

        // Different CSS → rendered again.
        $restyled = app(SectionPdfRenderer::class)->renderMany('body{font-size:13px}', $parts);
        $this->assertStringStartsWith('%PDF-1.', $restyled[0]['pdf']);
    }

    public function test_a_photo_in_another_temp_folder_is_the_same_section(): void
    {
        $renderer = app(SectionPdfRenderer::class);
        $part = fn (string $folder): array => [
            'html' => '<p>Foto</p><img src="'.storage_path('app/pdf-tmp/'.$folder.'/abc.jpg').'">',
            'orientation' => 'portrait',
            'track' => [],
        ];

        $renderer->renderMany('', [$part('0123456789abcdef')]);
        $files = count(File::allFiles($this->cache));
        $renderer->renderMany('', [$part('fedcba9876543210')]);

        $this->assertSame($files, count(File::allFiles($this->cache)));
    }

    public function test_sections_go_to_parallel_workers_and_whatever_they_miss_renders_here(): void
    {
        config(['reports.pdf_workers' => 3]);
        Process::fake();

        $parts = array_map(fn (int $n): array => ['html' => "<p>Bagian {$n}</p>", 'orientation' => 'portrait', 'track' => []], range(1, 5));
        $results = app(SectionPdfRenderer::class)->renderMany('', $parts);

        // The fake workers wrote nothing: every section is still rendered, in order.
        $this->assertCount(5, $results);
        foreach ($results as $result) {
            $this->assertStringStartsWith('%PDF-1.', $result['pdf']);
            $this->assertSame(1, $result['pages']);
        }

        // Three processes: two workers and this one.
        Process::assertRanTimes(fn (PendingProcess $process): bool => in_array('reports:render-pdf-parts', (array) $process->command, true), 2);
        $this->assertSame([], glob(storage_path('app/pdf-tmp/parts-*')) ?: []);
    }

    public function test_auto_starts_no_more_processes_than_the_work_is_worth(): void
    {
        config(['reports.pdf_workers' => 'auto']);
        Process::fake();
        $part = fn (int $elements): array => ['html' => '<p>Isi</p>'.str_repeat('<!---->', $elements), 'orientation' => 'portrait', 'track' => []];
        $isWorker = fn (PendingProcess $process): bool => in_array('reports:render-pdf-parts', (array) $process->command, true);

        // A handful of small sections: starting a process takes longer than rendering them.
        app(SectionPdfRenderer::class)->renderMany('', array_map($part, [1, 2, 3, 4, 5]));
        Process::assertRanTimes($isWorker, 0);

        // ± 28.000 elements are worth three processes (fewer on a server with fewer cores).
        app(SectionPdfRenderer::class)->renderMany('', array_map($part, [9000, 9001, 9002, 10]));
        Process::assertRanTimes($isWorker, min(3, SectionPdfRenderer::workers()) - 1);
    }

    public function test_what_the_workers_finish_is_kept_even_when_one_of_them_stops(): void
    {
        config(['reports.pdf_workers' => 2]);
        $queue = [];
        Process::fake(function (PendingProcess $process) use (&$queue) {
            $jobs = json_decode((string) file_get_contents(last((array) $process->command)), true);
            $queue = array_column($jobs, 'index');

            // Delivers its first section and has begun the second when the server cuts it off.
            $this->assertTrue(SectionPdfRenderer::claim($jobs[0]));
            file_put_contents($jobs[0]['pdf'], '%PDF-worker-'.$jobs[0]['index']);
            file_put_contents($jobs[0]['meta'], json_encode(['pages' => 1, 'anchors' => [], 'seconds' => 0.4]));
            $this->assertTrue(SectionPdfRenderer::claim($jobs[1]));

            return Process::result(errorOutput: 'killed', exitCode: 137);
        });

        $part = fn (string $html): array => ['html' => $html, 'orientation' => 'portrait', 'track' => []];
        $results = app(SectionPdfRenderer::class)->renderMany('', [
            $part('<img src="data:image/png;base64,'.str_repeat('A', 60_000).'">'),
            $part('<table>'.str_repeat('<tr><td>1</td></tr>', 300).'</table>'),
            $part('<p>Tiga</p>'),
        ]);

        // Fullest first by the number of elements, not by the length of an inline photo.
        $this->assertSame([1, 2, 0], $queue);
        $this->assertSame(['pdf' => '%PDF-worker-1', 'pages' => 1, 'anchors' => []], $results[1]);
        $this->assertStringStartsWith('%PDF-1.', $results[0]['pdf']);
        $this->assertStringStartsWith('%PDF-1.', $results[2]['pdf']);
        $this->assertCount(6, File::allFiles($this->cache));
    }

    public function test_a_section_goes_to_the_first_process_that_asks(): void
    {
        $claim = storage_path('framework/testing/claim-'.bin2hex(random_bytes(4)));

        $this->assertTrue(SectionPdfRenderer::claim(['claim' => $claim]));
        $this->assertFalse(SectionPdfRenderer::claim(['claim' => $claim]));

        File::delete($claim);
    }

    public function test_a_slow_render_names_its_slowest_sections_in_the_log(): void
    {
        Log::spy();
        $renderer = app(SectionPdfRenderer::class);
        (fn () => $this->seconds = [0 => 1.24, 1 => 9.5])->call($renderer);
        $parts = [['html' => '<div class="har-section" id="sec-1">'], ['html' => '<div class="har-section" id="part-lembar">']];

        (fn () => $this->logWhenSlow(3.0, $parts, 2))->call($renderer);
        Log::shouldNotHaveReceived('info');

        (fn () => $this->logWhenSlow(21.3, $parts, 2))->call($renderer);
        Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $context['slowest'] === 'part-lembar 9.5s, sec-1 1.2s' && $context['seconds'] === 21.3);
    }

    public function test_the_worker_command_renders_its_manifest(): void
    {
        $directory = storage_path('framework/testing/worker-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/0.html', SectionPdfRenderer::document('', '<p id="x">Halo</p>', 'landscape'));
        file_put_contents($directory.'/1.claim', '');
        file_put_contents($directory.'/manifest.json', json_encode(array_map(fn (int $index): array => [
            'index' => $index, 'claim' => "{$directory}/{$index}.claim", 'document' => $directory.'/0.html', 'orientation' => 'landscape', 'track' => ['x'],
            'pdf' => "{$directory}/{$index}.pdf", 'meta' => "{$directory}/{$index}.json",
        ], [0, 1])));

        $this->artisan('reports:render-pdf-parts', ['manifest' => $directory.'/manifest.json'])->assertSuccessful();

        $this->assertStringStartsWith('%PDF-1.', (string) file_get_contents($directory.'/0.pdf'));
        $meta = json_decode((string) file_get_contents($directory.'/0.json'), true);
        $this->assertSame([1, ['x' => 1]], [$meta['pages'], $meta['anchors']]);
        $this->assertIsNumeric($meta['seconds']);
        // Claimed by another process: left alone.
        $this->assertFileDoesNotExist($directory.'/1.pdf');

        File::deleteDirectory($directory);
    }

    public function test_daftar_isi_page_numbers_follow_the_sections_rendered_one_by_one(): void
    {
        $body = '<div class="sec" id="cover">Sampul</div>'
            .'<div class="sec" id="toc"><a href="#one">x</a> <a href="#two">x</a></div>'
            .'<div class="sec land" id="one">Satu<div style="page-break-before: always">lanjut</div></div>'
            .'<div class="sec" id="two">Dua</div>';

        $pdf = app(OrientationPdfMerger::class)->renderSections('', $body, 'sec', 'land', 'FOOTER', unnumberedPages: 1);

        $this->assertSame(5, preg_match_all('#/Type\s*/Page(?![s\w])#', $pdf));
    }

    public function test_the_pdf_logo_is_a_small_copy_of_the_pln_logo(): void
    {
        $embedder = new class
        {
            use EmbedsReportLogo;

            public function embed(string $html): string
            {
                return $this->embedAssets($html);
            }
        };

        $html = $embedder->embed('<img src="/logo/sidebar-logo.png">');

        $this->assertMatchesRegularExpression('#src="data:image/png;base64,([^"]+)"#', $html);
        preg_match('#base64,([^"]+)"#', $html, $match);
        $size = getimagesizefromstring((string) base64_decode($match[1]));
        $this->assertSame(600, $size[0]);
    }
}
