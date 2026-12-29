<?php

namespace App\Services\Broadcast;

use App\Enums\MachineStatus;
use GdImage;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Draws an {@see EngineCard} as a PNG for WhatsApp (user, 2026-12-28), with GD:
 * the application writes the figures itself. Never hand this to an AI image
 * model: those still get figures wrong, and a wrong beban looks as real as the
 * right one.
 *
 * Drawn at twice its size and scaled down for smooth edges, in the application's
 * typeface (resources/fonts). The layout is the form the user drew (2026-12-29):
 * three boxes on top (logo, title with the unit, tanggal and pukul), the band
 * "Data Engine" over a table with one column per mesin and the total, HOP BBM
 * next to Safety Stock Pelumas, the mesin in PO, MO and FO with their keterangan,
 * and Data Cuaca. User (2026-12-29): corporate, not plain. So the boxes on top stand
 * in a navy letterhead closed by the line in the PLN colours, each part has a navy
 * title, the status of a mesin colours its cell, and the foot is navy again.
 *
 * @phpstan-import-type Card from EngineCard
 * @phpstan-import-type EngineRow from EngineReport
 *
 * @phpstan-type Line array{0: string, 1: float, 2: string, 3: bool} text, size, colour, bold
 * @phpstan-type Table array{title: string|null, titleHeight: int, headHeight: float, columns: list<array{0: string, 1: float, 2: string}>, head: list<list<Line>>, rows: list<list<list<Line>>>, heights: list<float>, total: bool, accent: string, tints: list<string|null>, icon: array{0: string, 1: bool}|null, height: float}
 */
class EngineCardImage
{
    private const SCALE = 2;

    private const WIDTH = 1080;

    private const MARGIN = 32;

    /** Between two boxes, next to and under each other. */
    private const GAP = 16;

    private const RADIUS = 14;

    /** The frame of a box; the rules inside it are one thinner. */
    private const FRAME = 3;

    /** Between a rule and the text of a cell. */
    private const PADDING = 12;

    private const HEADER = 116;

    private const FOOTER = 66;

    /** The navy letterhead behind the boxes on top, and the line under it. */
    private const LETTERHEAD = 180;

    /** The column "Parameter" of the machine table. */
    private const PARAMETER = 256;

    /** Mesin and the total in one table; a unit with more gets another table under it. */
    private const COLUMNS = 5;

    private const COLORS = [
        'page' => 'EDF2F8', 'card' => 'FFFFFF', 'stripe' => 'F5F8FC', 'edge' => '1D4E96', 'rule' => 'B7C8DF', 'head' => 'DCE8F7', 'total' => 'E3EDFA',
        'navy' => '0B2A5B', 'bolt' => '123A77', 'panel' => '17427F', 'panel_edge' => '5B82B8', 'sky' => 'BFDCF7', 'title' => '0B2A5B', 'ink' => '1C2F4F', 'muted' => '5A6B86',
        'pln_blue' => '05A4E3', 'pln_yellow' => 'FDF200', 'pln_red' => 'E21E26', 'sun' => 'FFC533', 'moon' => 'D5E2F2', 'orange' => 'F0A020',
        'green' => '17693F', 'blue' => '0B5FB0', 'red' => 'B42318', 'amber' => '8A5200', 'gray' => '5A6B86',
        'green_tint' => 'DDF1E5', 'blue_tint' => 'DFECFB', 'red_tint' => 'FBE0DD', 'amber_tint' => 'FCEBCB', 'gray_tint' => 'E8EDF3',
    ];

    private GdImage $image;

    /** @var array<string, int> */
    private array $colors = [];

    private string $regular;

    private string $bold;

    /**
     * @param  Card  $card
     */
    public function png(array $card): string
    {
        $this->regular = resource_path('fonts/InstrumentSans-Regular.ttf');
        $this->bold = resource_path('fonts/InstrumentSans-SemiBold.ttf');

        // Measured first: the height of the picture follows from the tables, each line of them holding tables of one height.
        $lines = [
            ...array_map(fn (array $table): array => [$table], $this->engines($card)),
            [$this->fuels($card), $this->lubricants($card)],
            array_map(fn (MachineStatus $status): array => $this->stopped($card, $status), [MachineStatus::Po, MachineStatus::Mo, MachineStatus::Fo]),
            [$this->weather($card)],
        ];
        $tall = fn (array $tables): float => max(array_column($tables, 'height'));
        $top = self::LETTERHEAD + 8 + self::GAP + 4;
        $band = 60;
        $height = (int) ceil($top + $band + array_sum(array_map($tall, $lines)) + count($lines) * self::GAP + self::FOOTER);

        $image = imagecreatetruecolor(self::WIDTH * self::SCALE, $height * self::SCALE);
        if ($image === false) {
            throw new RuntimeException('GD could not create the picture.');
        }
        $this->image = $image;
        $this->colors = array_map(fn (string $hex): int => (int) imagecolorallocate($image, (int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))), self::COLORS);

        $this->box(0, 0, self::WIDTH, $height, 'page', 0);
        $this->header($card);
        $this->box(self::MARGIN, $top, self::WIDTH - 2 * self::MARGIN, $band, 'navy', self::RADIUS);
        $this->text('Data Engine', self::WIDTH / 2, $top + 42, 35, 'card', bold: true, align: 'center');

        $y = $top + $band + self::GAP;
        foreach ($lines as $tables) {
            $x = self::MARGIN;
            foreach ($tables as $table) {
                $this->draw($table, $x, $y, $tall($tables));
                $x += array_sum(array_column($table['columns'], 1)) + self::GAP;
            }
            $y += $tall($tables) + self::GAP;
        }
        $this->footer($card, $height);

        return $this->export($height);
    }

    /**
     * The logo, the title with the unit, and the day and hour of the figures.
     *
     * @param  Card  $card
     */
    private function header(array $card): void
    {
        $this->box(0, 0, self::WIDTH, self::LETTERHEAD, 'navy', 0);
        $bolt = [[610, 0], [760, 0], [640, 118], [1080, 58], [1080, 180], [350, 180]];
        imagefilledpolygon($this->image, array_merge(...array_map(fn (array $point): array => [$this->px($point[0]), $this->px($point[1])], $bolt)), $this->colors['bolt']);
        foreach ([['pln_blue', 0, 772], ['pln_yellow', 772, 206], ['pln_red', 978, 102]] as [$color, $from, $width]) {
            $this->box($from, self::LETTERHEAD, $width, 8, $color, 0);
        }

        [$left, $right] = [264, 318];
        $middle = self::WIDTH - 2 * self::MARGIN - $left - $right - 2 * self::GAP;
        $y = self::MARGIN;
        $x = self::MARGIN;

        $this->box($x, $y, $left, self::HEADER, 'card', self::RADIUS);
        $this->logo($x, $y, $left, self::HEADER, 20);

        $x += $left + self::GAP;
        $this->frame($x, $y, $middle, self::HEADER, 'panel', 'panel_edge');
        $room = $middle - 48;
        $this->text('Laporan Data Engine', $x + $middle / 2, $y + 53, $this->fit('Laporan Data Engine', 39, $room, 26), 'card', bold: true, align: 'center');
        $this->text($card['unit'], $x + $middle / 2, $y + 92, $this->fit($card['unit'], 31, $room, 20), 'sky', bold: true, align: 'center', max: $room);

        $x += $middle + self::GAP;
        $this->frame($x, $y, $right, self::HEADER, 'panel', 'panel_edge');
        $this->box($x, $y + self::HEADER / 2 - 1, $right, self::FRAME - 1, 'panel_edge', 0);
        foreach (['Tanggal' => EngineCard::day($card), 'Pukul' => EngineCard::hour($card).' Wita'] as $label => $value) {
            $this->text($label, $x + 16, $y + 38, 22, 'sky');
            $this->text(':', $x + 102, $y + 38, 22, 'sky');
            $room = $right - 118 - self::PADDING;
            $this->text($value, $x + 118, $y + 38, $this->fit($value, 23, $room, 18), 'card', bold: true, max: $room);
            $y += self::HEADER / 2 - 1;
        }
    }

    /** The logo of the letterheads, without the transparent edge of its file, in the middle of its box. */
    private function logo(float $x, float $y, float $width, float $height, float $edge): void
    {
        $file = is_file(public_path('logo/sidebar-logo.png')) ? @imagecreatefrompng(public_path('logo/sidebar-logo.png')) : false;
        if ($file === false) {
            $this->text('PLN Nusantara Power', $x + $width / 2, $y + $height / 2 + 8, 23, 'title', bold: true, align: 'center');

            return;
        }

        $logo = imagecropauto($file, IMG_CROP_SIDES) ?: $file;
        [$wide, $tall] = [imagesx($logo), imagesy($logo)];
        $scale = min(($width - 2 * $edge) / $wide, ($height - 2 * $edge) / $tall);
        imagecopyresampled($this->image, $logo, $this->px($x + ($width - $wide * $scale) / 2), $this->px($y + ($height - $tall * $scale) / 2), 0, 0, $this->px($wide * $scale), $this->px($tall * $scale), $wide, $tall);
    }

    /**
     * One column per mesin and the total. More than {@see COLUMNS} of them are
     * spread over tables under each other, the total in the last.
     *
     * @param  Card  $card
     * @return list<Table>
     */
    private function engines(array $card): array
    {
        $kilowatt = fn (float|int|null $value): string => EngineCard::number($value === null ? null : EngineReport::kilowatt($value));
        $columns = array_map(function (array $machine) use ($kilowatt): array {
            [$status, $tone] = self::status($machine['status']);
            // The reason of a mesin in PO, MO or FO stands in its own table.
            $note = match (true) {
                in_array($machine['status'], [MachineStatus::Po->value, MachineStatus::Mo->value, MachineStatus::Fo->value], true) => null,
                $machine['status'] === MachineStatus::Ops->value && $machine['load'] === null => 'Logsheet belum diisi',
                default => $machine['note'],
            };

            return ['name' => $machine['name'], 'tint' => "{$tone}_tint", 'cells' => [
                [[$kilowatt($machine['capacity']), 24, 'ink', false]],
                [[EngineCard::number($machine['load']), 24, 'title', true]],
                [[EngineCard::number($machine['kvar']), 24, 'ink', false]],
                [[EngineCard::number($machine['cos_phi']), 24, 'ink', false]],
                [[$status, 21, $tone, true], ...($note === null ? [] : [[$note, 19, 'muted', false]])],
            ]];
        }, $card['machines']);

        if ($columns === []) {
            $columns = [['name' => 'Mesin', 'tint' => null, 'cells' => [[['-', 24, 'ink', false]], [['-', 24, 'ink', false]], [['-', 24, 'ink', false]], [['-', 24, 'ink', false]], [['Tidak ada mesin aktif', 21, 'gray', true]]]]];
        }
        $columns[] = ['name' => 'Total', 'tint' => null, 'cells' => [
            [[EngineCard::number($card['power']['installed'] ?? null), 24, 'title', true]],
            [[EngineCard::number($card['total_load']), 24, 'title', true]],
            [[EngineCard::number($card['total_kvar'] ?? null), 24, 'title', true]],
            [['-', 24, 'title', true]],
            [[EngineCard::running($card).' dari '.count($card['machines']).' operasi', 21, 'title', true]],
        ]];

        $tables = [];
        $left = count($columns);
        for ($parts = (int) ceil($left / self::COLUMNS); $parts > 0; $parts--) {
            $taken = array_splice($columns, 0, (int) ceil($left / $parts));
            $left = count($columns);
            $width = (self::WIDTH - 2 * self::MARGIN - self::PARAMETER) / count($taken);
            $rows = [];
            foreach (['Daya Terpasang (kW)', 'Beban (kW)', 'kVAR', 'Cos φ', 'Keterangan'] as $i => $parameter) {
                $rows[] = [[[$parameter, 22, 'ink', false]], ...array_map(fn (array $column): array => $column['cells'][$i], $taken)];
            }
            $tables[] = $this->table([['Parameter', self::PARAMETER, 'left'], ...array_map(fn (array $column): array => [$column['name'], $width, 'center'], $taken)], $rows, total: $columns === [], tints: [null, ...array_column($taken, 'tint')]);
        }

        return $tables;
    }

    /**
     * @param  Card  $card
     * @return Table
     */
    private function fuels(array $card): array
    {
        // A card of before 2026-12-29 only holds the HOP of the unit.
        $rows = array_map(fn (array $fuel): array => [
            [[$fuel['name'], 24, 'ink', false]],
            [[EngineCard::number($fuel['hop']).($fuel['hop'] === null ? '' : ' hari'), 24, 'title', true]],
        ], $card['fuels'] ?? [['name' => 'BBM', 'hop' => $card['hop']]]);

        return $this->table([['Jenis BBM', 242, 'left'], ['HOP', 206, 'center']], $rows, 'HOP BBM');
    }

    /**
     * What is left of each jenis pelumas; those not in the opname are counted in one line.
     *
     * @param  Card  $card
     * @return Table
     */
    private function lubricants(array $card): array
    {
        $all = $card['lubricants'] ?? [];
        $known = array_values(array_filter($all, fn (array $lubricant): bool => $lubricant['stock'] !== null));
        $liter = array_filter($known, fn (array $lubricant): bool => $lubricant['unit'] !== 'liter') === [];
        $missing = count($all) - count($known);

        $rows = array_map(fn (array $lubricant): array => [
            [[$lubricant['name'], 23, 'ink', false]],
            [[EngineCard::number($lubricant['stock']).($liter || $lubricant['unit'] === null ? '' : " {$lubricant['unit']}"), 24, 'title', true]],
        ], $known);
        if ($known === []) {
            $rows[] = [[[$all === [] ? '-' : 'Opname pelumas belum diisi', 23, 'muted', false]], [['-', 24, 'title', true]]];
        } elseif ($missing > 0) {
            $rows[] = [[["{$missing} jenis lain belum diisi", 21, 'muted', false]], [['-', 24, 'title', true]]];
        }

        return $this->table([['Jenis Pelumas', 344, 'left'], [$liter ? 'Stok (Liter)' : 'Stok', 208, 'center']], $rows, 'Safety Stock Pelumas');
    }

    /**
     * The mesin in one of the outages, with the keterangan of the Logsheet.
     *
     * @param  Card  $card
     * @return Table
     */
    private function stopped(array $card, MachineStatus $status): array
    {
        $rows = array_values(array_map(
            fn (array $machine): array => [[[$machine['name'], 22, 'ink', true]], [[$machine['note'] ?? '-', 21, $status === MachineStatus::Fo ? 'red' : 'ink', false]]],
            array_filter($card['machines'], fn (array $machine): bool => $machine['status'] === $status->value),
        ));

        return $this->table([['Nama Mesin', 146, 'left'], ['Keterangan', (self::WIDTH - 2 * self::MARGIN - 2 * self::GAP) / 3 - 146, 'left']], $rows ?: [[[['-', 22, 'ink', false]], [['-', 22, 'ink', false]]]], "Mesin {$status->value}", lines: 6, headSize: 21, accent: $status === MachineStatus::Fo ? 'pln_red' : 'orange');
    }

    /**
     * @param  Card  $card
     * @return Table
     */
    private function weather(array $card): array
    {
        $weather = $card['weather'];
        $wind = $weather['wind_kmh'] ?? null;
        $figures = [
            'Suhu Udara (°C)' => EngineCard::number($weather['temperature'] ?? null, 1),
            'Kelembapan (%)' => EngineCard::number($weather['humidity'] ?? null, 0),
            'Kecepatan Angin (km/jam)' => EngineCard::number($wind, 0),
            // Without wind there is no direction either.
            'Arah Angin' => $wind === null || round($wind) < 1 ? '-' : ($weather['wind_from'] ?? '-'),
        ];
        $width = (self::WIDTH - 2 * self::MARGIN) / 4;

        $table = $this->table(
            array_map(fn (string $label): array => [$label, $width, 'center'], array_keys($figures)),
            [array_map(fn (string $figure): array => [[$figure, 27, 'title', true]], array_values($figures))],
            $weather === null ? 'Data Cuaca' : "Data Cuaca: {$weather['condition']}",
        );
        if ($weather === null) {
            return $table;
        }
        $hour = Carbon::createFromTimestamp($weather['observed_at'], config('wa_broadcast.timezone'))->hour;

        return [...$table, 'icon' => [$weather['condition'], $hour < 6 || $hour >= 18]];
    }

    /**
     * @param  Card  $card
     */
    private function footer(array $card, float $bottom): void
    {
        $this->box(0, $bottom - 50, self::WIDTH, 50, 'navy', 0);
        $this->text('KIT-SIPP, PLN Nusantara Power UP Kendari', self::MARGIN, $bottom - 18, 21, 'sky');
        if ($card['weather'] !== null) {
            $observed = Carbon::createFromTimestamp($card['weather']['observed_at'], config('wa_broadcast.timezone'));
            $this->text('Data cuaca © OpenWeather, '.$observed->format('H.i').' Wita', self::WIDTH - self::MARGIN, $bottom - 18, 21, 'sky', align: 'right');
        }
    }

    /** A small sky in front of the title of Data Cuaca, about 50 high. */
    private function weatherIcon(string $condition, bool $night, float $x, float $y): void
    {
        $text = mb_strtolower($condition);
        $partly = $text === 'cerah berawan';
        if ($text === 'cerah' || $partly) {
            [$cx, $cy, $size] = $partly ? [$x + 13, $y - 10, 25] : [$x, $y, 32];
            $this->circle($cx, $cy, $size, $night ? 'moon' : 'sun');
            if ($night) {
                $this->circle($cx + $size * ($partly ? -0.26 : 0.26), $cy - $size * 0.14, $size * 0.82, 'navy');
            }
            if (! $partly) {
                return;
            }
        }

        $drops = preg_match('/hujan|gerimis|petir/', $text) === 1;
        $y -= $drops ? 8 : 0;
        // A rim in the colour of the title keeps the cloud apart from the sun behind it.
        foreach ($partly ? [['navy', 5], ['card', 0]] : [['card', 0]] as [$color, $rim]) {
            foreach ([[-12, 2, 21], [2, -5, 28], [15, 2, 20]] as [$dx, $dy, $size]) {
                $this->circle($x + $dx, $y + $dy, $size + $rim, $color);
            }
            $this->box($x - 22 - $rim / 2, $y, 47 + $rim, 12 + $rim / 2, $color, 6);
        }

        if (str_contains($text, 'petir')) {
            $bolt = [[3, 11], [-6, 20], [0, 20], [-3, 28], [8, 17], [2, 17], [6, 11]];
            imagefilledpolygon($this->image, array_merge(...array_map(fn (array $point): array => [$this->px($x + $point[0]), $this->px($y + $point[1])], $bolt)), $this->colors['sun']);
        } elseif ($drops) {
            imagesetthickness($this->image, 3 * self::SCALE);
            foreach ([-11, 1, 13] as $dx) {
                imageline($this->image, $this->px($x + $dx), $this->px($y + 17), $this->px($x + $dx - 3), $this->px($y + 24), $this->colors['pln_blue']);
            }
            imagesetthickness($this->image, 1);
        }
    }

    /**
     * @return array{0: string, 1: 'green'|'blue'|'red'|'amber'|'gray'}
     */
    private static function status(?string $status): array
    {
        return match (MachineStatus::tryFrom((string) $status)) {
            MachineStatus::Ops => ['Operasi', 'green'],
            MachineStatus::Rsh => ['Siaga (RSH)', 'blue'],
            MachineStatus::Fo => ['Gangguan (FO)', 'red'],
            MachineStatus::Mo => ['Pemeliharaan (MO)', 'amber'],
            MachineStatus::Po => ['Pemeliharaan (PO)', 'amber'],
            MachineStatus::Mb => ['Tidak dioperasikan (MB)', 'gray'],
            null => ['Status belum diisi', 'gray'],
        };
    }

    /**
     * A table measured and with its texts broken to the columns, not drawn yet.
     *
     * @param  list<array{0: string, 1: float, 2: string}>  $columns  label, width, left|center
     * @param  list<list<list<Line>>>  $rows  the texts under each other in each cell
     * @param  bool  $total  the last column is a total
     * @param  int  $lines  how many lines one text may take
     * @param  string  $accent  the line under the title
     * @param  list<string|null>  $tints  the colour behind the last row of each column
     * @return Table
     */
    private function table(array $columns, array $rows, ?string $title = null, bool $total = false, int $lines = 3, float $headSize = 23, string $accent = 'pln_blue', array $tints = []): array
    {
        $broken = fn (array $texts, array $column): array => array_merge(...array_map(function (array $text) use ($column, $lines): array {
            [$words, $size, $color, $bold] = $text;
            $room = self::room($column[1], $column[2]);
            // A figure or a name is made smaller before it is cut.
            $longest = array_reduce(explode(' ', self::plain($words)), fn (string $long, string $word): string => mb_strlen($word) > mb_strlen($long) ? $word : $long, '');
            $size = $this->fit($longest, $size, $room, 17, $bold);

            return array_map(fn (string $line): array => [$line, $size, $color, $bold], $this->wrap($words, $size, $bold, $room, $lines));
        }, $texts));
        $height = fn (array $cells, float $least): float => max($least, ...array_map(fn (array $cell): float => array_sum(array_map($this->leading(...), $cell)) + 18, $cells));

        $head = array_map(fn (array $column): array => $broken([[$column[0], $headSize, $title === null ? 'card' : 'title', true]], $column), $columns);
        $body = array_map(fn (array $row): array => array_map(fn (array $cell, array $column): array => $broken($cell, $column), $row, $columns), $rows);
        $heights = array_map(fn (array $row): float => $height($row, 46), $body);
        $titleHeight = $title === null ? 0 : 54;
        $headHeight = $height($head, $title === null ? 62 : 46);

        return [
            'title' => $title, 'titleHeight' => $titleHeight, 'headHeight' => $headHeight, 'columns' => $columns, 'head' => $head, 'rows' => $body, 'heights' => $heights, 'total' => $total, 'accent' => $accent, 'tints' => $tints, 'icon' => null,
            'height' => $titleHeight + $headHeight + array_sum($heights) + 2 * self::FRAME,
        ];
    }

    /**
     * Draws a table in a box of the given height; what it needs less goes to its rows.
     *
     * @param  Table  $table
     */
    private function draw(array $table, float $x, float $y, float $height): void
    {
        $width = array_sum(array_column($table['columns'], 1));
        [$frame, $rule] = [self::FRAME, self::FRAME - 1];
        $titled = $table['title'] !== null;
        $this->frame($x, $y, $width, $height, $titled ? 'navy' : 'edge', $titled ? 'navy' : 'edge');

        $line = $y + $frame;
        if ($titled) {
            $this->title($table, $x, $line, $width);
            $line += $table['titleHeight'];
            $this->box($x + $frame, $line, $width - 2 * $frame, $table['headHeight'], 'head', 0);
            $this->box($x + $frame, $line - 4, $width - 2 * $frame, 4, $table['accent'], 0);
        }

        // The body is white with the round corners of the frame at its foot, the total column light blue.
        $body = $line + $table['headHeight'];
        $foot = $y + $height - $frame - $body;
        $this->box($x + $frame, $body, $width - 2 * $frame, $foot, 'card', self::RADIUS - $frame);
        $this->box($x + $frame, $body, $width - 2 * $frame, self::RADIUS, 'card', 0);

        $extra = ($height - $table['height']) / count($table['rows']);
        foreach ([$table['head'], ...$table['rows']] as $i => $cells) {
            $tall = $i === 0 ? $table['headHeight'] : $table['heights'][$i - 1] + $extra;
            $left = $x;
            $foot = $i === count($table['rows']);
            if ($i > 0 && $i % 2 === 0 && ! $foot) {
                $this->box($x + $frame, $line, $width - 2 * $frame, $tall, 'stripe', 0);
            }
            foreach ($cells as $column => $texts) {
                [, $wide, $align] = $table['columns'][$column];
                $last = $column === count($cells) - 1;
                $fill = match (true) {
                    $i === 0 => null,
                    $last && $table['total'] => 'total',
                    default => $foot ? ($table['tints'][$column] ?? null) : null,
                };
                if ($fill !== null) {
                    $this->fill($left, $line, $wide - ($last ? $frame : 0), $tall, $fill, $last && $foot);
                }
                $this->cell($texts, $left, $line, $wide, $tall, $i === 0 ? 'center' : $align);
                $left += $wide;
            }
            $line += $tall;
            if (! $foot) {
                $this->box($x + $frame, $line - $rule, $width - 2 * $frame, $rule, 'rule', 0);
            }
        }

        $left = $x;
        $top = $y + $frame + $table['titleHeight'];
        foreach (array_slice($table['columns'], 0, -1) as $column) {
            $left += $column[1];
            $this->box($left - $rule / 2, $top, $rule, $y + $height - $frame - $top, 'rule', 0);
        }
    }

    /**
     * The navy title of a table; Data Cuaca has a small sky in front of it.
     *
     * @param  Table  $table
     */
    private function title(array $table, float $x, float $y, float $width): void
    {
        $title = (string) $table['title'];
        $room = $width - 2 * self::PADDING;
        $size = $this->fit($title, 30, $room, 20);
        $icon = $table['icon'] === null ? 0 : 60;
        $middle = $x + ($width + $icon) / 2;
        $this->text($title, $middle, $y + 36, $size, 'card', bold: true, align: 'center', max: $room);
        if ($table['icon'] !== null) {
            $this->weatherIcon($table['icon'][0], $table['icon'][1], $middle - $this->width($title, $size, true) / 2 - $icon / 2 - 8, $y + 29);
        }
    }

    /** The colour behind a cell; the last one at the foot follows the round corner of the frame. */
    private function fill(float $x, float $y, float $width, float $height, string $color, bool $corner): void
    {
        $this->box($x, $y, $width, $height, $color, $corner ? self::RADIUS - self::FRAME : 0);
        if ($corner) {
            $this->box($x, $y, $width, $height / 2, $color, 0);
            $this->box($x, $y, $width / 2, $height, $color, 0);
        }
    }

    /**
     * The lines of a cell, together in the middle of its height.
     *
     * @param  list<Line>  $lines
     */
    private function cell(array $lines, float $x, float $y, float $width, float $height, string $align): void
    {
        $y += ($height - array_sum(array_map($this->leading(...), $lines))) / 2;
        foreach ($lines as $line) {
            [$text, $size, $color, $bold] = $line;
            $leading = $this->leading($line);
            $this->text($text, $align === 'center' ? $x + $width / 2 : $x + self::PADDING + 3, $y + $leading / 2 + $size * 0.35, $size, $color, $bold, $align, self::room($width, $align));
            $y += $leading;
        }
    }

    /** The room for text in a column; a text on the left keeps clear of the rule on its right. */
    private static function room(float $width, string $align): float
    {
        return $width - 2 * self::PADDING - ($align === 'left' ? 6 : 0);
    }

    /**
     * @param  Line  $line
     */
    private function leading(array $line): float
    {
        return round($line[1] * 1.2);
    }

    /**
     * The text broken at its spaces; what does not fit in the last line is cut off with "…".
     *
     * @return non-empty-list<string>
     */
    private function wrap(string $text, float $size, bool $bold, float $room, int $most): array
    {
        $lines = [];
        $line = '';
        foreach (explode(' ', self::plain($text)) as $word) {
            $longer = trim("{$line} {$word}");
            if ($line !== '' && $this->width($longer, $size, $bold) > $room) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $longer;
            }
        }
        $lines[] = $line;

        return count($lines) <= $most ? $lines : [...array_slice($lines, 0, $most - 1), "{$lines[$most - 1]}…"];
    }

    private function frame(float $x, float $y, float $width, float $height, string $fill, string $edge): void
    {
        $this->box($x, $y, $width, $height, $edge, self::RADIUS);
        $this->box($x + self::FRAME, $y + self::FRAME, $width - 2 * self::FRAME, $height - 2 * self::FRAME, $fill, self::RADIUS - self::FRAME);
    }

    private function circle(float $x, float $y, float $size, string $color): void
    {
        imagefilledellipse($this->image, $this->px($x), $this->px($y), $this->px($size), $this->px($size), $this->colors[$color]);
    }

    private function box(float $x, float $y, float $width, float $height, string $color, float $radius): void
    {
        [$left, $top, $w, $h, $r] = array_map($this->px(...), [$x, $y, $width, $height, $radius]);
        $r = min($r, intdiv($w, 2), intdiv($h, 2));
        $paint = $this->colors[$color];

        imagefilledrectangle($this->image, $left + $r, $top, $left + $w - $r - 1, $top + $h - 1, $paint);
        if ($r === 0) {
            return;
        }
        imagefilledrectangle($this->image, $left, $top + $r, $left + $w - 1, $top + $h - $r - 1, $paint);
        foreach ([$left + $r, $left + $w - $r - 1] as $cx) {
            foreach ([$top + $r, $top + $h - $r - 1] as $cy) {
                imagefilledellipse($this->image, $cx, $cy, 2 * $r, 2 * $r, $paint);
            }
        }
    }

    /** Writes on the baseline $y; longer than $max it ends in "…". */
    private function text(string $text, float $x, float $y, float $size, string $color, bool $bold = false, string $align = 'left', ?float $max = null): void
    {
        $text = self::plain($text);
        if ($max !== null && $this->width($text, $size, $bold) > $max) {
            $text = rtrim($text, '…');
            while ($text !== '' && $this->width("{$text}…", $size, $bold) > $max) {
                $text = rtrim(mb_substr($text, 0, -1));
            }
            $text .= '…';
        }
        if ($align !== 'left') {
            $x -= $this->width($text, $size, $bold) / ($align === 'center' ? 2 : 1);
        }

        foreach ($this->runs($text, $bold) as [$run, $font]) {
            imagettftext($this->image, $size * self::SCALE * 0.75, 0, $this->px($x), $this->px($y), $this->colors[$color], $font, $run);
            $x += $this->advance($run, $size, $font);
        }
    }

    private function width(string $text, float $size, bool $bold = false): float
    {
        $text = self::plain($text);

        return array_sum(array_map(fn (array $run): float => $this->advance($run[0], $size, $run[1]), $this->runs($text, $bold)));
    }

    /** How far a text moves the pen; measured with a letter behind it, or a space at its end would not count. */
    private function advance(string $text, float $size, string $font): float
    {
        [$with, $without] = array_map(function (string $measured) use ($size, $font): float {
            $box = imagettfbbox($size * self::SCALE * 0.75, 0, $font, $measured);

            return $box === false ? 0.0 : $box[2];
        }, ["{$text}l", 'l']);

        return ($with - $without) / self::SCALE;
    }

    /** The largest size up to $size at which the text fits, not below $least. */
    private function fit(string $text, float $size, float $room, float $least, bool $bold = true): float
    {
        while ($size > $least && $this->width($text, $size, $bold) > $room) {
            $size--;
        }

        return $size;
    }

    /** Notes are typed by people: one line, without emoji (no font here has them). */
    private static function plain(string $text): string
    {
        return trim((string) preg_replace(['/[\x{FE0F}\x{200D}\x{2600}-\x{27BF}\x{10000}-\x{10FFFF}]/u', '/\s+/u'], ['', ' '], mb_scrub($text)));
    }

    /**
     * The application's typeface holds the Latin letters; the others (φ, ±) are written in DejaVu.
     *
     * @return list<array{0: string, 1: string}> the pieces of the text with their font file
     */
    private function runs(string $text, bool $bold): array
    {
        $latin = '\x{20}-\x{7E}\x{A0}-\x{A3}\x{A5}\x{A7}-\x{AB}\x{AE}-\x{B0}\x{B4}\x{B6}-\x{B8}\x{BA}\x{BB}\x{BF}-\x{FF}\x{2013}\x{2014}\x{2018}-\x{201A}\x{201C}-\x{201E}\x{2022}\x{2026}';
        preg_match_all("/([{$latin}]+)|[^{$latin}]+/u", $text, $pieces, PREG_SET_ORDER);
        $other = base_path('vendor/dompdf/dompdf/lib/fonts/'.($bold ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf'));

        return array_map(fn (array $piece): array => [$piece[0], isset($piece[1]) ? ($bold ? $this->bold : $this->regular) : $other], $pieces);
    }

    private function px(float|int $value): int
    {
        return (int) round($value * self::SCALE);
    }

    private function export(int $height): string
    {
        $small = imagecreatetruecolor(self::WIDTH, $height);
        if ($small === false) {
            throw new RuntimeException('GD could not create the picture.');
        }
        imagecopyresampled($small, $this->image, 0, 0, 0, 0, self::WIDTH, $height, self::WIDTH * self::SCALE, $height * self::SCALE);

        ob_start();
        imagepng($small, null, 9);
        $png = (string) ob_get_clean();
        unset($this->image);

        return $png === '' ? throw new RuntimeException('GD could not write the picture.') : $png;
    }
}
