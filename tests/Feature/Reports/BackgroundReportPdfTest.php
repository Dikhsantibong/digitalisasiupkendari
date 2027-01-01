<?php

namespace Tests\Feature\Reports;

use App\Services\Reports\BackgroundReportPdf;
use App\Services\Reports\SectionPdfRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Storage;
use Laravel\SerializableClosure\SerializableClosure;
use RuntimeException;
use Tests\TestCase;

class BackgroundReportPdfTest extends TestCase
{
    private const PDF = "%PDF-1.4\n%fake";

    protected function setUp(): void
    {
        parent::setUp();

        config(['reports.pdf_background' => true, 'cache.stores.file' => ['driver' => 'array']]);
        Storage::fake('local');
    }

    public function test_the_first_request_gets_the_waiting_page_and_renders_once_after_the_response(): void
    {
        $renders = 0;
        $render = function () use (&$renders): string {
            $renders++;

            return self::PDF;
        };

        $first = $this->respond('/laporan/pdf?unit_id=1', ['a'], $render);
        $this->assertStringContainsString('Menyiapkan PDF laporan', (string) $first->getContent());
        $this->assertStringContainsString('no-store', (string) $first->headers->get('Cache-Control'));
        $this->assertStringContainsString('pdf_status=1', (string) $first->getContent());

        // Other reviewers opening it meanwhile wait for the same render.
        $this->respond('/laporan/pdf?unit_id=1', ['a'], $render);
        $this->assertSame(0, $renders);
        $this->assertSame('rendering', $this->state(['a'], $render));

        app(DeferredCallbackCollection::class)->invoke();

        $this->assertSame(1, $renders);
        $this->assertSame('ready', $this->state(['a'], $render));

        $pdf = $this->respond('/laporan/pdf?unit_id=1', ['a'], $render);
        $this->assertSame(self::PDF, $pdf->getContent());
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertSame('inline; filename="Laporan.pdf"', $pdf->headers->get('Content-Disposition'));

        $download = $this->respond('/laporan/pdf?unit_id=1&download=1', ['a'], $render);
        $this->assertSame('attachment; filename="Laporan.pdf"', $download->headers->get('Content-Disposition'));
        $this->assertSame(1, $renders);
    }

    public function test_a_changed_report_renders_a_new_file_and_drops_the_old_one(): void
    {
        $this->withoutDefer();

        $this->respond('/laporan/pdf', ['v1'], fn (): string => self::PDF.'1');
        $this->assertSame(self::PDF.'1', $this->respond('/laporan/pdf', ['v1'], fn (): string => 'unused')->getContent());

        $this->respond('/laporan/pdf', ['v2'], fn (): string => self::PDF.'2');

        $this->assertSame([BackgroundReportPdf::path('laporan-1', BackgroundReportPdf::key(['v2']))], Storage::disk('local')->allFiles('report-pdfs'));
        $this->assertSame(self::PDF.'2', $this->respond('/laporan/pdf', ['v2'], fn (): string => 'unused')->getContent());
    }

    public function test_a_failed_render_shows_the_error_and_can_be_retried(): void
    {
        $this->withoutDefer();
        $attempts = 0;
        $render = function () use (&$attempts): string {
            $attempts++;

            return $attempts === 1 ? throw new RuntimeException('dompdf habis memori') : self::PDF;
        };

        $this->respond('/laporan/pdf', ['a'], $render);
        $this->assertSame('failed', $this->state(['a'], $render));

        $page = (string) $this->respond('/laporan/pdf', ['a'], $render)->getContent();
        $this->assertStringContainsString('PDF gagal dibuat: dompdf habis memori', $page);
        $this->assertStringContainsString('pdf_retry=1', $page);
        $this->assertSame(1, $attempts);

        $this->respond('/laporan/pdf?pdf_retry=1', ['a'], $render);
        $this->assertSame(2, $attempts);
        $this->assertSame('ready', $this->state(['a'], $render));
    }

    public function test_output_that_is_not_a_pdf_is_never_kept(): void
    {
        $this->withoutDefer();

        $this->respond('/laporan/pdf', ['a'], fn (): string => '');

        $this->assertSame('failed', $this->state(['a'], fn (): string => ''));
        $this->assertSame([], Storage::disk('local')->allFiles('report-pdfs'));
    }

    public function test_inline_mode_renders_every_time_and_keeps_nothing(): void
    {
        config(['reports.pdf_background' => false]);
        $renders = 0;
        $render = function () use (&$renders): string {
            $renders++;

            return self::PDF;
        };

        $this->assertSame(self::PDF, $this->respond('/laporan/pdf', ['a'], $render)->getContent());
        $this->assertSame(self::PDF, $this->respond('/laporan/pdf', ['a'], $render)->getContent());

        $this->assertSame(2, $renders);
        $this->assertSame([], Storage::disk('local')->allFiles('report-pdfs'));
    }

    public function test_a_render_whose_heartbeat_stops_restarts_once_then_reports_the_failure(): void
    {
        $renders = 0;
        $render = function () use (&$renders): string {
            $renders++;

            return self::PDF;
        };

        $this->respond('/laporan/pdf', ['a'], $render); // starts; the deferred render never runs (killed)
        $this->assertSame('rendering', $this->state(['a'], $render));

        $this->travel(4)->minutes();
        $this->assertSame('idle', $this->state(['a'], $render)); // dead → the page reloads and starts again

        $this->respond('/laporan/pdf', ['a'], $render);
        $this->assertSame('rendering', $this->state(['a'], $render));

        $this->travel(4)->minutes();
        $this->assertSame('failed', $this->state(['a'], $render));
        $this->assertStringContainsString('terhenti di server', (string) $this->respond('/laporan/pdf', ['a'], $render)->getContent());
        $this->assertSame(0, $renders);

        // "Coba lagi" starts from scratch.
        $this->withoutDefer();
        $this->respond('/laporan/pdf?pdf_retry=1', ['a'], $render);
        $this->assertSame('ready', $this->state(['a'], $render));
    }

    public function test_a_render_that_is_cut_off_goes_on_as_long_as_it_gets_further(): void
    {
        $workers = [];
        $render = function () use (&$workers): string {
            $workers[] = SectionPdfRenderer::$processLimit;

            return self::PDF;
        };

        // Cut off three times, every time some sections further (the finished ones are kept).
        foreach ([40, 80, 110] as $done) {
            $this->respond('/laporan/pdf', ['a'], $render);
            $this->rendered(['a'], $done, 112);
            $this->travel(4)->minutes();
            $this->assertSame('idle', $this->state(['a'], $render));
        }

        // Stuck where it was: the server cannot finish it.
        $this->respond('/laporan/pdf', ['a'], $render);
        $this->rendered(['a'], 110, 112);
        $this->travel(4)->minutes();
        $this->assertSame('failed', $this->state(['a'], $render));

        // "Coba lagi" does not ask for all the processes again.
        $this->withoutDefer();
        $this->respond('/laporan/pdf?pdf_retry=1', ['a'], $render);
        $this->assertSame('ready', $this->state(['a'], $render));
        $this->assertSame([2], $workers);
        $this->assertNull(SectionPdfRenderer::$processLimit);
    }

    public function test_the_failure_names_the_limit_that_ended_the_process(): void
    {
        $render = fn (): string => self::PDF;
        $report = app(BackgroundReportPdf::class);
        $ended = new \ReflectionMethod($report, 'recordSuddenEnd');
        $key = BackgroundReportPdf::key(['a']);

        foreach (['idle', 'failed'] as $state) {
            $this->respond('/laporan/pdf', ['a'], $render);
            $limit = ini_get('memory_limit');
            $ended->invoke($report, $key, 'laporan-1');
            ini_set('memory_limit', (string) $limit);

            // No waiting for the heartbeat: the process itself said that it ended.
            $this->assertSame($state, $this->state(['a'], $render));
        }

        $this->assertStringContainsString('batas waktu PHP', (string) $this->respond('/laporan/pdf', ['a'], $render)->getContent());
    }

    public function test_the_status_reports_the_sections_done(): void
    {
        $render = function (): string {
            SectionPdfRenderer::$progress?->__invoke(7, 24);
            $status = json_decode((string) $this->respond('/laporan/pdf?pdf_status=1', ['a'], fn (): string => '')->getContent(), true);
            $this->assertSame(['state' => 'rendering', 'done' => 7, 'total' => 24], $status);

            return self::PDF;
        };

        $this->withoutDefer();
        $this->respond('/laporan/pdf', ['a'], $render);

        $this->assertSame('ready', $this->state(['a'], $render));
        $this->assertNull(SectionPdfRenderer::$progress);
    }

    public function test_the_cleanup_runs_after_the_render_or_at_once_when_nothing_renders(): void
    {
        $cleaned = 0;
        $cleanup = function () use (&$cleaned): void {
            $cleaned++;
        };

        app(BackgroundReportPdf::class)->respond(Request::create('/laporan/pdf'), 'laporan-1', ['a'], fn (): string => self::PDF, 'Laporan.pdf', $cleanup);
        $this->assertSame(0, $cleaned); // the render still needs the temp files

        app(DeferredCallbackCollection::class)->invoke();
        $this->assertSame(1, $cleaned);

        // Already on disk: nothing to render, cleaned at once.
        app(BackgroundReportPdf::class)->respond(Request::create('/laporan/pdf'), 'laporan-1', ['a'], fn (): string => self::PDF, 'Laporan.pdf', $cleanup);
        $this->assertSame(2, $cleaned);
    }

    public function test_the_render_process_runs_a_job_file(): void
    {
        $file = storage_path('framework/testing/report-'.bin2hex(random_bytes(4)).'.job');
        @mkdir(dirname($file), 0775, true);
        $marker = 'dijalankan';
        file_put_contents($file, serialize([
            'identity' => 'laporan-1',
            'path' => BackgroundReportPdf::path('laporan-1', BackgroundReportPdf::key(['a'])),
            'key' => BackgroundReportPdf::key(['a']),
            'render' => new SerializableClosure(static fn (): string => self::PDF.$marker),
            'cleanup' => null,
        ]));

        $this->artisan('reports:render-pdf', ['job' => $file])->assertSuccessful();

        $this->assertFileDoesNotExist($file);
        $this->assertSame(self::PDF.'dijalankan', Storage::disk('local')->get(BackgroundReportPdf::path('laporan-1', BackgroundReportPdf::key(['a']))));
        $this->artisan('reports:render-pdf', ['job' => $file])->assertFailed();
    }

    /**
     * The last heartbeat of a render that got this far.
     *
     * @param  list<string>  $keyParts
     */
    private function rendered(array $keyParts, int $done, int $total): void
    {
        $report = app(BackgroundReportPdf::class);
        (new \ReflectionMethod($report, 'beat'))->invoke($report, BackgroundReportPdf::key($keyParts), $done, $total);
    }

    /**
     * @param  list<string>  $keyParts
     */
    private function respond(string $uri, array $keyParts, \Closure $render): Response
    {
        return app(BackgroundReportPdf::class)->respond(Request::create($uri), 'laporan-1', $keyParts, $render, 'Laporan.pdf');
    }

    /**
     * @param  list<string>  $keyParts
     */
    private function state(array $keyParts, \Closure $render): string
    {
        return json_decode((string) $this->respond('/laporan/pdf?pdf_status=1', $keyParts, $render)->getContent(), true)['state'];
    }
}
