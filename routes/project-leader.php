<?php

use App\Http\Controllers\ProjectLeader\DocumentController;
use App\Http\Controllers\ProjectLeader\InputController;
use App\Http\Controllers\ProjectLeader\WorkforceController;
use App\Http\Middleware\EnsureReportPeriodIsOpen;
use App\Support\ProjectLeaderSheets;
use Illuminate\Support\Facades\Route;

/**
 * Input and reports of the Project Leader (user, 2026-12-24). Every route is
 * guarded in its controller by the project_leader.* permissions; a signer may
 * also read the report. The reports are opened from Laporan & SLA.
 */
Route::middleware(['auth', 'verified'])
    ->prefix('project-leader')
    ->name('project-leader.')
    ->group(function (): void {
        Route::get('input', [InputController::class, 'index'])->name('input.index');

        Route::get('input/tenaga-kerja', [WorkforceController::class, 'edit'])->name('tenaga-kerja.edit');
        Route::put('input/tenaga-kerja', [WorkforceController::class, 'update'])->name('tenaga-kerja.update');
        Route::get('input/tenaga-kerja/pdf', [InputController::class, 'pdf'])->defaults('sheet', 'tenaga-kerja')->name('tenaga-kerja.pdf');

        Route::prefix('input/{sheet}')
            ->name('input.sheet.')
            ->whereIn('sheet', ProjectLeaderSheets::keys())
            ->group(function (): void {
                Route::get('/', [InputController::class, 'show'])->name('show');
                Route::post('/', [InputController::class, 'store'])->name('store');
                Route::get('pdf', [InputController::class, 'pdf'])->name('pdf');
            });

        Route::prefix('laporan/{laporan}')
            ->name('laporan.')
            ->whereIn('laporan', ['koordinator-project', 'integritas'])
            ->middleware(EnsureReportPeriodIsOpen::class)
            ->group(function (): void {
                Route::get('/', [DocumentController::class, 'edit'])->name('edit');
                Route::get('pdf', [DocumentController::class, 'pdf'])->name('pdf');
                Route::post('/', [DocumentController::class, 'store'])->name('store');
                Route::post('muat-ulang', [DocumentController::class, 'regenerate'])->name('regenerate');
            });
    });
