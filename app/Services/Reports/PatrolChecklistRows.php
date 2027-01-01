<?php

namespace App\Services\Reports;

use Dompdf\Canvas;
use Dompdf\Css\Color;
use Dompdf\FontMetrics;
use Dompdf\Frame;
use RuntimeException;

/**
 * Draws the marks of the Patrol Check checklist (view
 * operasi.input.patrol-check-mesin-pdf) straight onto the page.
 *
 * A month of Patrol Check is hundreds of sheets, each 25 rows of 12 cells with a
 * tick box in most of them: four fifths of the time a Laporan Operasi took went
 * into laying those boxes out (user, 2027-01-01). The printed sheet stays
 * exactly the same, only the way to it is shorter: dompdf gets one cell per row
 * and keeps doing everything that depends on the content (letterhead, notes,
 * photos, page breaks), and this class draws what stands in that cell, in the
 * columns of the header above it.
 *
 * A row it does not recognise, or whose text does not fit its column, stays an
 * ordinary row of dompdf.
 */
final class PatrolChecklistRows
{
    /** In the HTML of every checklist sheet. */
    private const TABLE = 'class="chk-table"';

    /** No, Area, Komponen, five parameters, N, TN, Uraian and Eviden Foto. */
    private const COLUMNS = 12;

    /** Columns drawn when the row has a note or a photo; dompdf lays those two out. */
    private const MARK_COLUMNS = 10;

    /** Area cell class => background and text colour. */
    private const AREAS = [
        'chk-area-mesin' => ['#eef6f0', '#14532d'],
        'chk-area-alat' => ['#eff6ff', '#1e3a8a'],
        'chk-area-other' => ['#f1f5f9', '#000000'],
    ];

    /** Tick box class => background, border and tick colour. */
    private const BOXES = [
        'on' => ['#dcfce7', '#15803d', '#14532d'],
        'tn' => ['#fee2e2', '#b91c1c', '#991b1b'],
        'empty' => ['#ffffff', '#334155', null],
    ];

    /** Sizes of the view's CSS in points (1px = 0.75pt). */
    private const TEXT_SIZE = 5.1;

    private const AREA_SIZE = 4.725;

    private const TICK_SIZE = 5.25;

    private const BOX_SIZE = 8.25;

    private const LINE = 0.375;

    private const NAME_PADDING = 3.75;

    private const NOTE_PADDING = 3.0;

    /** Widest text (pt) of the Area and Komponen columns that prints on one line. */
    private const AREA_WIDTH = 47.5;

    private const NAME_WIDTH = 115.0;

    /** Where dompdf starts a line of text above the middle of its cell, as a share of the font size. */
    private const SANS_RISE = 0.703;

    private const SERIF_RISE = 0.5436;

    private const TICK_RISE = 3.357;

    /** @var list<array{no: string, area: string, area_class: string, name: string, marks: list<string>, finding: bool, columns: int}> */
    private array $rows = [];

    /** @var list<float> left border of every column, from the header last printed */
    private array $borders = [];

    private function __construct(private readonly FontMetrics $metrics) {}

    /** Whether the HTML holds a checklist sheet. */
    public static function in(string $html): bool
    {
        return str_contains($html, self::TABLE);
    }

    /**
     * The document with every recognised row as one cell, and what to draw in it.
     *
     * @return array{0: string, 1: self}
     */
    public static function compact(string $document, FontMetrics $metrics): array
    {
        $rows = new self($metrics);
        $compact = '';
        $offset = 0;

        // Plain string functions: a row can hold a photo, too long for a pattern.
        while (($start = strpos($document, '<tr class="', $offset)) !== false && ($end = strpos($document, '</tr>', $start)) !== false) {
            $compact .= substr($document, $offset, $start - $offset).$rows->compactRow(substr($document, $start, $end - $start));
            $offset = $end;
        }

        return [$compact.substr($document, $offset), $rows];
    }

    /**
     * For Dompdf::setCallbacks().
     *
     * @return list<array{event: string, f: callable}>
     */
    public function callbacks(): array
    {
        return [
            // Before the cell draws its borders: they stay on top of the background.
            ['event' => 'begin_frame', 'f' => function (Frame $frame, Canvas $canvas): void {
                $row = $this->rowOf($frame);
                if ($row !== null) {
                    $this->drawAreaBackground($row, $frame, $canvas);
                }
            }],
            ['event' => 'end_frame', 'f' => function (Frame $frame, Canvas $canvas): void {
                $row = $this->rowOf($frame);
                $node = $frame->get_node();
                if ($row !== null) {
                    $this->draw($row, $frame, $canvas);
                } elseif ($node instanceof \DOMElement && $node->nodeName === 'th') {
                    $this->rememberColumn($frame, $node);
                }
            }],
        ];
    }

    /**
     * @return array{no: string, area: string, area_class: string, name: string, marks: list<string>, finding: bool, columns: int}|null
     */
    private function rowOf(Frame $frame): ?array
    {
        $node = $frame->get_node();

        return $node instanceof \DOMElement && $node->nodeName === 'td' && $node->hasAttribute('data-checklist-row')
            ? $this->rows[(int) $node->getAttribute('data-checklist-row')]
            : null;
    }

    private function compactRow(string $row): string
    {
        $opening = strpos($row, '>');
        $class = substr($row, 0, $opening + 1);
        $cells = explode('</td>', substr($row, $opening + 1));
        if (count($cells) !== self::COLUMNS + 1) {
            return $row;
        }

        $contents = [];
        $attributes = [];
        foreach (array_slice($cells, 0, self::COLUMNS) as $cell) {
            $cell = ltrim($cell);
            $close = strpos($cell, '>');
            if (! str_starts_with($cell, '<td') || $close === false) {
                return $row;
            }
            $attributes[] = substr($cell, 3, $close - 3);
            $contents[] = trim(substr($cell, $close + 1));
        }

        $areaClass = preg_match('/^ class="(chk-area-[a-z]+)"$/', $attributes[1], $match) === 1 ? $match[1] : '';
        $marks = array_map(self::mark(...), array_slice($contents, 3, 7));
        $texts = array_map(self::text(...), array_slice($contents, 0, 3));

        if (! isset(self::AREAS[$areaClass]) || ! str_contains($attributes[2], 'chk-comp') || ! str_contains($attributes[10], 'chk-note-cell')
            || in_array(null, $marks, true) || in_array(null, $texts, true) || ! $this->fits($texts)) {
            return $row;
        }

        $plain = self::mark($contents[10]) === 'dash' && self::mark($contents[11]) === 'dash';
        $columns = $plain ? self::COLUMNS : self::MARK_COLUMNS;
        $this->rows[] = [
            'no' => $texts[0], 'area' => $texts[1], 'area_class' => $areaClass, 'name' => $texts[2], 'marks' => $marks,
            'finding' => str_contains($class, 'chk-row-tn'), 'columns' => $columns,
        ];

        // As high as a tick box; the padding comes from the CSS of the cell.
        return $class.'<td colspan="'.$columns.'" data-checklist-row="'.(count($this->rows) - 1).'" style="height: 11px;"></td>'
            .($plain ? '' : $cells[10].'</td>'.$cells[11].'</td>');
    }

    /** What stands in a cell of the checklist; null for anything else. */
    private static function mark(string $cell): ?string
    {
        return match (true) {
            str_starts_with($cell, '<span class="chk-dash">') && substr_count($cell, '<') === 2 => 'dash',
            ! str_starts_with($cell, '<span class="chk-box') || substr_count($cell, '<') !== 2 => null,
            str_contains($cell, 'chk-box-on') => 'on',
            str_contains($cell, 'chk-box-tn') => 'tn',
            default => 'empty',
        };
    }

    /** Text in characters every font of the sheet has; null for anything else. */
    private static function text(string $cell): ?string
    {
        $text = html_entity_decode($cell, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return str_contains($cell, '<') || preg_match('/^[\x{20}-\x{7E}\x{A1}-\x{FF}\x{2013}\x{2014}\x{2018}\x{2019}]*$/u', $text) !== 1
            ? null
            : (string) preg_replace('/ {2,}/', ' ', $text);
    }

    /**
     * @param  list<string>  $texts  No, Area and Komponen
     */
    private function fits(array $texts): bool
    {
        return strlen($texts[0]) <= 3
            && $this->metrics->getTextWidth($texts[1], $this->sans('bold'), self::AREA_SIZE) <= self::AREA_WIDTH
            && $this->metrics->getTextWidth($texts[2], $this->serif(), self::TEXT_SIZE) <= self::NAME_WIDTH;
    }

    private function rememberColumn(Frame $frame, \DOMElement $header): void
    {
        $previous = $header->previousSibling;
        while ($previous !== null && ! $previous instanceof \DOMElement) {
            $previous = $previous->previousSibling;
        }

        if ($previous === null) {
            $this->borders = [];
        }

        $this->borders[] = (float) $frame->get_position('x');
    }

    /**
     * @param  array{no: string, area: string, area_class: string, name: string, marks: list<string>, finding: bool, columns: int}  $row
     */
    private function drawAreaBackground(array $row, Frame $frame, Canvas $canvas): void
    {
        if (count($this->borders) !== self::COLUMNS) {
            throw new RuntimeException('The checklist row has no header above it.');
        }

        // A row with a finding has the colour of its row.
        if (! $row['finding']) {
            ['y' => $top, 'h' => $height] = $frame->get_padding_box();
            $left = $this->borders[1] + self::LINE / 2;
            $canvas->filled_rectangle($left, $top, $this->borders[2] - self::LINE / 2 - $left, $height, self::colour(self::AREAS[$row['area_class']][0]));
        }
    }

    /**
     * @param  array{no: string, area: string, area_class: string, name: string, marks: list<string>, finding: bool, columns: int}  $row
     */
    private function draw(array $row, Frame $frame, Canvas $canvas): void
    {
        ['x' => $left, 'y' => $top, 'w' => $width, 'h' => $height] = $frame->get_padding_box();
        $middle = $top + $height / 2;
        $style = $frame->get_style();
        [$above, $below] = [(float) $style->border_top_width, (float) $style->border_bottom_width];

        // The inside of a column: between its own border and the next one.
        $start = fn (int $column): float => $column === 0 ? $left : $this->borders[$column] + self::LINE / 2;
        $end = fn (int $column): float => $column === $row['columns'] - 1 ? $left + $width : $this->borders[$column + 1] - self::LINE / 2;
        $centre = fn (int $column): float => ($start($column) + $end($column)) / 2;
        $write = function (string $text, string $font, float $size, float $x, float $y, string $colour, bool $centred = true) use ($canvas): void {
            $canvas->text($centred ? $x - $this->metrics->getTextWidth($text, $font, $size) / 2 : $x, $y, $text, $font, $size, self::colour($colour));
        };

        for ($column = 1; $column < $row['columns']; $column++) {
            $canvas->line($this->borders[$column], $top - $above, $this->borders[$column], $top + $height + $below, self::colour('#475569'), self::LINE);
        }

        $line = $middle - self::SANS_RISE * self::TEXT_SIZE;
        $write($row['no'], $this->sans('normal'), self::TEXT_SIZE, $centre(0), $line, '#000000');
        $write($row['area'], $this->sans('bold'), self::AREA_SIZE, $centre(1), $middle - self::SANS_RISE * self::AREA_SIZE, self::AREAS[$row['area_class']][1]);
        $write($row['name'], $this->serif(), self::TEXT_SIZE, $start(2) + self::NAME_PADDING, $middle - self::SERIF_RISE * self::TEXT_SIZE, '#000000', centred: false);

        foreach ($row['marks'] as $index => $mark) {
            $x = $centre($index + 3);
            if ($mark === 'dash') {
                $write('—', $this->sans('bold'), self::TEXT_SIZE, $x, $line, '#64748b');

                continue;
            }

            [$background, $border, $tick] = self::BOXES[$mark];
            $corner = [$x - self::BOX_SIZE / 2, $middle - self::BOX_SIZE / 2];
            $canvas->filled_rectangle($corner[0], $corner[1], self::BOX_SIZE, self::BOX_SIZE, self::colour($background));
            $canvas->rectangle($corner[0] + 0.375, $corner[1] + 0.375, self::BOX_SIZE - 0.75, self::BOX_SIZE - 0.75, self::colour($border), 0.75);
            if ($tick !== null) {
                $write('✓', $this->sans('bold'), self::TICK_SIZE, $x, $middle - self::TICK_RISE, $tick);
            }
        }

        if ($row['columns'] === self::COLUMNS) {
            $write('—', $this->sans('bold'), self::TEXT_SIZE, $start(10) + self::NOTE_PADDING, $line, '#64748b', centred: false);
            $write('—', $this->sans('bold'), self::TEXT_SIZE, $centre(11), $line, '#64748b');
        }
    }

    private function sans(string $weight): string
    {
        return (string) $this->metrics->getFont('DejaVu Sans', $weight);
    }

    /** The font dompdf prints the Komponen column in: DejaVu Sans has no weight 500. */
    private function serif(): string
    {
        return (string) $this->metrics->getFont('serif', 'bold');
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function colour(string $hex): array
    {
        static $parsed = [];

        return $parsed[$hex] ??= Color::parse($hex);
    }
}
