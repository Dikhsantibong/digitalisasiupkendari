<?php

namespace App\Services\UpKendari;

use App\Enums\UnitType;
use App\Models\Unit;
use App\Models\UpKendariJadwalRow;
use App\Models\UpKendariJadwalSheet;
use App\Support\UpKendariJadwal;
use Illuminate\Support\Collection;

/**
 * One yearly jadwal of UP Kendari, as the page, the PDF and the Excel show it.
 * The rows are the pembangkit of the Master Unit (user, 2026-12-24): grouped
 * per Unit Layanan, both by name. A unit added to the master appears by itself.
 */
class JadwalSheet
{
    /**
     * @return array{
     *     year: int,
     *     settings: array{five_week_months: list<int>, red_weeks: list<string>, activities: list<array{week: string, label: string}>, document: array<string, string>, items: list<string>},
     *     rows: list<array{unit_id: int, no: int, name: string, group: string, lama_perjalanan: string, rencana: list<string>, realisasi: list<string>}>
     * }
     */
    public function build(string $jadwal, int $year): array
    {
        $saved = UpKendariJadwalRow::query()->where('jadwal', $jadwal)->where('year', $year)->get()->keyBy('site_unit_id');
        $filled = $saved->filter(fn (UpKendariJadwalRow $row): bool => ($row->rencana ?? []) !== [] || ($row->realisasi ?? []) !== []);

        return [
            'year' => $year,
            'settings' => $this->settings($jadwal, $year),
            'rows' => $this->sites($filled->keys()->all())
                ->map(fn (Unit $unit, int $index): array => [
                    'unit_id' => $unit->id,
                    'no' => $index + 1,
                    'name' => $unit->name,
                    'group' => $unit->serviceUnit->name ?? 'Unit lain',
                    'lama_perjalanan' => $saved->get($unit->id)->lama_perjalanan ?? '',
                    'rencana' => $saved->get($unit->id)->rencana ?? [],
                    'realisasi' => $saved->get($unit->id)->realisasi ?? [],
                ])
                ->all(),
        ];
    }

    /**
     * The year a sheet opens on: this year, or the nearest year that has a plan
     * while this year has none (the 2027 plan is made in 2026).
     */
    public function defaultYear(string $jadwal, int $currentYear): int
    {
        $years = UpKendariJadwalSheet::query()->where('jadwal', $jadwal)->pluck('year');

        return $years->sortBy(fn (int $year): array => [abs($year - $currentYear), -$year])->first() ?? $currentYear;
    }

    /**
     * @return list<int>
     */
    public function years(string $jadwal, int $currentYear, int $selected): array
    {
        return UpKendariJadwalSheet::query()->where('jadwal', $jadwal)->pluck('year')
            ->merge(range($currentYear - 1, $currentYear + 2))
            ->push($selected)
            ->unique()->sort()->values()->all();
    }

    /**
     * Active pembangkit, plus those switched off since that still hold a plan.
     *
     * @param  list<int>  $filledIds
     * @return Collection<int, Unit>
     */
    public function sites(array $filledIds = []): Collection
    {
        return Unit::query()
            ->where('type', '!=', UnitType::Up->value)
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $filledIds))
            ->with('serviceUnit:id,name')
            ->get(['id', 'name', 'service_unit_id'])
            ->sortBy([
                fn (Unit $a, Unit $b): int => ($a->serviceUnit === null) <=> ($b->serviceUnit === null),
                fn (Unit $a, Unit $b): int => strnatcasecmp($a->serviceUnit->name ?? '', $b->serviceUnit->name ?? ''),
                fn (Unit $a, Unit $b): int => strnatcasecmp($a->name, $b->name),
            ])
            ->values();
    }

    /**
     * @return array{five_week_months: list<int>, red_weeks: list<string>, activities: list<array{week: string, label: string}>, document: array<string, string>, items: list<string>}
     */
    private function settings(string $jadwal, int $year): array
    {
        $saved = UpKendariJadwalSheet::query()->where('jadwal', $jadwal)->where('year', $year)->first()?->settings ?? [];

        return [...UpKendariJadwal::defaultSettings($jadwal, $year), ...$saved];
    }
}
