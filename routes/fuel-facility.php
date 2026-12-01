<?php

use App\Http\Controllers\FuelFacility\HubController;
use Illuminate\Support\Facades\Route;

/**
 * Bagian FUEL FACILITY (user, 2026-12-02): Jadwal and Input Project hubs.
 * Every route is guarded in its controller by fuel_facility.* permissions and
 * the unit scope; the pages behind the hubs follow later.
 */
Route::middleware(['auth', 'verified'])
    ->prefix('fuel-facility')
    ->name('fuel-facility.')
    ->group(function (): void {
        Route::get('jadwal', [HubController::class, 'jadwal'])->name('jadwal.index');
        Route::get('input', [HubController::class, 'input'])->name('input.index');
    });
