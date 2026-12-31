<?php

namespace Tests\Unit;

use App\Services\Reports\LongTableSheets;
use PHPUnit\Framework\TestCase;

/**
 * User (2026-12-31), about the Laporan Project Pemeliharaan waiting on
 * "Bagian 40 dari 41": a month in one table held up the whole PDF.
 */
class LongTableSheetsTest extends TestCase
{
    public function test_a_long_table_prints_as_sheets_that_together_hold_every_row_once(): void
    {
        $sheets = LongTableSheets::split($this->section($this->rows(95)), 40);

        $this->assertCount(3, $sheets);
        $this->assertSame([40, 40, 15], array_map($this->countRows(...), $sheets));
        $this->assertSame(range(1, 95), $this->numbers(implode('', $sheets)));

        foreach ($sheets as $number => $sheet) {
            // The page's own classes and the column heads come along on every sheet.
            $this->assertStringContainsString('class="har-section har-landscape"', $sheet);
            $this->assertStringContainsString('class="scope"', $sheet);
            $this->assertStringContainsString('<th>URAIAN</th>', $sheet);
            $this->assertSame($number === 0 ? 1 : 0, substr_count($sheet, 'KOP LAPORAN'));
            $this->assertSame($number === 0 ? 1 : 0, substr_count($sheet, 'id="part-x"'));
            $this->assertSame($number === 2 ? 1 : 0, substr_count($sheet, 'CATATAN KAKI'));
        }
    }

    public function test_an_ordinary_month_stays_exactly_as_it_is(): void
    {
        $section = $this->section($this->rows(40));

        $this->assertSame([$section], LongTableSheets::split($section, 40));
        $this->assertSame([$section], LongTableSheets::split($section, 0));
        $this->assertSame(['Isi bebas'], LongTableSheets::split('Isi bebas', 1));
    }

    public function test_the_last_few_rows_do_not_take_a_page_of_their_own(): void
    {
        $this->assertCount(1, LongTableSheets::split($this->section($this->rows(50)), 40));
        $this->assertSame([40, 50], array_map($this->countRows(...), LongTableSheets::split($this->section($this->rows(90)), 40)));
    }

    public function test_a_heading_row_goes_along_with_the_rows_below_it(): void
    {
        $rows = $this->rows(39).'<tr><td colspan="2">B. MATERIAL</td></tr>'.$this->rows(60, 40);

        $sheets = LongTableSheets::split($this->section($rows), 40);

        $this->assertStringNotContainsString('B. MATERIAL', $sheets[0]);
        $this->assertStringContainsString('B. MATERIAL', $sheets[1]);
        $this->assertSame(range(1, 99), $this->numbers(implode('', $sheets)));
    }

    public function test_a_table_with_cells_over_several_rows_is_left_whole(): void
    {
        $section = $this->section('<tr><td rowspan="2">0</td><td>Dua baris</td></tr><tr><td>Lanjutan</td></tr>'.$this->rows(95));

        $this->assertSame([$section], LongTableSheets::split($section, 40));
    }

    public function test_letters_and_symbols_survive_the_cut(): void
    {
        $sheets = LongTableSheets::split($this->section($this->rows(95, text: 'Suhu 90 °C ✓ √ – R&amp;D')), 40);

        $this->assertSame(95, substr_count(html_entity_decode(implode('', $sheets), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'Suhu 90 °C ✓ √ – R&D'));
    }

    private function section(string $rows): string
    {
        return '<div class="har-section har-landscape" id="part-x"><div class="scope">'
            .'<table class="kop"><tbody><tr><td>KOP LAPORAN</td></tr></tbody></table>'
            .'<table class="data-table"><thead><tr><th>NO</th><th>URAIAN</th></tr></thead><tbody>'.$rows.'</tbody></table>'
            .'<div>CATATAN KAKI</div></div></div>';
    }

    private function rows(int $count, int $from = 1, string $text = 'Uraian'): string
    {
        return implode('', array_map(fn (int $number): string => "<tr><td>#{$number}</td><td>{$text}</td></tr>", range($from, $from + $count - 1)));
    }

    private function countRows(string $sheet): int
    {
        return count($this->numbers($sheet));
    }

    /** @return list<int> */
    private function numbers(string $html): array
    {
        preg_match_all('/<td>#(\d+)<\/td>/', $html, $matches);

        return array_map(intval(...), $matches[1]);
    }
}
