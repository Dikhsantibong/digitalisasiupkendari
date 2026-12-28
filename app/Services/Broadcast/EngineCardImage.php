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
 * typeface (resources/fonts). User (2026-12-28): a premium corporate look with the
 * PLN Nusantara Power logo, so it shares the colours, the three-colour line and the
 * lightning bolt of the report covers (public/images/laporan/sampul.svg): a white
 * letterhead, a navy band with the main figures, then plain ruled rows. No cards,
 * no pills, no rounded corners.
 *
 * @phpstan-import-type Card from EngineCard
 * @phpstan-import-type EngineRow from EngineReport
 * @phpstan-import-type Weather from UnitWeather
 */
class EngineCardImage
{
    private const SCALE = 2;

    private const WIDTH = 1080;

    private const MARGIN = 52;

    /** Where the navy band under the letterhead starts and ends. */
    private const BAND = [148, 420];

    /** The second row of the band: daya terpasang, DMN, DMN/SLO and DMP of the unit. */
    private const POWER_ROW = 104;

    /** The title of the machine table, above its first row. */
    private const TABLE_HEAD = 88;

    /** From this many machines on the rows are closer together, so the picture stays readable on a phone. */
    private const COMPACT_FROM = 8;

    private const COLORS = [
        'page' => 'FFFFFF', 'mist' => 'F1F6F9', 'ink' => '10242F', 'muted' => '556874', 'line' => 'D5DEE4', 'track' => 'E1E9EE',
        'navy' => '0B3B54', 'bolt' => '10506F', 'navy_line' => '3F6C82', 'sky' => 'A9DAEF',
        'pln_blue' => '05A4E3', 'pln_yellow' => 'FDF200', 'pln_red' => 'E21E26', 'primary' => '0688BE',
        'cloud' => '7D93A5', 'sun' => 'E0A100', 'moon' => '5B7A99',
        'green' => '1E7F4F', 'blue' => '0B67A3', 'red' => 'B42318', 'amber' => '9A5B00', 'gray' => '556874',
    ];

    private GdImage $image;

    private int $bandBottom;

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

        // A picture kept before 2026-12-28 has no such figures; a unit may have none in the master.
        $power = array_filter($card['power'] ?? [], fn (float|int|null $figure): bool => $figure !== null) !== [];
        $this->bandBottom = self::BAND[1] + ($power ? self::POWER_ROW : 0);

        $heights = array_map(fn (array $machine): int => $this->rowHeight($machine, count($card['machines'])), $card['machines']);
        $table = self::TABLE_HEAD + max(array_sum($heights), 80) + 28;
        $weather = $card['weather'] === null ? 0 : 200;
        $height = $this->bandBottom + $table + $weather + 68;

        $image = imagecreatetruecolor(self::WIDTH * self::SCALE, $height * self::SCALE);
        if ($image === false) {
            throw new RuntimeException('GD could not create the picture.');
        }
        $this->image = $image;
        $this->colors = array_map(fn (string $hex): int => (int) imagecolorallocate($image, (int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))), self::COLORS);

        $this->box(0, 0, self::WIDTH, $height, 'page', 0);
        $this->header($card);
        $this->figures($card);
        if ($power) {
            $this->power($card);
        }
        $this->machines($card, $this->bandBottom, $heights);
        if ($card['weather'] !== null) {
            $this->weather($card['weather'], $this->bandBottom + $table);
        }
        $this->box(0, $height - 68, self::WIDTH, 1, 'line', 0);
        $this->text('KIT-SIPP, PLN Nusantara Power UP Kendari', self::MARGIN, $height - 26, 24, 'muted');
        if ($card['weather'] !== null) {
            $this->text('Data cuaca © OpenWeather', self::WIDTH - self::MARGIN, $height - 26, 24, 'muted', align: 'right');
        }

        return $this->export($height);
    }

    /**
     * The letterhead, the line in the PLN colours and the navy band with the unit and its hour.
     *
     * @param  Card  $card
     */
    private function header(array $card): void
    {
        $right = self::WIDTH - self::MARGIN;
        $hour = EngineCard::hour($card).' Wita';
        [$top, $bottom] = [self::BAND[0], $this->bandBottom];

        $this->box(0, $top, self::WIDTH, $bottom - $top, 'navy', 0);
        $bolt = [[716, 148], [890, 148], [686, 621], [1080, 467], [1080, 700], [312, 700]];
        imagefilledpolygon($this->image, array_merge(...array_map(fn (array $point): array => [$this->px($point[0]), $this->px($point[1])], $bolt)), $this->colors['bolt']);
        // The bolt runs out of the band: the page starts again under it.
        $this->box(0, $bottom, self::WIDTH, 800, 'page', 0);
        foreach ([['pln_blue', 0, 772], ['pln_yellow', 772, 206], ['pln_red', 978, 102]] as [$color, $x, $width]) {
            $this->box($x, $top - 10, $width, 10, $color, 0);
        }

        $this->logo(self::MARGIN, 32, 74);
        $this->text('Laporan Data Engine', $right, 66, 32, 'ink', bold: true, align: 'right');
        $this->text(EngineCard::day($card), $right, 104, 27, 'muted', align: 'right');

        $this->text($hour, $right, $top + 86, 52, 'page', bold: true, align: 'right');
        $room = $right - self::MARGIN - $this->width($hour, 52, true) - 40;
        $this->text($card['unit'], self::MARGIN, $top + 86, $this->fit($card['unit'], 64, $room, 40), 'page', bold: true, max: $room);
    }

    /** The logo of the letterheads, without the transparent edge of its file. */
    private function logo(float $x, float $y, float $height): void
    {
        $file = is_file(public_path('logo/sidebar-logo.png')) ? @imagecreatefrompng(public_path('logo/sidebar-logo.png')) : false;
        if ($file === false) {
            $this->text('PLN Nusantara Power', $x, $y + 50, 34, 'navy', bold: true);

            return;
        }

        $logo = imagecropauto($file, IMG_CROP_SIDES) ?: $file;
        [$width, $tall] = [imagesx($logo), imagesy($logo)];
        imagecopyresampled($this->image, $logo, $this->px($x), $this->px($y), 0, 0, $this->px($height * $width / $tall), $this->px($height), $width, $tall);
    }

    /**
     * @param  Card  $card
     */
    private function figures(array $card): void
    {
        $figures = [
            ['Total beban', EngineCard::number($card['total_load']), 'kW'],
            ['Cadangan daya', EngineCard::number($card['reserve']), 'kW'],
            ['HOP', EngineCard::number($card['hop']), 'hari'],
            ['Mesin operasi', (string) EngineCard::running($card), 'dari '.count($card['machines'])],
        ];
        $top = self::BAND[0] + 122;
        $width = (self::WIDTH - 2 * self::MARGIN) / 4;
        $this->box(self::MARGIN, $top, self::WIDTH - 2 * self::MARGIN, 1, 'navy_line', 0);

        foreach ($figures as $i => [$label, $value, $unit]) {
            $x = self::MARGIN + $i * $width + ($i === 0 ? 0 : 24);
            if ($i > 0) {
                $this->box($x - 24, $top + 24, 1, 102, 'navy_line', 0);
            }
            $this->text($label, $x, $top + 48, 25, 'sky');
            $size = $this->fit($value, 54, $width - 44 - $this->width($unit, 25), 28);
            $this->text($value, $x, $top + 114, $size, 'page', bold: true);
            if ($value !== '-') {
                $this->text($unit, $x + 10 + $this->width($value, $size, true), $top + 114, 25, 'sky');
            }
        }
    }

    /**
     * What the unit can deliver, from Master Mesin, in the columns of the main figures.
     *
     * @param  Card  $card
     */
    private function power(array $card): void
    {
        $top = self::BAND[1];
        $width = (self::WIDTH - 2 * self::MARGIN) / 4;
        $this->box(self::MARGIN, $top, self::WIDTH - 2 * self::MARGIN, 1, 'navy_line', 0);

        foreach (['installed' => 'Daya terpasang', 'dmn' => 'DMN', 'dmn_slo' => 'DMN/SLO', 'dmp' => 'DMP'] as $key => $label) {
            $column = array_search($key, ['installed', 'dmn', 'dmn_slo', 'dmp'], true);
            $x = self::MARGIN + $column * $width + ($column === 0 ? 0 : 24);
            $value = EngineCard::number($card['power'][$key] ?? null, 0);
            $this->text($label, $x, $top + 38, 23, 'sky');
            $size = $this->fit($value, 33, $width - 44 - $this->width('kW', 23), 22);
            $this->text($value, $x, $top + 78, $size, 'page', bold: true);
            if ($value !== '-') {
                $this->text('kW', $x + 8 + $this->width($value, $size, true), $top + 78, 23, 'sky');
            }
        }
    }

    /**
     * @param  Card  $card
     * @param  list<int>  $heights
     */
    private function machines(array $card, int $top, array $heights): void
    {
        $left = self::MARGIN;
        $right = self::WIDTH - $left;
        $this->text('Beban tiap mesin', $left, $top + 62, 32, 'navy', bold: true);
        $this->text('beban / daya mampu (DMP), kW', $right, $top + 62, 25, 'muted', align: 'right');
        $this->box($left, $top + self::TABLE_HEAD - 4, $right - $left, 3, 'navy', 0);

        if ($card['machines'] === []) {
            $this->text('Tidak ada mesin aktif.', $left, $top + self::TABLE_HEAD + 52, 27, 'muted');

            return;
        }

        $names = min(330, max(array_map(fn (array $machine): float => $this->width($machine['name'], 33, true), $card['machines'])));
        $tight = count($card['machines']) >= self::COMPACT_FROM ? 8 : 0;
        $y = $top + self::TABLE_HEAD;

        foreach ($card['machines'] as $i => $machine) {
            [$label, $tone] = self::status($machine['status']);
            if ($i > 0) {
                $this->box($left, $y, $right - $left, 1, 'line', 0);
            }
            $line = $y + 48 - $tight;
            $this->text($machine['name'], $left, $line, 33, 'ink', bold: true, max: $names);
            $this->box($left + $names + 28, $line - 19, 15, 15, $tone, 0);
            $this->text($label, $left + $names + 53, $line - 2, 25, $tone, bold: true);

            $dmp = '/ '.EngineCard::number($machine['dmp_kw'], 0);
            $this->text($dmp, $right, $line, 27, 'muted', align: 'right');
            $this->text(EngineCard::number($machine['load']), $right - $this->width($dmp, 27) - 10, $line, 36, 'ink', bold: true, align: 'right');

            $line += 43 - $tight / 2;
            if ($machine['load'] !== null) {
                $this->load($machine, $left, $right, $line);
                $line += 36;
            }
            if ($machine['note'] !== null) {
                $this->text($machine['note'], $left, $line, 25, $tone === 'red' ? 'red' : 'muted', max: $right - $left);
            }

            $y += $heights[$i];
        }
    }

    /**
     * The load as a share of the DMP, with kVAR and cos phi.
     *
     * @param  EngineRow  $machine
     */
    private function load(array $machine, float $left, float $right, float $line): void
    {
        $factor = 'Cos phi '.EngineCard::number($machine['cos_phi']);
        $this->text($factor, $right, $line, 25, 'muted', align: 'right');
        $this->text('kVAR '.EngineCard::number($machine['kvar']), $right - max(150, $this->width($factor, 25)) - 20, $line, 25, 'muted', align: 'right');

        if (! $machine['dmp_kw']) {
            $this->text($machine['dmp_kw'] === null ? 'DMP belum ada di Master Mesin' : 'DMP 0 kW di Master Mesin', $left, $line, 25, 'muted');

            return;
        }

        $share = max(0.0, $machine['load'] / $machine['dmp_kw']);
        $this->box($left, $line - 15, 500, 12, 'track', 0);
        if ($share > 0) {
            $this->box($left, $line - 15, max(4, 500 * min(1.0, $share)), 12, 'primary', 0);
        }
        $this->text(round($share * 100).'%', $left + 516, $line, 25, 'ink', bold: true);
    }

    /**
     * @param  EngineRow  $machine
     */
    private function rowHeight(array $machine, int $count): int
    {
        $lines = ($machine['load'] !== null ? 1 : 0) + ($machine['note'] !== null ? 1 : 0);
        [$name, $first] = $count >= self::COMPACT_FROM ? [66, 38] : [78, 43];

        return $name + ($lines > 0 ? $first : 0) + ($lines > 1 ? 36 : 0);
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
     * @param  Weather  $weather
     */
    private function weather(array $weather, int $top): void
    {
        $right = self::WIDTH - self::MARGIN;
        $observed = Carbon::createFromTimestamp($weather['observed_at'], config('wa_broadcast.timezone'));

        $this->box(0, $top, self::WIDTH, 200, 'mist', 0);
        $top += 12;
        $this->weatherIcon($weather['condition'], $observed->hour < 6 || $observed->hour >= 18, self::MARGIN + 74, $top + 82);
        $this->text(EngineCard::number($weather['temperature'], 1).' °C', 240, $top + 76, 54, 'navy', bold: true);
        $this->text($weather['condition'], 240, $top + 117, 28, 'ink', max: 330);
        $this->text('Cuaca pukul '.$observed->format('H.i').' Wita', 240, $top + 152, 24, 'muted');

        $wind = $weather['wind_kmh'] === null ? '-' : EngineCard::number($weather['wind_kmh'], 0).' km/jam'.($weather['wind_from'] === null || round($weather['wind_kmh']) < 1 ? '' : ", {$weather['wind_from']}");
        $facts = [
            ['Kelembapan', $weather['humidity'] === null ? '-' : EngineCard::number($weather['humidity'], 0).'%'],
            ['Angin', $wind],
            $weather['rain_mm'] === null
                ? ['Terasa', $weather['feels_like'] === null ? '-' : EngineCard::number($weather['feels_like'], 1).' °C']
                : ['Curah hujan', EngineCard::number($weather['rain_mm'], 1).' mm/jam'],
        ];
        foreach ($facts as $i => [$label, $value]) {
            $this->text($label, 620, $top + 52 + $i * 46, 26, 'muted');
            $this->text($value, $right, $top + 52 + $i * 46, 26, 'ink', bold: true, align: 'right');
        }
    }

    private function weatherIcon(string $condition, bool $night, float $x, float $y): void
    {
        $partly = $condition === 'Cerah berawan';
        if ($condition === 'Cerah' || $partly) {
            $size = $partly ? 62 : 84;
            $sky = [$x + ($partly ? 40 : 0), $y - ($partly ? 32 : 0)];
            $this->circle($sky[0], $sky[1], $size, $night ? 'moon' : 'sun');
            if ($night) {
                // The crescent opens to the side the cloud covers.
                $this->circle($sky[0] + $size * ($partly ? -0.26 : 0.26), $sky[1] - $size * 0.14, $size * 0.82, 'mist');
            }
            if (! $partly) {
                return;
            }
        }

        // A rim in the colour of the band keeps the cloud apart from the sun behind it.
        foreach ($partly ? [['mist', 8], ['cloud', 0]] : [['cloud', 0]] as [$color, $rim]) {
            foreach ([[-34, 4, 58], [4, -14, 76], [44, 6, 54]] as [$dx, $dy, $size]) {
                $this->circle($x + $dx, $y + $dy, $size + $rim, $color);
            }
            $this->box($x - 62 - $rim / 2, $y - $rim / 2, 133 + $rim, 33 + $rim, $color, 16);
        }

        if (str_contains(mb_strtolower($condition), 'petir')) {
            $points = [[8, 36], [-14, 66], [2, 66], [-6, 90], [22, 56], [6, 56], [16, 36]];
            imagefilledpolygon($this->image, array_merge(...array_map(fn (array $point): array => [$this->px($x + $point[0]), $this->px($y + $point[1])], $points)), $this->colors['sun']);
        } elseif (preg_match('/hujan|gerimis/i', $condition) === 1) {
            imagesetthickness($this->image, 5 * self::SCALE);
            foreach ([-36, -2, 32] as $dx) {
                imageline($this->image, $this->px($x + $dx), $this->px($y + 44), $this->px($x + $dx - 10), $this->px($y + 68), $this->colors['primary']);
            }
            imagesetthickness($this->image, 1);
        } elseif (! str_contains(mb_strtolower($condition), 'berawan')) {
            // Mist, smoke, haze, wind.
            $this->box($x - 58, $y + 46, 116, 7, 'cloud', 3);
            $this->box($x - 40, $y + 62, 80, 7, 'cloud', 3);
        }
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

    private function circle(float $x, float $y, float $size, string $color): void
    {
        imagefilledellipse($this->image, $this->px($x), $this->px($y), $this->px($size), $this->px($size), $this->colors[$color]);
    }

    /** Writes on the baseline $y; longer than $max it ends in "…". */
    private function text(string $text, float $x, float $y, float $size, string $color, bool $bold = false, string $align = 'left', ?float $max = null): void
    {
        $text = self::plain($text);
        if ($max !== null && $this->width($text, $size, $bold) > $max) {
            while ($text !== '' && $this->width("{$text}…", $size, $bold) > $max) {
                $text = rtrim(mb_substr($text, 0, -1));
            }
            $text .= '…';
        }
        if ($align === 'right') {
            $x -= $this->width($text, $size, $bold);
        }

        imagettftext($this->image, $size * self::SCALE * 0.75, 0, $this->px($x), $this->px($y), $this->colors[$color], $this->font($text, $bold), $text);
    }

    private function width(string $text, float $size, bool $bold = false): float
    {
        $text = self::plain($text);
        $box = imagettfbbox($size * self::SCALE * 0.75, 0, $this->font($text, $bold), $text);

        return $box === false ? 0.0 : ($box[2] - $box[0]) / self::SCALE;
    }

    /** The largest size up to $size at which the text fits, not below $least. */
    private function fit(string $text, int $size, float $room, int $least): int
    {
        while ($size > $least && $this->width($text, $size, true) > $room) {
            $size -= 2;
        }

        return $size;
    }

    /** Notes are typed by people: one line, without emoji (no font here has them). */
    private static function plain(string $text): string
    {
        return trim((string) preg_replace(['/[\x{FE0F}\x{200D}\x{2600}-\x{27BF}\x{10000}-\x{10FFFF}]/u', '/\s+/u'], ['', ' '], mb_scrub($text)));
    }

    /** The application's typeface holds the Latin letters; a text with others is written in DejaVu. */
    private function font(string $text, bool $bold): string
    {
        if (preg_match('/^[\x{20}-\x{7E}\x{A0}-\x{A3}\x{A5}\x{A7}-\x{AB}\x{AE}-\x{B0}\x{B4}\x{B6}-\x{B8}\x{BA}\x{BB}\x{BF}-\x{FF}\x{2013}\x{2014}\x{2018}-\x{201A}\x{201C}-\x{201E}\x{2022}\x{2026}]*$/u', $text) === 1) {
            return $bold ? $this->bold : $this->regular;
        }

        return base_path('vendor/dompdf/dompdf/lib/fonts/'.($bold ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf'));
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
