<?php

namespace Tests\Feature\Reports;

use App\Models\OperasiPatrolCheckMesin;
use App\Models\Unit;
use App\Services\Reports\OrientationPdfMerger;
use App\Services\Reports\PatrolChecklistRows;
use App\Services\Reports\ScopedHtmlFragment;
use App\Services\Reports\SectionPdfRenderer;
use App\Support\PdfCanvas;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\TestCase;

/**
 * User (2027-01-02): the Laporan Project Operasi took minutes and then stopped.
 * Its Patrol Check sheets are drawn instead of laid out; the page must not change.
 */
class PatrolChecklistRowsTest extends TestCase
{
    /**
     * @return array<string, array{0: array<int, array<string, mixed>>}>
     */
    public static function sheets(): array
    {
        $long = trim(str_repeat('Kebocoran pelumas pada sambungan pipa balik sudah dikencangkan dan dipantau ulang ', 6));

        return [
            'semua normal' => [[]],
            'temuan dengan catatan panjang' => [[6 => ['status' => 'TN', 'tindak_lanjut' => 'cm', 'catatan' => $long]]],
            'temuan pertama dan terakhir, pindah halaman' => [[
                1 => ['status' => 'TN', 'catatan' => 'Getar > 5 mm/s & "keras"'],
                ...array_fill_keys(range(8, 14), ['status' => 'TN', 'catatan' => $long]),
                25 => ['status' => 'TN', 'catatan' => 'Bocor'],
            ]],
            'nama terlalu panjang dan area lain' => [[
                3 => ['peralatan' => 'Turbo Charger Bank A dan Bank B sisi generator nomor dua'],
                4 => ['system' => 'KELISTRIKAN', 'peralatan' => 'Panel – 1 & 2'],
                5 => ['status' => ''],
            ]],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $changes
     */
    #[DataProvider('sheets')]
    public function test_the_drawn_rows_print_what_dompdf_lays_out(array $changes): void
    {
        [$css, $html] = $this->sheet($changes);
        $document = SectionPdfRenderer::document($css, $html, 'landscape');

        $laidOut = $this->drawing($document, drawn: false);
        $drawn = $this->drawing($document, drawn: true);

        $this->assertSame(array_column($laidOut, 'what'), array_column($drawn, 'what'));
        foreach ($laidOut as $index => $mark) {
            $this->assertEqualsWithDelta($mark['x'], $drawn[$index]['x'], 0.02, $mark['what']);
            $this->assertEqualsWithDelta($mark['y'], $drawn[$index]['y'], 0.02, $mark['what']);
        }
    }

    public function test_only_rows_it_can_draw_are_taken_from_dompdf(): void
    {
        [$css, $html] = $this->sheet([3 => ['peralatan' => 'Turbo Charger Bank A dan Bank B sisi generator nomor dua']]);
        $metrics = Pdf::setPaper('a4', 'landscape')->getDomPDF()->getFontMetrics();

        [$compact] = PatrolChecklistRows::compact($html, $metrics);

        $this->assertSame(24, substr_count($compact, 'data-checklist-row='));
        $this->assertStringContainsString('Turbo Charger Bank A', $compact);
        $this->assertStringNotContainsString('Komponen 04', $compact);
        // Anything that is not a checklist stays as it is.
        $this->assertFalse(PatrolChecklistRows::in('<table><tr class=""><td>1</td></tr></table>'));
        $this->assertSame('<table><tr class=""><td>1</td></tr></table>', PatrolChecklistRows::compact('<table><tr class=""><td>1</td></tr></table>', $metrics)[0]);
    }

    public function test_sheets_of_a_machine_share_documents_and_a_new_entry_renders_only_the_last_one(): void
    {
        $cache = storage_path('framework/testing/report-pdf-parts-'.bin2hex(random_bytes(4)));
        config(['reports.pdf_part_cache' => $cache, 'reports.pdf_workers' => 1]);

        $css = '';
        $section = function (int $number, string $machine, string $id = '') use (&$css): string {
            [$css, $html] = $this->sheet([], pageOffset: $number - 1, machine: $machine, items: 2);

            return '<div class="op-section op-landscape"'.$id.'>'.$html.'</div>';
        };
        $machine = fn (string $name, int $sheets, int $from = 1): string => implode('', array_map(fn (int $number): string => $section($number, $name), range($from, $sheets)));
        $first = $section(1, 'MIRRLEES #1', ' id="sec-lampiran-patrol"');
        $render = fn (string $body): string => app(OrientationPdfMerger::class)->renderSections($css, $body, 'op-section', 'op-landscape', 'Footer');

        try {
            $pdf = $render($first.$machine('MIRRLEES #1', 12, 2).$machine('MIRRLEES #2', 11));
            $this->assertSame(23, (new Fpdi)->setSourceFile(StreamReader::createByString($pdf)));
            // #1: the first sheet (Daftar Isi), 2–10, 11–12; #2: 1–10, 11.
            $documents = count(File::allFiles($cache)) / 2;
            $this->assertSame(5, $documents);

            $pdf = $render($first.$machine('MIRRLEES #1', 13, 2).$machine('MIRRLEES #2', 11));
            $this->assertSame(24, (new Fpdi)->setSourceFile(StreamReader::createByString($pdf)));
            $this->assertSame($documents + 1, count(File::allFiles($cache)) / 2);
        } finally {
            File::deleteDirectory($cache);
        }
    }

    /**
     * One checklist sheet as it stands in the Lampiran of the report.
     *
     * @param  array<int, array<string, mixed>>  $changes  row number => what differs
     * @return array{0: string, 1: string} CSS and HTML
     */
    private function sheet(array $changes, int $pageOffset = 0, string $machine = 'MIRRLEES #1', int $items = 25): array
    {
        $parameters = array_column(OperasiPatrolCheckMesin::CHECKLIST_PARAMS, 'key');
        $rows = array_map(fn (int $number): array => [
            'no' => $number,
            'system' => $number <= 15 ? 'MESIN' : 'ALAT BANTU',
            'peralatan' => sprintf('Komponen %02d', $number),
            'applicable' => array_combine($parameters, array_map(fn (int $index): bool => ($number + $index) % 3 !== 0, array_keys($parameters))),
            'checked' => array_fill_keys($parameters, $number % 4 !== 0),
            'status' => 'N',
            'catatan' => '',
            ...($changes[$number] ?? []),
        ], range(1, $items));

        $view = view('operasi.input.patrol-check-mesin-pdf', [
            'unit' => new Unit(['name' => 'PLTD Poasia']), 'year' => 2026, 'month' => 8,
            'namaMesin' => $machine, 'periodLabel' => 'AGUSTUS 2026',
            'patrolFormat' => OperasiPatrolCheckMesin::FORMAT_CHECKLIST,
            'patrolMeta' => OperasiPatrolCheckMesin::POASIA_META,
            'checklistParams' => OperasiPatrolCheckMesin::CHECKLIST_PARAMS,
            'entries' => [['tanggal' => '10/08/2026', 'shift' => 'Pagi', 'jam' => '09:00', 'operator_name' => 'Petugas Uji', 'items' => $rows, 'catatan' => 'Lanjut shift sore']],
            'daysInMonth' => 0, 'daysInfo' => [], 'items' => [], 'shiftPagi' => [], 'shiftSore' => [], 'shiftMalam' => [], 'catatan' => '',
            'logoLeft' => null, 'logoRight' => null, 'pageOffset' => $pageOffset, 'showPageTotal' => false,
        ])->render();
        $fragment = app(ScopedHtmlFragment::class)->extract($view, 'op-v-uji');

        return [$fragment['css'], '<div class="op-v-uji">'.$fragment['body'].'</div>'];
    }

    /**
     * Every text, box and picture on the pages. The colour of a finding's row is
     * left out (one piece per row instead of one per cell), and so are the lines
     * and the white behind the whole sheet.
     *
     * @return list<array{what: string, x: float, y: float}>
     */
    private function drawing(string $document, bool $drawn): array
    {
        $pdf = Pdf::setPaper('a4', 'landscape')->setOption('isFontSubsettingEnabled', true);
        $dompdf = $pdf->getDomPDF();
        $canvas = new class('a4', 'landscape', $dompdf) extends PdfCanvas
        {
            /** @var list<array{what: string, x: float, y: float}> */
            public array $marks = [];

            public function text($x, $y, $text, $font, $size, $color = [0, 0, 0], $word_space = 0.0, $char_space = 0.0, $angle = 0.0)
            {
                $this->mark('teks '.$text.' '.basename($font).' '.round($size, 2), $x, $y, $color);
                parent::text($x, $y, $text, $font, $size, $color, $word_space, $char_space, $angle);
            }

            public function rectangle($x1, $y1, $w, $h, $color, $width, $style = [], $cap = 'butt')
            {
                $this->mark('kotak '.round($w, 1).'x'.round($h, 1).' '.round($width, 2), $x1, $y1, $color);
                parent::rectangle($x1, $y1, $w, $h, $color, $width, $style, $cap);
            }

            public function filled_rectangle($x1, $y1, $w, $h, $color)
            {
                $isSheet = $w > 700 && $h > 100;
                if (! $isSheet && ! str_starts_with(strtolower((string) ($color['hex'] ?? '')), '#fff5f5')) {
                    $this->mark('isi '.round($w, 1).'x'.round($h, 1), $x1, $y1, $color);
                }
                parent::filled_rectangle($x1, $y1, $w, $h, $color);
            }

            /** @param  array<int|string, mixed>  $color */
            private function mark(string $what, float $x, float $y, array $color): void
            {
                $this->marks[] = ['what' => 'hal '.$this->get_page_number().' '.$what.' '.($color['hex'] ?? implode(',', $color)), 'x' => $x, 'y' => $y];
            }
        };
        $dompdf->setCanvas($canvas);
        $dompdf->getFontMetrics()->setCanvas(new PdfCanvas('a4', 'landscape', $dompdf));

        if ($drawn) {
            [$document, $rows] = PatrolChecklistRows::compact($document, $dompdf->getFontMetrics());
            $this->assertStringContainsString('data-checklist-row=', $document);
            $dompdf->setCallbacks($rows->callbacks());
        }
        $pdf->loadHTML($document)->output();

        $marks = $canvas->marks;
        usort($marks, fn (array $a, array $b): int => $a['what'] <=> $b['what'] ?: (abs($a['y'] - $b['y']) > 1 ? $a['y'] <=> $b['y'] : $a['x'] <=> $b['x']));

        return $marks;
    }
}
