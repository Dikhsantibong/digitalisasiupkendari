<?php

use App\Http\Controllers\UpKendari\DashboardController;
use App\Http\Controllers\UpKendari\FormulirController;
use App\Http\Controllers\UpKendari\JadwalController;
use App\Http\Controllers\UpKendari\KoordinatorController;
use App\Http\Controllers\UpKendari\KoordinatorLaporanController;
use App\Http\Controllers\UpKendari\LaporanController;
use App\Http\Controllers\UpKendari\ProjectController;
use App\Support\UpKendariFormulir;
use App\Support\UpKendariJadwal;
use App\Support\UpKendariProject;
use Illuminate\Support\Facades\Route;

/**
 * Menus of the unit UP Kendari (user, 2026-12-24): dashboard, Jadwal, Input
 * Project, Formulir and Laporan, and the menu Koordinator Project (2026-12-29).
 * Every route is guarded in its controller by the up_kendari.* permissions.
 */
Route::middleware(['auth', 'verified'])
    ->prefix('up-kendari')
    ->name('up-kendari.')
    ->group(function (): void {
        // The dashboard section as a page of its own, for the phone menu.
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::get('jadwal', [JadwalController::class, 'index'])->name('jadwal.index');

        Route::prefix('jadwal/{jadwal}')
            ->name('jadwal.sheet.')
            ->whereIn('jadwal', UpKendariJadwal::keys())
            ->group(function (): void {
                Route::get('/', [JadwalController::class, 'show'])->name('index');
                Route::post('/', [JadwalController::class, 'store'])->name('store');
                Route::get('pdf', [JadwalController::class, 'pdf'])->name('pdf');
            });

        Route::get('formulir', [FormulirController::class, 'index'])->name('formulir.index');

        Route::prefix('formulir/{formulir}')
            ->name('formulir.sheet.')
            // One where(): a second one on the group replaces the first.
            ->where(['formulir' => implode('|', UpKendariFormulir::keys()), 'record' => '[0-9]+'])
            ->group(function (): void {
                Route::get('/', [FormulirController::class, 'list'])->name('index');
                Route::get('baru', [FormulirController::class, 'create'])->name('create');
                Route::post('/', [FormulirController::class, 'store'])->name('store');
                Route::get('{record}', [FormulirController::class, 'edit'])->name('edit');
                Route::put('{record}', [FormulirController::class, 'update'])->name('update');
                Route::delete('{record}', [FormulirController::class, 'destroy'])->name('destroy');
                Route::get('{record}/pdf', [FormulirController::class, 'pdf'])->name('pdf');
            });

        Route::get('project', [ProjectController::class, 'index'])->name('project.index');
        Route::get('berkas/{path}', [ProjectController::class, 'file'])->where('path', '.*')->name('files');

        Route::prefix('project/{input}')
            ->name('project.input.')
            ->where(['input' => implode('|', UpKendariProject::keys()), 'record' => '[0-9]+'])
            ->group(function (): void {
                Route::get('/', [ProjectController::class, 'list'])->name('index');
                Route::get('baru', [ProjectController::class, 'create'])->name('create');
                Route::get('pdf', [ProjectController::class, 'pdf'])->name('pdf');
                Route::post('/', [ProjectController::class, 'store'])->name('store');
                Route::get('{record}', [ProjectController::class, 'edit'])->name('edit');
                Route::put('{record}', [ProjectController::class, 'update'])->name('update');
                Route::delete('{record}', [ProjectController::class, 'destroy'])->name('destroy');
            });

        Route::prefix('laporan')->name('laporan.')->group(function (): void {
            Route::get('/', [LaporanController::class, 'index'])->name('index');
            Route::get('dokumen', [LaporanController::class, 'edit'])->name('document.edit');
            Route::get('dokumen/pdf', [LaporanController::class, 'pdf'])->name('document.pdf');
            Route::post('dokumen', [LaporanController::class, 'store'])->name('document.store');
            Route::post('dokumen/muat-ulang', [LaporanController::class, 'regenerate'])->name('document.regenerate');
        });

        // Koordinator Project (user, 2026-12-29); its SLA is the page sla.combined.
        Route::prefix('koordinator')->name('koordinator.')->group(function (): void {
            Route::get('absensi', [KoordinatorController::class, 'absensi'])->name('absensi.index');
            Route::get('absensi/pdf', [KoordinatorController::class, 'absensiPdf'])->name('absensi.pdf');
            Route::get('absensi/harian', [KoordinatorController::class, 'absensiHarian'])->name('absensi.harian');
            Route::get('tenaga-kerja', [KoordinatorController::class, 'tenagaKerja'])->name('tenaga-kerja.index');
            Route::get('tenaga-kerja/pdf', [KoordinatorController::class, 'tenagaKerjaPdf'])->name('tenaga-kerja.pdf');
            Route::get('laporan', [KoordinatorLaporanController::class, 'index'])->name('laporan.index');
            Route::get('laporan/pdf', [KoordinatorLaporanController::class, 'pdf'])->name('laporan.pdf');
        });
    });
