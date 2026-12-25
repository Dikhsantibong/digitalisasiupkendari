<?php

namespace Tests\Feature\Reports;

use App\Models\User;
use App\Services\Reports\BackgroundReportPdf;
use App\Services\Reports\MergedReportPdf;
use App\Services\Reports\OrientationPdfMerger;
use App\Services\Reports\SectionPdfRenderer;
use App\Services\Reports\SectionStyles;
use App\Support\DetachedArtisan;
use App\Support\PrintLogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use Tests\TestCase;

/**
 * What makes a report PDF quick (user, 2026-12-21) without changing the print:
 * only the CSS a section can use, opaque letterhead logos, one copy of every
 * image, and status / file links that do not build the report again.
 */
class ReportPdfSpeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_section_keeps_every_rule_that_can_match_it(): void
    {
        $css = '/* a; {b} */ body{margin:0} .tabel td, .lain td{padding:1px} #sec-1 .judul{color:red} .lain{color:blue}'
            .' @page{margin:10mm} @media print{.tabel{width:100%}.lain{width:1%}} td:not(.lain){top:0} [src$=".png"]{left:0}'
            .' .tabel.lain{right:0} .judul:before{content:"x"}';
        $html = '<div class="judul tabel" id="sec-1"><table><tr><td>A</td></tr></table></div>';

        $kept = SectionStyles::for($css, $html);

        foreach (['body{margin:0}', '.tabel td{padding:1px}', '#sec-1 .judul{color:red}', '@page{margin:10mm}', '.tabel{width:100%}', 'td:not(.lain){top:0}', '[src$=".png"]{left:0}', '.judul:before{content:"x"}'] as $rule) {
            $this->assertStringContainsString($rule, $kept);
        }
        foreach (['color:blue', 'width:1%', 'right:0', '.lain td'] as $dropped) {
            $this->assertStringNotContainsString($dropped, $kept);
        }

        // Cannot be read for certain: everything stays.
        $this->assertSame($css, SectionStyles::for($css, '<div class=judul>x</div>'));
    }

    public function test_the_page_prints_the_same_with_only_its_own_css(): void
    {
        $css = 'body{font-family:"DejaVu Sans";font-size:11px} .t td{border:1px solid #000;padding:3px} .t .h{background:#eee;font-weight:bold} '
            .implode(' ', array_map(fn (int $n): string => ".x{$n} td, #y{$n}{color:red;padding:{$n}px}", range(1, 40)));
        $html = '<table class="t"><tr><td class="h">Judul</td><td>Isi</td></tr></table>';
        $render = fn (string $styles): string => (string) preg_replace('#/(CreationDate|ModDate|ID)[^\n]*#', '', SectionPdfRenderer::renderDocument(SectionPdfRenderer::document($styles, $html, 'portrait'), 'portrait', [])['pdf']);

        $this->assertLessThan(strlen($css) / 4, strlen(SectionStyles::for($css, $html)));
        $this->assertSame($render($css), $render(SectionStyles::for($css, $html)));
    }

    public function test_the_letterhead_logo_is_opaque_except_on_a_cover(): void
    {
        $logo = 'data:image/png;base64,'.base64_encode(PrintLogo::png(public_path('logo/sidebar-logo.png')));
        $section = '<div class="op-section"><img src="'.$logo.'"></div>';
        $cover = '<div class="op-section op-cover"><img src="'.$logo.'"></div>';

        $flat = PrintLogo::withoutTransparency($section);
        preg_match('#base64,([^"]+)"#', $flat, $match);
        $png = (string) base64_decode($match[1]);

        $this->assertSame(2, ord($png[25]), 'colour type 2 = no alpha channel');
        $this->assertSame(600, getimagesizefromstring($png)[0]);
        $this->assertSame($cover, PrintLogo::withoutTransparency($cover));
    }

    public function test_the_same_image_of_several_sections_is_stored_once(): void
    {
        $image = imagecreatetruecolor(60, 60);
        for ($i = 0; $i < 900; $i++) {
            imagesetpixel($image, $i % 60, intdiv($i, 60), $i * 7919);
        }
        ob_start();
        imagepng($image);
        $uri = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
        $body = implode('', array_map(fn (int $n): string => '<div class="sec"><p>Bagian '.$n.'</p><img src="'.$uri.'"></div>', range(1, 4)));

        $pdf = app(OrientationPdfMerger::class)->renderSections('', $body, 'sec', 'land', 'FOOTER');

        $this->assertSame(4, preg_match_all('#/Type\s*/Page(?![s\w])#', $pdf));
        $this->assertSame(1, preg_match_all('#/Subtype\s*/Image#', $pdf));
        $this->assertTrue(is_subclass_of(MergedReportPdf::class, Fpdi::class));
    }

    public function test_the_waiting_page_links_to_the_status_and_the_file_without_building_the_report_again(): void
    {
        config(['reports.pdf_background' => true, 'cache.stores.file' => ['driver' => 'array']]);
        Storage::fake('local');
        $this->withoutDefer();
        $user = User::factory()->create();
        $request = Request::create('/laporan/pdf?unit_id=1');
        $request->setUserResolver(fn (): User => $user);

        $page = (string) app(BackgroundReportPdf::class)->respond($request, 'laporan 1', ['a'], fn (): string => "%PDF-1.4\n%isi", 'Laporan Uji.pdf')->getContent();

        $status = $this->link($page, 'statusUrl');
        $file = $this->link($page, 'readyUrl');
        $this->assertStringStartsWith('/laporan-pdf/laporan-1/', $status);

        $this->actingAs($user)->get($status)->assertOk()->assertExactJson(['state' => 'ready']);
        $response = $this->actingAs($user)->get($file)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame("%PDF-1.4\n%isi", $response->getContent());
        $this->assertStringContainsString('immutable', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('Laporan%20Uji.pdf', (string) $response->headers->get('Content-Disposition'));

        // Only for the account that was allowed to open the report, and only as signed.
        $this->actingAs(User::factory()->create())->get($file)->assertForbidden();
        $this->actingAs($user)->get($file.'0')->assertForbidden();
        $this->actingAs($user)->get(str_replace('laporan-1', 'laporan-2', $file))->assertForbidden();

        Storage::disk('local')->deleteDirectory('report-pdfs');
        $this->actingAs($user)->get($file)->assertNotFound();
    }

    public function test_guests_do_not_reach_the_links(): void
    {
        $this->get('/laporan-pdf/laporan-1/'.str_repeat('a', 40).'/status')->assertRedirect(route('login'));
    }

    public function test_an_unchanged_pdf_is_not_sent_again_to_the_same_browser(): void
    {
        config(['reports.pdf_background' => true, 'cache.stores.file' => ['driver' => 'array']]);
        Storage::fake('local');
        $this->withoutDefer();
        $open = fn (array $server = []) => app(BackgroundReportPdf::class)
            ->respond(Request::create('/laporan/pdf', server: $server), 'laporan-1', ['a'], fn (): string => "%PDF-1.4\n%isi", 'Laporan.pdf');
        $open();

        $first = $open();
        $again = $open(['HTTP_IF_NONE_MATCH' => $first->headers->get('ETag')]);

        $this->assertSame(200, $first->getStatusCode());
        $this->assertSame(304, $again->getStatusCode());
        $this->assertSame('', $again->getContent());
    }

    public function test_the_render_process_gets_the_system_variables_and_a_writable_temp_folder_on_windows(): void
    {
        $environment = (new \ReflectionMethod(DetachedArtisan::class, 'environment'))->invoke(null);

        if (PHP_OS_FAMILY !== 'Windows') {
            $this->assertSame([], $environment);

            return;
        }

        $this->assertDirectoryIsWritable($environment['TEMP']);
        $this->assertSame($environment['TEMP'], $environment['TMP']);
        $this->assertSame([], array_diff_key(getenv(), $environment));
    }

    private function link(string $page, string $name): string
    {
        $this->assertSame(1, preg_match('/var '.$name.' = (.+);/', $page, $match));

        return (string) json_decode(preg_replace("/^JSON\.parse\('(.*)'\)$/", '$1', $match[1]) ?? '');
    }
}
