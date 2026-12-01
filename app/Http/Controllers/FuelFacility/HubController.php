<?php

namespace App\Http\Controllers\FuelFacility;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bagian FUEL FACILITY (user, 2026-12-02): the Jadwal and Input Project hubs.
 * The menus are ready; their pages are added later, so each hub lists its
 * cards from the page itself and shows the unit / period filters.
 */
class HubController extends Controller
{
    public function jadwal(Request $request): Response
    {
        return $this->hub($request, 'fuel-facility/jadwal/index');
    }

    public function input(Request $request): Response
    {
        return $this->hub($request, 'fuel-facility/input/index');
    }

    private function hub(Request $request, string $component): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::FuelFacilityInputView), 403);

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', (int) $request->integer('unit_id')) ?? $units->first();
        $now = Carbon::now();

        return Inertia::render($component, [
            'filters' => [
                'unit_id' => $unit->id,
                'month' => max(1, min(12, (int) ($request->integer('month') ?: $now->month))),
                'year' => (int) ($request->integer('year') ?: $now->year),
            ],
            'options' => [
                'units' => $units->all(),
                'years' => range($now->year - 3, $now->year + 1),
            ],
            'can_write' => $user->hasPermissionTo(PermissionName::FuelFacilityInputWrite),
        ]);
    }
}
