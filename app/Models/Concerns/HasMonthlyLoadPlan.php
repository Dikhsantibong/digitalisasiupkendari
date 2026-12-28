<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Yearly load-test plan with one column per month (user, 2026-12-05):
 * beban_50 / beban_75 / beban_100 / realisasi hold month numbers ("1".."12").
 * By default a month sits in one load only (100% wins over 75% over 50%); see
 * {@see oneLoadPerMonth()}. Legacy "month-week" keys read as their month.
 */
trait HasMonthlyLoadPlan
{
    /**
     * Month keys ("1".."12"), unique and sorted; "8-3" reads as "8".
     *
     * @return list<string>
     */
    public static function monthKeys(mixed $keys): array
    {
        if (is_string($keys)) {
            $keys = json_decode($keys, true);
        }

        $months = [];
        foreach ((array) $keys as $key) {
            if (! is_scalar($key) || ! preg_match('/^\s*(\d{1,2})(?:-\d+)?\s*$/', (string) $key, $match)) {
                continue;
            }

            $month = (int) $match[1];
            if ($month >= 1 && $month <= 12) {
                $months[$month] = (string) $month;
            }
        }

        ksort($months);

        return array_values($months);
    }

    protected function beban50(): Attribute
    {
        return $this->loadMonths('beban_50', ['beban_75', 'beban_100']);
    }

    protected function beban75(): Attribute
    {
        return $this->loadMonths('beban_75', ['beban_100']);
    }

    protected function beban100(): Attribute
    {
        return $this->loadMonths('beban_100', []);
    }

    protected function realisasi(): Attribute
    {
        return $this->loadMonths('realisasi', []);
    }

    /**
     * Whether a month keeps only its highest load. A model whose machines run
     * through every load in the same month returns false.
     */
    protected function oneLoadPerMonth(): bool
    {
        return true;
    }

    /**
     * @param  list<string>  $higherLoads  loads whose months take precedence
     */
    private function loadMonths(string $column, array $higherLoads): Attribute
    {
        $higherLoads = $this->oneLoadPerMonth() ? $higherLoads : [];

        return Attribute::make(
            get: function (mixed $value, array $attributes) use ($higherLoads): array {
                $taken = [];
                foreach ($higherLoads as $higher) {
                    $taken = [...$taken, ...self::monthKeys($attributes[$higher] ?? null)];
                }

                return array_values(array_diff(self::monthKeys($value), $taken));
            },
            set: fn (mixed $value): array => [$column => json_encode(self::monthKeys($value))],
        );
    }
}
