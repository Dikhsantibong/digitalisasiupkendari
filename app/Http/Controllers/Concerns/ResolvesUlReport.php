<?php

namespace App\Http\Controllers\Concerns;

use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\Request;

/**
 * Laporan per bidang (Laporan Operasi / Pemeliharaan / K3) are per UL (user,
 * 2026-12-04): `service_unit_id` picks the UL, an old `unit_id` link opens
 * its unit's UL. The document lives on the UL's induk unit and is built in
 * {@see UlReportScope::run()} so it combines every unit of the UL.
 */
trait ResolvesUlReport
{
    /**
     * The induk unit and its UL (null for a unit outside any UL, which keeps
     * its own report), plus the period.
     *
     * @return array{0: Unit, 1: ServiceUnit|null, 2: int, 3: int}
     */
    protected function ulTarget(Request $request): array
    {
        $user = $request->user();

        if ($request->filled('service_unit_id')) {
            $ul = ServiceUnit::query()->findOrFail($request->integer('service_unit_id'));
            $induk = $this->ulInduk($ul, $user);
        } elseif ($request->filled('unit_id')) {
            [$induk, $ul] = $this->ulIndukForUnit($request->integer('unit_id'), $user);
        } else {
            $ul = UlReportScope::visibleUls($user)->first();
            if ($ul !== null) {
                $induk = $this->ulInduk($ul, $user);
            } else {
                $induk = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->first();
                abort_if($induk === null, 403, 'Anda belum ditugaskan pada unit manapun.');
            }
        }

        $now = now();
        $month = (int) ($request->integer('month') ?: $now->month);
        $year = (int) ($request->integer('year') ?: $now->year);
        abort_unless($month >= 1 && $month <= 12 && $year >= 2000 && $year <= 2100, 404);

        return [$induk, $ul, $month, $year];
    }

    /** The UL's induk unit, when the user may open any unit of the UL. */
    protected function ulInduk(ServiceUnit $ul, User $user): Unit
    {
        $units = UlReportScope::units($ul);
        abort_if($units->isEmpty(), 404, 'UL ini belum memiliki unit aktif.');
        abort_unless($units->contains(fn (Unit $unit): bool => $user->canAccessUnit($unit)), 403);

        return $units->first();
    }

    /**
     * The induk unit (and UL) a unit's report is filed on; a unit outside any
     * UL is its own.
     *
     * @return array{0: Unit, 1: ServiceUnit|null}
     */
    protected function ulIndukForUnit(int $unitId, User $user): array
    {
        $unit = Unit::query()->findOrFail($unitId);
        $ul = $unit->serviceUnit()->first();

        if ($ul === null || UlReportScope::units($ul)->isEmpty()) {
            abort_unless($user->canAccessUnit($unit), 403);

            return [$unit, null];
        }

        return [$this->ulInduk($ul, $user), $ul];
    }

    /**
     * @return array{unit_id: int, service_unit_id: int|null, ul_name: string, month: int, year: int}
     */
    protected function ulFilters(Unit $induk, ?ServiceUnit $ul, int $month, int $year): array
    {
        return ['unit_id' => $induk->id, 'service_unit_id' => $ul?->id, 'ul_name' => $ul?->name ?? $induk->name, 'month' => $month, 'year' => $year];
    }

    /**
     * Filters of a Laporan landing page: the UL (laporan per bidang) and,
     * within it, the unit of the Laporan Project (still per unit).
     *
     * @return array{filters: array{service_unit_id: int|null, unit_id: int, month: int, year: int}, uls: list<array{id: int, name: string}>, units: list<array{id: int, name: string}>}
     */
    protected function ulIndexProps(Request $request): array
    {
        $user = $request->user();
        $visible = Unit::query()->visibleTo($user)->orderBy('name')->get(['id', 'name', 'service_unit_id']);
        $uls = UlReportScope::visibleUls($user);

        $ul = $uls->firstWhere('id', $request->integer('service_unit_id'))
            ?? $uls->firstWhere('id', $visible->firstWhere('id', $request->integer('unit_id'))?->service_unit_id)
            ?? $uls->first();

        // Units of the chosen UL the user may open; without any UL every visible unit.
        $units = $ul !== null
            ? UlReportScope::units($ul)->filter(fn (Unit $unit): bool => $user->canAccessUnit($unit))->sortBy('name')->values()
            : $visible;
        if ($units->isEmpty()) {
            $units = $visible;
        }
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', $request->integer('unit_id')) ?? $units->first();
        $now = now();

        return [
            'filters' => [
                'service_unit_id' => $ul?->id,
                'unit_id' => $unit->id,
                'month' => (int) ($request->integer('month') ?: $now->month),
                'year' => (int) ($request->integer('year') ?: $now->year),
            ],
            'uls' => $uls->map(fn (ServiceUnit $item): array => ['id' => $item->id, 'name' => $item->name])->all(),
            'units' => $units->map(fn (Unit $item): array => ['id' => $item->id, 'name' => $item->name])->values()->all(),
        ];
    }
}
