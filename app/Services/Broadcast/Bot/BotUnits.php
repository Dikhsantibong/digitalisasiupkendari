<?php

namespace App\Services\Broadcast\Bot;

use App\Models\Unit;
use App\Services\Broadcast\BroadcastContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The unit meant by what somebody types: "poasia", "wuawua", "bau bau",
 * "pltg kolaka", "poasia containerized". A name shared by several units
 * (PLTD and PLTG Kolaka) gives them all, so the bot can ask.
 */
class BotUnits
{
    private const TYPES = ['pltd', 'pltm', 'pltmg', 'pltg', 'pltu'];

    /** @var Collection<int, Unit>|null */
    private ?Collection $units = null;

    /**
     * @param  list<string>  $words
     * @return Collection<int, Unit>
     */
    public function find(array $words): Collection
    {
        [$types, $words] = $this->split($words);
        $pool = $types === [] ? $this->units() : $this->units()->filter(fn (Unit $unit): bool => in_array(self::typeOf($unit), $types, true));

        if ($words === []) {
            return $types === [] ? collect() : $pool->values();
        }

        $exact = $pool->filter(fn (Unit $unit): bool => self::nameOf($unit) === implode('', $words));

        return ($exact->isNotEmpty() ? $exact : $pool->filter(
            fn (Unit $unit): bool => strlen(implode('', $words)) >= 3
                && collect($words)->every(fn (string $word): bool => strlen($word) >= 2 && str_contains(self::nameOf($unit), $word)),
        ))->values();
    }

    /**
     * Units whose name is nearly what was typed.
     *
     * @param  list<string>  $words
     * @return Collection<int, Unit>
     */
    public function similar(array $words): Collection
    {
        $typed = implode('', $this->split($words)[1]);

        return strlen($typed) < 4 ? collect() : $this->units()
            ->filter(fn (Unit $unit): bool => levenshtein($typed, self::nameOf($unit)) <= 2)
            ->values();
    }

    /** What to type for this unit: "poasia", or "pltg kolaka" when the name is shared. */
    public function typed(Unit $unit): string
    {
        $shared = $this->units()->filter(fn (Unit $other): bool => self::nameOf($other) === self::nameOf($unit))->count() > 1;

        return Str::lower($shared ? $unit->name : self::withoutType($unit));
    }

    /**
     * @return Collection<int, Unit>
     */
    public function units(): Collection
    {
        return $this->units ??= BroadcastContext::unitsWithData()->with('serviceUnit')->get()->toBase();
    }

    /**
     * @param  list<string>  $words
     * @return array{0: list<string>, 1: list<string>} types of plant and the other words
     */
    private function split(array $words): array
    {
        $words = array_map(fn (string $word): string => str_replace('kontainer', 'container', $word), $words);

        return [array_values(array_intersect($words, self::TYPES)), array_values(array_diff($words, self::TYPES))];
    }

    private static function typeOf(Unit $unit): string
    {
        return Str::lower(Str::before($unit->name, ' '));
    }

    /** The name without its type, only letters and digits: "wuawua". */
    private static function nameOf(Unit $unit): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', Str::lower(self::withoutType($unit)));
    }

    private static function withoutType(Unit $unit): string
    {
        return in_array(self::typeOf($unit), self::TYPES, true) ? Str::after($unit->name, ' ') : $unit->name;
    }
}
