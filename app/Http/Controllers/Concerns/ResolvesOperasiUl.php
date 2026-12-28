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
 *
 * A UL with units led by their own TL Ophar is split per lingkup TL (user,
 * 2026-12-20): UL Wua-Wua gives "PLTD Wua-Wua" and "PLTD Langara", each with
 * its own data, except for accounts that only read the whole UL (Manager UL).
 * The K3 pages (TL K3) keep the whole UL, and so does a page printed as a
 * chapter of the Laporan Operasi ({@see self::embeddedUl()}).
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
            foreach ($this->operasiUlHeads($user, $group) as $option) {
                $options->push($option);
            }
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
     * The option(s) of one UL: its induk unit, or the head unit of every
     * lingkup TL the user reaches.
     *
     * @param  Collection<int, Unit>  $visibleUnits  the user's units of the UL
     * @return list<array{id: int, name: string, service_unit_id: int|null}>
     */
    private function operasiUlHeads(User $user, Collection $visibleUnits): array
    {
        $ul = $visibleUnits->first()->serviceUnit;

        if ($ul !== null && $this->separatesTeamLeaders() && UlReportScope::worksPerTeamLeader($user, $ul)) {
            $groups = UlReportScope::teamLeaderGroups($ul);

            if ($groups->count() > 1) {
                return $groups
                    ->filter(fn (Collection $units): bool => $units->pluck('id')->intersect($visibleUnits->pluck('id'))->isNotEmpty())
                    ->map(fn (Collection $units): array => [
                        'id' => $units->first()->id,
                        'name' => $units->first()->name,
                        'service_unit_id' => $ul->id,
                    ])
                    ->values()
                    ->all();
            }
        }

        $induk = UlReportScope::induk($visibleUnits->first());

        return [[
            'id' => $induk->id,
            'name' => $ul?->name ?? $induk->name,
            'service_unit_id' => $induk->service_unit_id,
        ]];
    }

    /** The K3 pages belong to the TL K3, whose UL is not split by TL Ophar. */
    private function separatesTeamLeaders(): bool
    {
        return ! str_starts_with(static::class, 'App\\Http\\Controllers\\K3\\');
    }

    /**
     * Switch the request to the lingkup TL of the unit when the user works per
     * TL, and return the head unit its sheets are kept on.
     */
    private function operasiUlHeadOf(Unit $unit, User $user): Unit
    {
        $ul = $unit->serviceUnit()->first();
        $separate = $ul !== null && $this->separatesTeamLeaders() && UlReportScope::worksPerTeamLeader($user, $ul);
        UlReportScope::separateTeamLeaders($separate);

        return $separate
            ? Unit::query()->findOrFail(UlReportScope::teamLeaderUnitIds($unit)[0])
            : UlReportScope::induk($unit);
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
        if ($request->attributes->getBoolean('embedded_in_report') && UlReportScope::active()) {
            return $this->embeddedUl($request);
        }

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
                $candidate = $this->operasiUlHeadOf($requested, $user);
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

        $this->operasiUlHeadOf($induk, $user);
        $ulLabel = $options->firstWhere('id', $induk->id)['name'];
        $ulUnitIds = UlReportScope::unitIdsFor($induk->id);

        return [$induk, $options, $ulLabel, $ulUnitIds];
    }

    /**
     * The UL of the Laporan Operasi a page is printed in. The report is one per
     * UL and has checked who may open it, so its chapters hold the whole UL
     * whoever opens it — also a TL Ophar who fills only his own unit's sheets.
     * The attribute is set by the report itself, never by the browser.
     *
     * @return array{0: Unit, 1: Collection<int, array{id: int, name: string, service_unit_id: int|null}>, 2: string, 3: list<int>}
     */
    private function embeddedUl(Request $request): array
    {
        UlReportScope::separateTeamLeaders(false);
        $induk = Unit::query()->with('serviceUnit:id,name')->findOrFail($request->integer('unit_id'));

        return [
            $induk,
            collect([['id' => $induk->id, 'name' => $induk->name, 'service_unit_id' => $induk->service_unit_id]]),
            $induk->name,
            UlReportScope::unitIdsFor($induk->id),
        ];
    }

    /**
     * True when the user can access any active unit of the same UL (or lingkup
     * TL) as the given unit id (including sub-unit users acting on UL records).
     */
    protected function canAccessOperasiUlUnit(User $user, int $unitId): bool
    {
        $unit = Unit::query()->find($unitId);
        if ($unit === null) {
            return false;
        }
        $this->operasiUlHeadOf($unit, $user);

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
