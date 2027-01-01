<?php

namespace Tests\Feature\Reports;

use App\Services\Reports\OrientationPdfMerger;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\TestCase;

class OrientationPdfMergerTest extends TestCase
{
    public function test_each_section_prints_on_its_own_page_in_its_orientation(): void
    {
        $body = '<div class="sec" id="a"><a href="#c">…</a></div>'
            .'<div class="sec wide" id="b">B</div>'
            .'<div class="sec wide" id="c">C</div>'
            .'<div class="sec" id="d">D</div>';

        $pdf = app(OrientationPdfMerger::class)->renderSections('', $body, 'sec', 'wide', 'Footer', unnumberedPages: 1);

        $this->assertSame('PLLP', $this->orientations($pdf));
    }

    public function test_the_limits_of_php_are_raised_but_never_lowered(): void
    {
        $memory = (string) ini_get('memory_limit');

        try {
            // The render process has 1024M: 512M halfway ended it without a word.
            ini_set('memory_limit', '1500M');
            OrientationPdfMerger::ensureResources(512, 180);
            $this->assertSame('1500M', ini_get('memory_limit'));

            ini_set('memory_limit', '-1');
            OrientationPdfMerger::ensureResources(512, 180);
            $this->assertSame('-1', ini_get('memory_limit'));
        } finally {
            ini_set('memory_limit', $memory);
        }
    }

    public function test_large_inline_photos_are_moved_to_downscaled_temp_files(): void
    {
        $photo = imagecreatetruecolor(3200, 2400);
        imagefill($photo, 0, 0, (int) imagecolorallocate($photo, 200, 30, 30));
        for ($i = 0; $i < 4000; $i++) {
            imagesetpixel($photo, random_int(0, 3199), random_int(0, 2399), (int) imagecolorallocate($photo, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        ob_start();
        imagejpeg($photo, null, 100);
        $jpeg = (string) ob_get_clean();
        $logo = 'data:image/png;base64,'.base64_encode(str_repeat('x', 100));
        $html = '<img src="'.$logo.'"><img src="data:image/jpeg;base64,'.base64_encode($jpeg).'">';

        [$result, $files] = app(OrientationPdfMerger::class)->externalizeLargeImages($html);

        try {
            $this->assertCount(1, $files);
            $this->assertStringContainsString($logo, $result, 'small images stay inline');
            $this->assertStringNotContainsString('data:image/jpeg', $result);
            $this->assertStringContainsString(str_replace(DIRECTORY_SEPARATOR, '/', $files[0]), $result);
            [$width, $height] = getimagesize($files[0]);
            $this->assertSame([1600, 1200], [$width, $height]);
        } finally {
            array_map('unlink', $files);
        }
    }

    public function test_a_report_with_large_photos_still_prints_every_section_and_cleans_up(): void
    {
        $photo = imagecreatetruecolor(2400, 1800);
        ob_start();
        imagejpeg($photo, null, 100);
        $img = '<img style="width:120px" src="data:image/jpeg;base64,'.base64_encode((string) ob_get_clean()).'">';
        $before = glob(storage_path('app/pdf-tmp/*')) ?: [];

        $pdf = app(OrientationPdfMerger::class)->renderSections(
            '',
            '<div class="sec" id="a">A'.$img.'</div><div class="sec wide" id="b">B'.$img.$img.'</div>',
            'sec', 'wide', 'Footer',
        );

        $this->assertSame('PL', $this->orientations($pdf));
        $this->assertSame($before, glob(storage_path('app/pdf-tmp/*')) ?: []);
    }

    public function test_a_nested_section_is_not_printed_twice(): void
    {
        $body = '<div class="sec" id="outer">Outer<div class="sec wide" id="inner">Inner</div></div>';

        $pdf = app(OrientationPdfMerger::class)->renderSections('', $body, 'sec', 'wide', 'Footer');

        $this->assertSame('P', $this->orientations($pdf));
    }

    public function test_a_body_without_sections_prints_whole_in_portrait(): void
    {
        $pdf = app(OrientationPdfMerger::class)->renderSections('', '<p>Isi bebas</p>', 'sec', 'wide', 'Footer');

        $this->assertSame('P', $this->orientations($pdf));
    }

    public function test_section_classes_match_whole_tokens_only(): void
    {
        $body = '<div class="sec" id="a">A</div><div class="section-like wide">not a section</div>';

        $pdf = app(OrientationPdfMerger::class)->renderSections('', $body, 'sec', 'wide', 'Footer');

        $this->assertSame('P', $this->orientations($pdf));
    }

    /**
     * One letter per page: P (portrait) or L (landscape).
     */
    private function orientations(string $pdf): string
    {
        $reader = new Fpdi;
        $count = $reader->setSourceFile(StreamReader::createByString($pdf));

        $orientations = '';
        for ($page = 1; $page <= $count; $page++) {
            $orientations .= $reader->getTemplateSize($reader->importPage($page))['orientation'];
        }

        return $orientations;
    }
}
