<?php

namespace App\Services\Dashboard;

use App\Services\Reports\ModuleResume;
use App\Support\Indonesian;
use Closure;
use Illuminate\Support\Carbon;

/**
 * The period of the dashboard figures (user, 2027-01-02): one month, or one
 * year added up per month. It names the months counted, the months they are
 * compared with and the months of the trend charts.
 *
 * The reports ({@see ModuleResume}) still ask the same builders for a month by
 * a date in it ({@see self::of()}).
 *
 * @phpstan-type Month array{month: int, year: int, label: string}
 */
final readonly class DashboardPeriod
{
    /**
     * @param  Carbon  $end  now in the running period, else its last day
     * @param  bool  $closed  a past period picked on the dashboard: what was filled in later is left out
     */
    private function __construct(
        public Carbon $end,
        public bool $yearly = false,
        public bool $closed = false,
    ) {}

    public static function of(Carbon|self $now): self
    {
        return $now instanceof self ? $now : new self($now->copy());
    }

    /** The month; a month still to come is the running one. */
    public static function month(int $month, int $year, Carbon $now): self
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();

        return $start->gte($now->copy()->startOfMonth())
            ? new self($now->copy())
            : new self($start->endOfMonth(), closed: true);
    }

    /** The year up to now, or a past year whole. */
    public static function year(int $year, Carbon $now): self
    {
        return $year >= $now->year
            ? new self($now->copy(), yearly: true)
            : new self(Carbon::create($year, 12, 1)->endOfMonth(), yearly: true, closed: true);
    }

    /** The running period by the clock of the units; a past one ends on its last day anywhere. */
    public function inTimezone(string $timezone): self
    {
        return $this->closed ? $this : new self($this->end->copy()->timezone($timezone), $this->yearly);
    }

    public function start(): Carbon
    {
        return $this->yearly ? $this->end->copy()->startOfYear() : $this->end->copy()->startOfMonth();
    }

    /**
     * The months counted in the figures.
     *
     * @return list<Month>
     */
    public function months(): array
    {
        return DashboardSupport::months($this->end, $this->yearly ? $this->end->month : 1);
    }

    /**
     * The months compared with: the month before, or the same months of the year before.
     *
     * @return list<Month>
     */
    public function previous(): array
    {
        return $this->yearly
            ? DashboardSupport::months($this->end->copy()->startOfMonth()->subYear(), $this->end->month)
            : DashboardSupport::months($this->end->copy()->startOfMonth()->subMonth(), 1);
    }

    /**
     * The months of the trend charts: the months of the year, or the last six.
     *
     * @return list<Month>
     */
    public function trend(): array
    {
        return $this->yearly ? $this->months() : DashboardSupport::months($this->end);
    }

    /**
     * Every month read for the figures, oldest first.
     *
     * @return list<Month>
     */
    public function all(): array
    {
        return $this->yearly ? [...$this->previous(), ...$this->months()] : $this->trend();
    }

    /**
     * A figure of the period, of the months it is compared with and of each
     * month of the trend.
     *
     * @template T
     *
     * @param  Closure(list<Month>): T  $read
     * @return array{value: T, previous: T, trend: list<T>}
     */
    public function figures(Closure $read): array
    {
        return [
            'value' => $read($this->months()),
            'previous' => $read($this->previous()),
            'trend' => array_map(fn (array $month): mixed => $read([$month]), $this->trend()),
        ];
    }

    /**
     * {@see self::figures()} of an amount per month added up, each month read once.
     *
     * @param  Closure(Month): (float|int)  $read
     * @return array{value: float|int, previous: float|int, trend: list<float|int>}
     */
    public function sums(Closure $read): array
    {
        $amounts = [];
        $amount = function (array $month) use (&$amounts, $read): float|int {
            return $amounts[DashboardSupport::key($month['year'], $month['month'])] ??= $read($month);
        };

        return $this->figures(fn (array $months): float|int => array_sum(array_map($amount, $months)));
    }

    public function label(): string
    {
        return $this->yearly ? "Tahun {$this->end->year}" : Indonesian::monthName($this->end->month).' '.$this->end->year;
    }

    /** What the change of a KPI is measured against. */
    public function compareLabel(): string
    {
        $previous = $this->previous();

        return match (true) {
            $this->yearly && $this->closed => 'vs '.$previous[0]['year'],
            $this->yearly => 'vs '.(count($previous) > 1 ? mb_substr($previous[0]['label'], 0, 3).'–' : '').mb_substr(end($previous)['label'], 0, 3).' '.$previous[0]['year'],
            $this->closed => 'vs '.mb_substr($previous[0]['label'], 0, 3).' '.$previous[0]['year'],
            default => 'vs bulan lalu',
        };
    }
}
