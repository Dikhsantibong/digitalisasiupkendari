<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\PermissionName;
use App\Enums\UnitType;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operator\PresenceRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The unit and month of the Project Leader pages: a pembangkit the user may
 * open (never the kantor induk UP Kendari), this month when none is asked for.
 */
trait ResolvesProjectUnit
{
    protected function authorizeProjectLeader(Request $request): void
    {
        abort_unless($request->user()->hasPermissionTo(PermissionName::ProjectLeaderView), 403);
    }

    protected function projectUnit(User $user, ?int $unitId): Unit
    {
        if ($unitId !== null) {
            $unit = Unit::query()->findOrFail($unitId);
            abort_unless($unit->type !== UnitType::Up && $user->canAccessUnit($unit), 403);

            return $unit;
        }

        $unit = $this->projectUnits($user)->first();
        abort_if($unit === null, 403, 'Anda belum ditugaskan pada unit manapun.');

        return $unit;
    }

    /**
     * @return array{0: Unit, 1: int, 2: int}
     */
    protected function projectTarget(Request $request): array
    {
        $now = Carbon::now(PresenceRecorder::TIMEZONE);
        $month = $request->integer('month');
        $year = $request->integer('year');

        return [
            $this->projectUnit($request->user(), $request->filled('unit_id') ? $request->integer('unit_id') : null),
            $month >= 1 && $month <= 12 ? $month : $now->month,
            $year >= 2000 && $year <= 2100 ? $year : $now->year,
        ];
    }

    /**
     * @return array{units: list<array{id: int, name: string}>, years: list<int>}
     */
    protected function projectOptions(User $user, int $year): array
    {
        $current = Carbon::now(PresenceRecorder::TIMEZONE)->year;

        return [
            'units' => $this->projectUnits($user)->get(['id', 'name'])->map(fn (Unit $unit): array => ['id' => $unit->id, 'name' => $unit->name])->all(),
            'years' => collect(range($current - 3, $current + 1))->push($year)->unique()->sort()->values()->all(),
        ];
    }

    /**
     * @return Builder<Unit>
     */
    private function projectUnits(User $user): Builder
    {
        return Unit::query()->visibleTo($user)->where('type', '!=', UnitType::Up->value)->orderBy('name');
    }
}
