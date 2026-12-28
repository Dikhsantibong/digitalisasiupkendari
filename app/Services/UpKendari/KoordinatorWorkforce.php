<?php

namespace App\Services\UpKendari;

use App\Enums\UnitType;
use App\Enums\UpKendariPosition;
use App\Models\Employee;
use App\Models\Unit;
use App\Services\Monitoring\OperationalMonitoring;
use App\Services\ProjectLeader\WorkforceRoster;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

/**
 * What the menu Koordinator Project of UP Kendari reads (user, 2026-12-29): the
 * tenaga kerja of Master Pegawai and their absensi, of the unit UP Kendari
 * itself and every open pembangkit. Nothing is stored or changed here.
 *
 * @phpstan-type Totals array{pegawai: int, jadwal_kerja: int, hadir: int, terlambat: int, tidak_hadir: int, sakit: int, izin: int, cuti: int, alpha: int, percent: int|null}
 * @phpstan-type AttendanceGroup array{unit: array{id: int, name: string}, totals: Totals, employees: list<array<string, mixed>>}
 */
class KoordinatorWorkforce
{
    private const COUNTS = ['jadwal_kerja', 'hadir', 'terlambat', 'tidak_hadir', 'sakit', 'izin', 'cuti', 'alpha'];

    public function __construct(
        private readonly OperationalMonitoring $monitoring,
        private readonly WorkforceRoster $roster,
    ) {}

    /**
     * UP Kendari first, then the open pembangkit per UL.
     *
     * @return Collection<int, Unit>
     */
    public function units(): Collection
    {
        return Unit::query()->where('is_active', true)->with('serviceUnit:id,name')->get()
            ->sort(fn (Unit $a, Unit $b): int => ($b->type === UnitType::Up) <=> ($a->type === UnitType::Up)
                ?: strnatcasecmp($a->serviceUnit->name ?? '', $b->serviceUnit->name ?? '')
                ?: strnatcasecmp($a->name, $b->name))
            ->values();
    }

    /**
     * Everyone under their own unit of Master Pegawai, in the order of the
     * Formasi (UP Kendari: of its structure, as its absensi). The Tim CBM PDM
     * is counted at UP Kendari, not again at PLTD Wua-Wua as the report of its
     * Project Leader does.
     *
     * @return SupportCollection<int, Employee>
     */
    public function employees(Unit $unit): SupportCollection
    {
        $employees = $this->roster->employees($unit)->where('unit_id', $unit->id);
        $structure = array_flip(array_column(UpKendariPosition::cases(), 'value'));

        return $employees->sortBy(fn (Employee $employee): int => $structure[(string) $employee->position] ?? count($structure))->values();
    }

    /**
     * The month per employee, with the totals of each unit.
     *
     * @param  Collection<int, Unit>  $units
     * @return list<AttendanceGroup>
     */
    public function attendance(Collection $units, int $month, int $year): array
    {
        $rows = collect($this->monitoring->attendance($units, $month, $year)['employees'])->groupBy('unit_id');

        return $units->map(function (Unit $unit) use ($rows): array {
            $employees = $rows->get($unit->id, collect())
                ->map(fn (array $row): array => collect($row)->only(['id', 'name', 'nip', 'position', 'regu', 'group_label', ...self::COUNTS, 'percent'])->all())
                ->values()->all();

            return ['unit' => ['id' => $unit->id, 'name' => $unit->name], 'totals' => $this->totals($employees), 'employees' => $employees];
        })->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>  $employees
     * @return Totals
     */
    public function totals(array $employees): array
    {
        $sums = [];
        foreach (self::COUNTS as $key) {
            $sums[$key] = (int) array_sum(array_column($employees, $key));
        }

        return [
            'pegawai' => count($employees),
            ...$sums,
            // As in the Jadwal Shift: the attended part of the shifts that are due.
            'percent' => $sums['jadwal_kerja'] > 0
                ? (int) round(max(0, $sums['jadwal_kerja'] - $sums['tidak_hadir']) / $sums['jadwal_kerja'] * 100)
                : null,
        ];
    }
}
