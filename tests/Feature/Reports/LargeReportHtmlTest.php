<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Services\Reports\OrientationPdfMerger;
use App\Support\SafeRegex;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * A saved report with multi-MB base64 photos printed one blank PDF page in
 * production (user, 2026-12-08): without PCRE JIT a regex over the HTML hit the
 * backtrack limit, returned null and `(string) null` wiped the whole body.
 */
class LargeReportHtmlTest extends TestCase
{
    private string $previousJit;

    protected function setUp(): void
    {
        parent::setUp();

        // Production runs PCRE without JIT, where pcre.backtrack_limit applies.
        $this->previousJit = (string) ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
    }

    protected function tearDown(): void
    {
        ini_set('pcre.jit', $this->previousJit);

        parent::tearDown();
    }

    public function test_embedding_assets_keeps_a_report_with_large_photos(): void
    {
        $html = '<p>Isi laporan</p><img src="/logo/sidebar-logo.png">'.$this->photo().$this->photo();

        $embedded = $this->embedder()->embed($html);

        $this->assertStringContainsString('<p>Isi laporan</p>', $embedded);
        $this->assertStringNotContainsString('src="/logo/sidebar-logo.png"', $embedded, 'the logo is still inlined');
    }

    public function test_a_failing_regex_keeps_the_html_and_logs_it(): void
    {
        Log::spy();
        ini_set('pcre.backtrack_limit', '10');

        try {
            $html = '<a>'.str_repeat('x', 500).'</b>';
            $this->assertSame($html, SafeRegex::replace('#<a>(?:x|xx)*</a>#', '-', $html));
        } finally {
            ini_restore('pcre.backtrack_limit');
        }

        Log::shouldHaveReceived('warning')->once();
    }

    public function test_large_photos_are_extracted_without_regex_and_named_by_content(): void
    {
        $photo = $this->photo();
        $html = '<p>A</p>'.$photo.'<p>B</p>'.$photo;
        $merger = app(OrientationPdfMerger::class);
        $directory = OrientationPdfMerger::temporaryImageDirectory();

        [$result, $files] = $merger->externalizeLargeImages($html, $directory);

        try {
            $this->assertCount(1, $files, 'the same photo is written once');
            $this->assertStringNotContainsString('base64,', $result);
            $this->assertStringStartsWith('<p>A</p><img src="', $result);
            $this->assertStringContainsString('<p>B</p>', $result);
            $this->assertSame(2, substr_count($result, str_replace(DIRECTORY_SEPARATOR, '/', $files[0])));
        } finally {
            OrientationPdfMerger::removeImageFiles($files, $directory);
        }

        $this->assertDirectoryDoesNotExist($directory);
    }

    private function photo(): string
    {
        $image = imagecreatetruecolor(2600, 2000);
        for ($i = 0; $i < 30000; $i++) {
            imagesetpixel($image, random_int(0, 2599), random_int(0, 1999), random_int(0, 0xFFFFFF));
        }
        ob_start();
        imagejpeg($image, null, 100);

        return '<img src="data:image/jpeg;base64,'.base64_encode((string) ob_get_clean()).'">';
    }

    private function embedder(): object
    {
        return new class
        {
            use EmbedsReportLogo;

            public function embed(string $html): string
            {
                return $this->embedAssets($html);
            }
        };
    }
}
