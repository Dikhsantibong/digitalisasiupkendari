<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Unit;
use App\Models\User;
use App\Services\Reports\UlReportScope;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Resolves the active Unit Layanan (UL) for Akses Pengusahaan Operasi pages:
 * the filter only exposes ULs (each backed by its induk unit's id so existing
 * routes, requests and signatures keep working unchanged), while reads run inside
 * {@see UlReportScope::run()} to combine every active unit of that UL.
 */
trait ResolvesOperasiUl
{
    /**
     * One dropdown option per visible UL (labeled with the UL's name), keyed by
     * its induk unit's id. Any active unit without a service_unit_id falls back
     * to its own entry.
     *
     * @return Collection<int, array{id: int, name: string, service_unit_id: int|null}>
     */
    protected function operasiUlOptions(User $user): Collection
    {
        $visible = Unit::query()
            ->visibleTo($user)
            ->with('serviceUnit:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'service_unit_id', 'is_active']);

        $options = collect();
        $grouped = $visible->filter(fn (Unit $unit): bool => $unit->service_unit_id !== null)->groupBy('service_unit_id');

        foreach ($grouped as $group) {
            $first = $group->first();
            $induk = UlReportScope::induk($first);
            $induk->loadMissing('serviceUnit:id,name');

            $options->push([
                'id' => $induk->id,
                'name' => $induk->serviceUnit?->name ?? $induk->name,
                'service_unit_id' => $induk->service_unit_id,
            ]);
        }

        foreach ($visible->filter(fn (Unit $unit): bool => $unit->service_unit_id === null) as $standalone) {
            $options->push([
                'id' => $standalone->id,
                'name' => $standalone->name,
                'service_unit_id' => null,
            ]);
        }

        return $options->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Resolve the selected UL's induk unit, dropdown options, UL display name,
     * and all active unit IDs in the UL. Accepts either `unit_id` (any unit of
     * the UL or its induk) or `service_unit_id`.
     *
     * @return array{0: Unit, 1: Collection<int, array{id: int, name: string, service_unit_id: int|null}>, 2: string, 3: list<int>}
     */
    protected function resolveOperasiUl(Request $request, User $user, bool $requireParam = false, bool $forbidForeign = false): array
    {
        $options = $this->operasiUlOptions($user);
        abort_if($options->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $induk = null;

        if ($request->filled('unit_id')) {
            $requested = Unit::query()->with('serviceUnit:id,name')->find((int) $request->integer('unit_id'));
            if ($requested === null) {
                if ($requireParam || $forbidForeign) {
                    abort(404);
                }
            } else {
                $candidate = UlReportScope::induk($requested);
                $candidate->loadMissing('serviceUnit:id,name');

                if ($options->contains('id', $candidate->id)) {
                    $induk = $candidate;
                } elseif ($requireParam || $forbidForeign) {
                    abort(403);
                }
            }
        } elseif ($request->filled('service_unit_id')) {
            $matched = $options->firstWhere('service_unit_id', (int) $request->integer('service_unit_id'));
            abort_if(($requireParam || $forbidForeign) && $matched === null, 403);
            if ($matched !== null) {
                $induk = Unit::query()->with('serviceUnit:id,name')->findOrFail($matched['id']);
            }
        } elseif ($requireParam) {
            abort(404);
        }

        if ($induk === null) {
            $induk = Unit::query()->with('serviceUnit:id,name')->findOrFail($options->first()['id']);
        }

        abort_unless($options->contains('id', $induk->id), 403);

        $ulLabel = $induk->serviceUnit?->name ?? $induk->name;
        $ulUnitIds = UlReportScope::unitIdsFor($induk->id);

        return [$induk, $options, $ulLabel, $ulUnitIds];
    }

    /**
     * True when the user can access any active unit belonging to the same UL
     * as the given unit id (including sub-unit users acting on UL records).
     */
    protected function canAccessOperasiUlUnit(User $user, int $unitId): bool
    {
        return collect(UlReportScope::unitIdsFor($unitId))
            ->contains(fn (int $id): bool => $user->canAccessUnit($id));
    }

    /**
     * @return array{id: int, name: string}
     */
    protected function ulUnitPayload(Unit $induk, string $ulLabel): array
    {
        return ['id' => $induk->id, 'name' => $ulLabel];
    }

    /**
     * Active unit IDs in the UL other than the induk unit itself (used to delete
     * superseded sibling-unit singleton records after saving combined UL data on induk).
     *
     * @return list<int>
     */
    protected function otherUlUnitIds(Unit $induk): array
    {
        return array_values(array_diff(UlReportScope::unitIdsFor($induk->id), [$induk->id]));
    }

    /**
     * A lightweight clone of the induk unit whose display name is the UL name,
     * safe to pass to PDF views and filenames without mutating queries.
     */
    protected function displayUnitForPdf(Unit $induk, string $ulLabel): Unit
    {
        $clone = $induk->replicate();
        $clone->setAttribute('id', $induk->id);
        $clone->setAttribute('name', $ulLabel);

        return $clone;
    }
}
