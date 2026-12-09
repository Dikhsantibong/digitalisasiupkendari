<?php

use App\Http\Controllers\FuelFacility\AnalisaAirPendinginController;
use App\Http\Controllers\FuelFacility\HubController;
use App\Http\Controllers\FuelFacility\PenerimaanBbmController;
use Illuminate\Support\Facades\Route;

/**
 * Bagian FUEL FACILITY (user, 2026-12-02): Input Project hub.
 * Every route is guarded in its controller by fuel_facility.* permissions and
 * the unit scope; the pages behind the hub follow later.
 */
Route::middleware(['auth', 'verified'])
    ->prefix('fuel-facility')
    ->name('fuel-facility.')
    ->group(function (): void {
        Route::get('input', [HubController::class, 'input'])->name('input.index');

        Route::prefix('input/penerimaan-bbm')
            ->name('input.penerimaan-bbm.')
            ->group(function (): void {
                Route::get('/', [PenerimaanBbmController::class, 'index'])->name('index');
                Route::post('/', [PenerimaanBbmController::class, 'store'])->name('store');
                Route::get('rekap/pdf', [PenerimaanBbmController::class, 'rekapPdf'])->name('rekap-pdf');
                Route::put('{penerimaanBbm}', [PenerimaanBbmController::class, 'update'])->name('update');
                Route::delete('{penerimaanBbm}', [PenerimaanBbmController::class, 'destroy'])->name('destroy');
                Route::get('{penerimaanBbm}/pdf', [PenerimaanBbmController::class, 'pdf'])->name('pdf');
            });

        // Form Analisa Air Pendingin — Make Up / Raw Water (user, 2026-12-09).
        Route::prefix('input/analisa-air-pendingin')
            ->name('input.analisa-air-pendingin.')
            ->group(function (): void {
                Route::get('/', [AnalisaAirPendinginController::class, 'index'])->name('index');
                Route::post('/', [AnalisaAirPendinginController::class, 'store'])->name('store');
                Route::get('pdf', [AnalisaAirPendinginController::class, 'pdf'])->name('pdf');
            });
    });
