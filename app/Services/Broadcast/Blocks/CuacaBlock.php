<?php

namespace App\Services\Broadcast\Blocks;

use App\Models\Unit;
use App\Services\Broadcast\BroadcastContext;
use App\Services\Broadcast\UnitWeather;
use Illuminate\Support\Carbon;

/**
 * Cuaca terkini per unit (user, 2026-12-27), at the coordinates of Lokasi
 * Absensi, in the layout of the Data Engine message. It is the weather while
 * the message is written, whatever the date of the other data, so it carries
 * its own hour. Without an API key it is empty: the groups see nothing of it.
 *
 * @phpstan-import-type Weather from UnitWeather
 */
class CuacaBlock implements BroadcastBlock
{
    /** Naming the source is a condition of OpenWeather's licence. */
    private const SOURCE = 'Data cuaca © OpenWeather';

    public function __construct(private readonly UnitWeather $weather) {}

    public function key(): string
    {
        return 'cuaca';
    }

    public function label(): string
    {
        return 'Cuaca';
    }

    public function description(): string
    {
        return 'Cuaca terkini tiap unit: kondisi, suhu, kelembapan, angin, curah hujan, menurut titik koordinat di Lokasi Absensi.';
    }

    public function render(BroadcastContext $context): string
    {
        if (! $this->weather->configured()) {
            return '';
        }

        $units = $context->units();
        $weather = $this->weather->forUnits($units);
        $text = $units->map(fn (Unit $unit): string => $this->unitText($unit, $weather[$unit->id]))->implode("\n\n");

        return array_filter($weather) === [] ? $text : "{$text}\n".self::SOURCE;
    }

    /**
     * @param  Weather|null  $weather
     */
    private function unitText(Unit $unit, ?array $weather): string
    {
        if ($weather === null) {
            return "*Cuaca {$unit->name}*: - (".($unit->hasAttendanceLocation() ? 'data belum tersedia' : 'titik koordinat unit belum diatur').')';
        }

        $time = Carbon::createFromTimestamp($weather['observed_at'], config('wa_broadcast.timezone'))->format('H.i');
        $feelsLike = $weather['feels_like'] === null ? '' : ', terasa '.$this->number($weather['feels_like'], 1).' °C';
        $from = $weather['wind_from'] === null || round((float) $weather['wind_kmh']) < 1 ? '' : " dari {$weather['wind_from']}";

        return implode("\n", [
            "*Cuaca {$unit->name}*, pukul {$time} Wita:",
            "  Kondisi: {$weather['condition']}",
            '  Suhu: '.$this->number($weather['temperature'], 1)." °C{$feelsLike}",
            '  Kelembapan: '.($weather['humidity'] === null ? '-' : $this->number($weather['humidity'], 0).'%'),
            '  Angin: '.($weather['wind_kmh'] === null ? '-' : $this->number($weather['wind_kmh'], 0)." km/jam{$from}"),
            ...($weather['rain_mm'] === null ? [] : ['  Curah hujan: '.$this->number($weather['rain_mm'], 1).' mm/jam']),
        ]);
    }

    private function number(float $value, int $decimals): string
    {
        return number_format($value, $decimals, ',', '.');
    }
}
