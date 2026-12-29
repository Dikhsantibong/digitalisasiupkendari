<?php

namespace App\Services\Broadcast;

use App\Enums\MachineStatus;
use App\Models\Unit;
use App\Services\Operator\OpnameSheet;
use App\Support\Indonesian;
use Illuminate\Support\Carbon;

/**
 * The Laporan Data Engine as a picture (user, 2026-12-28): its data as it was
 * when the message was written, kept in broadcast_logs.card, and the short text
 * under it. The picture is drawn from this data when it is sent or looked at
 * ({@see EngineCardImage}), so no image files pile up on the server and a
 * picture sent again later still shows the same figures.
 *
 * @phpstan-import-type EngineRow from EngineReport
 * @phpstan-import-type Power from EngineReport
 * @phpstan-import-type Weather from UnitWeather
 *
 * What a card of before 2026-12-29 does not hold is optional.
 *
 * @phpstan-type Card array{unit: string, date: string, slot: string, hop: float|int|null, machines: list<EngineRow>, total_load: float|int, total_kvar?: float|int|null, reserve: float|int|null, power?: Power, fuels?: list<array{name: string, hop: float|int|null}>, lubricants?: list<array{name: string, unit: string|null, stock: float|int|null}>, weather: Weather|null}
 */
class EngineCard
{
    public function __construct(
        private readonly EngineReport $report,
        private readonly OpnameSheet $opname,
        private readonly UnitWeather $weather,
    ) {}

    /**
     * @return Card
     */
    public function of(Unit $unit, Carbon $date, string $slot): array
    {
        return [
            'unit' => $unit->name,
            'date' => $date->toDateString(),
            'slot' => $slot,
            ...$this->report->of($unit, $date, $slot),
            'fuels' => $this->opname->hariOperasiPerJenis($unit, $date->toDateString()),
            'lubricants' => $this->opname->sisaPelumas($unit, $date->toDateString()),
            'weather' => $this->weather->forUnits(collect([$unit]))[$unit->id],
        ];
    }

    /**
     * The text under the picture: enough to find it again and to be read
     * without opening it. The full figures are in the message of the same hour.
     *
     * @param  Card  $card
     */
    public static function caption(array $card): string
    {
        $running = self::running($card);
        $disturbed = array_column(array_filter($card['machines'], fn (array $machine): bool => $machine['status'] === MachineStatus::Fo->value), 'name');

        $figure = fn (float|int|null $value, string $unit): string => '*'.self::number($value).($value === null ? '' : " {$unit}").'*';

        return implode("\n", array_filter([
            '*LAPORAN DATA ENGINE*',
            "*{$card['unit']}*",
            self::day($card).', pukul '.self::hour($card).' Wita',
            '',
            'Total beban: '.$figure($card['total_load'], 'kW'),
            'Cadangan daya: '.$figure($card['reserve'], 'kW'),
            'HOP: '.$figure($card['hop'], 'hari'),
            "Mesin operasi: *{$running} dari ".count($card['machines']).'*',
            $disturbed === [] ? null : 'Gangguan (FO): *'.implode(', ', $disturbed).'*',
            '',
            '_KIT-SIPP, PLN Nusantara Power UP Kendari_',
        ], fn (?string $line): bool => $line !== null));
    }

    /**
     * @param  Card  $card
     */
    public static function running(array $card): int
    {
        return count(array_filter($card['machines'], fn (array $machine): bool => $machine['status'] === MachineStatus::Ops->value));
    }

    /**
     * @param  Card  $card
     */
    public static function day(array $card): string
    {
        $date = Carbon::parse($card['date']);

        return "{$date->day} ".Indonesian::monthName($date->month)." {$date->year}";
    }

    /**
     * @param  Card  $card
     */
    public static function hour(array $card): string
    {
        return str_replace(':', '.', $card['slot']);
    }

    /** 3.420 / 141,44 / 0,9; "-" when it is not known. */
    public static function number(float|int|null $value, int $decimals = 2): string
    {
        if ($value === null) {
            return '-';
        }

        $text = number_format($value, $decimals, ',', '.');

        return str_contains($text, ',') ? rtrim(rtrim($text, '0'), ',') : $text;
    }
}
