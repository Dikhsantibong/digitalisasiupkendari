<?php

namespace App\Services\Broadcast;

use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What a message is composed for: the date of the data, the unit of the
 * destination (null = every active unit) and the hour of the data ("HH:00",
 * midnight = "24:00" of the day it closes).
 */
final readonly class BroadcastContext
{
    public function __construct(
        public Carbon $date,
        public ?Unit $unit = null,
        public ?string $slot = null,
    ) {}

    /**
     * The date and hour a message sent at $now (WITA) reports: the last whole
     * hour, on the logsheet of the day that hour belongs to.
     *
     * @return array{0: Carbon, 1: string}
     */
    public static function lastHour(Carbon $now): array
    {
        return $now->hour === 0
            ? [$now->copy()->subDay()->startOfDay(), '24:00']
            : [$now->copy()->startOfDay(), sprintf('%02d:00', $now->hour)];
    }

    /**
     * The hour of the data: the given one; without it the last whole hour
     * today, or the end of an earlier day.
     */
    public function hour(): string
    {
        $now = Carbon::now(config('wa_broadcast.timezone'));

        return $this->slot ?? ($this->date->toDateString() === $now->toDateString() ? $now->format('H:00') : '24:00');
    }

    /**
     * The units the message carries: its own unit, else every unit with data.
     *
     * @return Collection<int, Unit>
     */
    public function units(): Collection
    {
        return $this->unit !== null ? collect([$this->unit]) : self::unitsWithData()->get();
    }

    /**
     * The units with data to broadcast: active, with an active mesin.
     *
     * @return Builder<Unit>
     */
    public static function unitsWithData(): Builder
    {
        return Unit::query()->where('is_active', true)
            ->whereHas('machines', fn (Builder $machines) => $machines->where('is_active', true))
            ->orderBy('name');
    }
}
