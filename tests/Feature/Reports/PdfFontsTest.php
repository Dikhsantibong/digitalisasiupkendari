<?php

namespace Tests\Feature\Reports;

use App\Services\Reports\SectionPdfRenderer;
use App\Support\PdfFonts;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use ReflectionClass;
use Tests\TestCase;

class PdfFontsTest extends TestCase
{
    private string $fonts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fonts = storage_path('framework/testing/pdf-fonts-'.bin2hex(random_bytes(4)));
        config(['reports.pdf_font_cache' => $this->fonts]);
        $this->forgetLoadedFonts();
    }

    protected function tearDown(): void
    {
        if (is_file($this->fonts)) {
            File::delete($this->fonts);
        }
        File::deleteDirectory($this->fonts);
        $this->forgetLoadedFonts();

        parent::tearDown();
    }

    public function test_every_document_carries_the_same_ready_made_font(): void
    {
        $first = $this->render('Tekanan 5 °C ± 0,5 — <b>✓ Normal</b>');
        $second = $this->render('Lembar lain: getaran, suhu, 12 m³');

        $this->assertSame(['KITSIP+DejaVuSans', 'KITSIP+DejaVuSans-Bold'], $this->fontNames($first));
        $this->assertSame(['KITSIP+DejaVuSans'], $this->fontNames($second));
        $this->assertCount(2, glob($this->fonts.'/*.ttf') ?: []);
        $this->assertCount(4, File::allFiles($this->fonts));

        // The same font stream in both: the merged report writes it once.
        $this->assertContains($this->fontStreams($second)[0], $this->fontStreams($first));
        $this->assertLessThan(100_000, strlen($second));
    }

    public function test_a_character_outside_the_kept_copy_is_printed_with_a_font_of_its_own(): void
    {
        // Cyrillic is not in the kept copy: that font is cut down for this document, the other one is not.
        $names = $this->fontNames($this->render('Ж <b>Tebal</b>'));

        $this->assertCount(2, $names);
        $this->assertStringStartsWith('SUB', $names[0]);
        $this->assertSame('KITSIP+DejaVuSans-Bold', $names[1]);
    }

    public function test_without_a_writable_folder_the_document_is_still_printed(): void
    {
        file_put_contents($this->fonts, 'a file where the folder should be');
        Log::spy();

        $names = $this->fontNames($this->render('Halo'));

        $this->assertCount(1, $names);
        $this->assertStringStartsWith('SUB', $names[0]);
    }

    private function render(string $html): string
    {
        $document = SectionPdfRenderer::document("body{font-family:'DejaVu Sans'}", '<p>'.$html.'</p>', 'portrait');

        return SectionPdfRenderer::renderDocument($document, 'portrait', [])['pdf'];
    }

    /**
     * @return list<string>
     */
    private function fontNames(string $pdf): array
    {
        preg_match_all('#/BaseFont /([\w+-]+)#', $pdf, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * @return list<string> the embedded TrueType files
     */
    private function fontStreams(string $pdf): array
    {
        preg_match_all('#/Length1 \d+[^>]*>>\s*stream\r?\n(.*?)\r?\nendstream#s', $pdf, $matches);

        return array_map(sha1(...), $matches[1]);
    }

    private function forgetLoadedFonts(): void
    {
        (new ReflectionClass(PdfFonts::class))->setStaticPropertyValue('loaded', []);
    }
}
