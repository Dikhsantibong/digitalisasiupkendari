<?php

namespace Tests\Unit;

use App\Services\Notifications\NotificationText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NotificationTextTest extends TestCase
{
    /** @return array<string, array{string, array<string, string|int|null>, string}> */
    public static function texts(): array
    {
        return [
            'codes are filled in' => ['{jumlah} FLM · {unit}', ['jumlah' => 4, 'unit' => 'PLTD Uji'], '4 FLM · PLTD Uji'],
            'a part without its value goes' => ['{uraian}[ — {tanggal}][ ({durasi} jam)]', ['uraian' => 'Trip', 'tanggal' => null, 'durasi' => 2], 'Trip (2 jam)'],
            'a part needs every code in it' => ['A[ {x} di {y}]', ['x' => '1', 'y' => ''], 'A'],
            'brackets without a code stay' => ['[PENTING] {unit}', ['unit' => 'PLTD Uji'], '[PENTING] PLTD Uji'],
            'zero is a value' => ['{jumlah} data', ['jumlah' => 0], '0 data'],
            'an unknown code stays as typed' => ['Halo {siapa}[ dan {lain}]', ['nama' => 'Budi'], 'Halo {siapa}[ dan {lain}]'],
            'what is filled in is not read again' => ['{uraian}', ['uraian' => 'Lihat {unit} [x]', 'unit' => 'PLTD Uji'], 'Lihat {unit} [x]'],
        ];
    }

    /** @param  array<string, string|int|null>  $values */
    #[DataProvider('texts')]
    public function test_the_codes_of_a_text_are_filled_in(string $template, array $values, string $expected): void
    {
        $this->assertSame($expected, NotificationText::render($template, $values));
    }

    public function test_the_codes_used_in_a_text(): void
    {
        $this->assertSame(['unit', 'jam'], NotificationText::codes('{unit} {jam}[ {unit}] {Bukan} {1}'));
    }
}
