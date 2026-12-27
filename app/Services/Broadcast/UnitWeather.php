<?php

namespace App\Services\Broadcast;

use App\Models\Unit;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The weather now at each unit (user, 2026-12-27), from OpenWeather at the
 * coordinates of Administrasi → Lokasi Absensi. OpenWeather, because it answers
 * per coordinate, renews its data about every 10 minutes and its free plan may
 * be used by a company as long as the source is named.
 *
 * A message must never wait long for it or fail because of it: one miss reads
 * every unit of the broadcast at the same time, so the messages after it come
 * from the cache, and a unit without an answer is simply null for a moment.
 * The key travels in the address, so an exception message is never logged.
 *
 * @phpstan-type Weather array{condition: string, temperature: float, feels_like: float|null, humidity: float|null, wind_kmh: float|null, wind_from: string|null, rain_mm: float|null, observed_at: int}
 */
class UnitWeather
{
    private const CACHE_MINUTES = 10;

    /** A unit without an answer is not asked again for this long. */
    private const RETRY_MINUTES = 2;

    private const CONNECT_SECONDS = 3;

    private const TIMEOUT_SECONDS = 5;

    private const STATUS = 'broadcast:cuaca-status';

    private const WIND_FROM = ['Utara', 'Timur Laut', 'Timur', 'Tenggara', 'Selatan', 'Barat Daya', 'Barat', 'Barat Laut'];

    public function configured(): bool
    {
        return filled(config('wa_broadcast.weather.key'));
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @return array<int, Weather|null> by unit id; null = no coordinates or no answer
     */
    public function forUnits(Collection $units): array
    {
        $located = $units->filter(fn (Unit $unit): bool => $unit->hasAttendanceLocation());

        if ($this->configured() && $located->contains(fn (Unit $unit): bool => ! $this->known($unit))) {
            $this->read($located->concat(BroadcastContext::unitsWithData()->whereNotNull('latitude')->whereNotNull('longitude')->get())
                ->reject(fn (Unit $unit): bool => $this->known($unit)));
        }

        return $units->mapWithKeys(fn (Unit $unit): array => [
            $unit->id => $unit->hasAttendanceLocation() ? (Cache::get($this->cacheKey($unit)) ?: null) : null,
        ])->all();
    }

    /**
     * What the admin page shows about it.
     *
     * @return array{configured: bool, working: bool|null, checked_at: string|null, error: string|null, units_without_location: list<string>}
     */
    public function status(): array
    {
        $last = $this->configured() ? Cache::get(self::STATUS) : null;

        return [
            'configured' => $this->configured(),
            'working' => $last === null ? null : $last['error'] === null,
            'checked_at' => $last === null ? null : Carbon::createFromTimestamp($last['at'], config('wa_broadcast.timezone'))->format('d/m/Y H:i'),
            'error' => $last['error'] ?? null,
            'units_without_location' => BroadcastContext::unitsWithData()
                ->where(fn ($query) => $query->whereNull('latitude')->orWhereNull('longitude'))
                ->pluck('name')->all(),
        ];
    }

    /**
     * Asks OpenWeather for all these units at once and keeps the answers.
     *
     * @param  Collection<int, Unit>  $units
     */
    private function read(Collection $units): void
    {
        $places = $units->unique(fn (Unit $unit): string => $this->cacheKey($unit))
            ->keyBy(fn (Unit $unit): string => $this->cacheKey($unit));

        $answers = Http::pool(fn (Pool $pool): array => $places->map(fn (Unit $unit, string $key) => $pool->as($key)
            ->baseUrl((string) config('wa_broadcast.weather.base_url'))
            ->acceptJson()
            ->connectTimeout(self::CONNECT_SECONDS)
            ->timeout(self::TIMEOUT_SECONDS)
            ->retry(2, 300, fn (Throwable $e): bool => $e instanceof ConnectionException || ($e instanceof RequestException && $e->response->serverError()), throw: false)
            ->get('/data/2.5/weather', [
                'lat' => (float) $unit->latitude,
                'lon' => (float) $unit->longitude,
                'units' => 'metric',
                'lang' => 'id',
                'appid' => config('wa_broadcast.weather.key'),
            ]))->all());

        $error = null;
        $read = 0;
        foreach ($places->keys() as $key) {
            $answer = $answers[$key] ?? null;
            $weather = $answer instanceof Response && $answer->ok() ? $this->parse((array) $answer->json()) : null;

            Cache::put($key, $weather ?? false, now()->addMinutes($weather === null ? self::RETRY_MINUTES : self::CACHE_MINUTES));

            if ($weather === null) {
                $error ??= $this->problem($answer instanceof Response ? $answer->status() : null);
            } else {
                $read++;
            }
        }

        Cache::put(self::STATUS, ['at' => now()->getTimestamp(), 'error' => $read > 0 ? null : $error], now()->addWeek());

        if ($error !== null) {
            Log::warning('Broadcast weather could not be read for every unit.', ['error' => $error, 'read' => $read, 'asked' => $places->count()]);
        }
    }

    private function problem(?int $status): string
    {
        return match ($status) {
            401 => 'Kunci API ditolak OpenWeather. Periksa OPENWEATHER_API_KEY; kunci baru bisa perlu beberapa jam sampai aktif.',
            429 => 'Batas permintaan OpenWeather tercapai.',
            null => 'OpenWeather tidak dapat dihubungi dari server.',
            default => "OpenWeather menjawab tanpa data cuaca (HTTP {$status}).",
        };
    }

    /**
     * @param  array<string, mixed>  $body
     * @return Weather|null
     */
    private function parse(array $body): ?array
    {
        $temperature = data_get($body, 'main.temp');
        $condition = data_get($body, 'weather.0.id');

        if (! is_numeric($temperature) || ! is_numeric($condition) || ! is_numeric($body['dt'] ?? null)) {
            return null;
        }

        $number = function (string $path) use ($body): ?float {
            $value = data_get($body, $path);

            return is_numeric($value) ? (float) $value : null;
        };
        $wind = $number('wind.speed');
        $direction = $number('wind.deg');

        return [
            'condition' => self::condition((int) $condition, (string) data_get($body, 'weather.0.description')),
            'temperature' => (float) $temperature,
            'feels_like' => $number('main.feels_like'),
            'humidity' => $number('main.humidity'),
            // OpenWeather gives m/s and the direction the wind comes from.
            'wind_kmh' => $wind === null ? null : $wind * 3.6,
            'wind_from' => $direction === null ? null : self::WIND_FROM[(int) round($direction / 45) % 8],
            // Only sent while it rains.
            'rain_mm' => $number('rain.1h'),
            'observed_at' => (int) $body['dt'],
        ];
    }

    /** OpenWeather's condition codes in the words BMKG uses; its own Indonesian text for the rest. */
    private static function condition(int $code, string $description): string
    {
        return match (true) {
            in_array($code, [210, 211, 212, 221], true) => 'Petir',
            $code >= 200 && $code < 300 => 'Hujan petir',
            $code >= 300 && $code < 400 => 'Gerimis',
            in_array($code, [500, 520], true) => 'Hujan ringan',
            in_array($code, [501, 521], true) => 'Hujan sedang',
            in_array($code, [502, 503, 504, 522, 531], true) => 'Hujan lebat',
            $code === 701 => 'Kabut tipis',
            $code === 711 => 'Berasap',
            $code === 721 => 'Udara kabur',
            $code === 741 => 'Kabut',
            $code === 771 => 'Angin kencang',
            $code === 781 => 'Puting beliung',
            $code === 800 => 'Cerah',
            in_array($code, [801, 802], true) => 'Cerah berawan',
            $code === 803 => 'Berawan',
            $code === 804 => 'Berawan tebal',
            default => $description === '' ? '-' : Str::ucfirst($description),
        };
    }

    private function known(Unit $unit): bool
    {
        return Cache::has($this->cacheKey($unit));
    }

    /** By place, so a changed coordinate is read at once. */
    private function cacheKey(Unit $unit): string
    {
        return "broadcast:cuaca:{$unit->latitude},{$unit->longitude}";
    }
}
