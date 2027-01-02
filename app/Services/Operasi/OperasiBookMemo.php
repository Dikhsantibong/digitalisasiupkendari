<?php

namespace App\Services\Operasi;

use App\Models\Unit;
use App\Services\Reports\UlReportScope;
use Closure;

/**
 * Request-scoped memoizer for building the Laporan Operasi (Pengusahaan)
 * book. Identical read-only sheet computations (Pemakaian BBM, Stand kWh
 * Harian, Rincian BBM, Beban per Jam) are reused across chapters within a
 * single `run()` call and always discarded in `finally`. Outside `run()`,
 * nothing is cached.
 */
final class OperasiBookMemo
{
    /** @var array<string, mixed>|null */
    private static ?array $store = null;

    /**
     * Run a callback with an active memoization store. Nested calls reuse
     * the outer store without clearing it prematurely.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Closure $callback): mixed
    {
        if (self::$store !== null) {
            return $callback();
        }

        self::$store = [];

        try {
            return $callback();
        } finally {
            self::$store = null;
        }
    }

    /**
     * Return a memoized value when inside {@see self::run()}, otherwise
     * compute directly with no caching.
     *
     * @template T
     *
     * @param  Closure(): T  $compute
     * @return T
     */
    public static function remember(string $key, Closure $compute): mixed
    {
        if (self::$store === null) {
            return $compute();
        }

        if (! array_key_exists($key, self::$store)) {
            self::$store[$key] = $compute();
        }

        return self::$store[$key];
    }

    public static function active(): bool
    {
        return self::$store !== null;
    }

    /**
     * Store a computed value directly when inside {@see self::run()}.
     */
    public static function put(string $key, mixed $value): void
    {
        if (self::$store !== null) {
            self::$store[$key] = $value;
        }
    }

    public static function scopeKey(Unit $unit, int $month, int $year, string $extra = ''): string
    {
        $unitIds = implode(',', UlReportScope::unitIdsFor($unit->id));
        // The dashboard reads the same unit on its own and as the head of its UL.
        $read = UlReportScope::active() ? 'ul' : 'unit';

        return "{$read}|{$unitIds}|{$unit->id}|{$year}|{$month}|{$extra}";
    }
}
