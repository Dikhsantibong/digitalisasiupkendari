<?php

use App\Http\Controllers\Operator\AbsensiController;
use App\Http\Controllers\Operator\LemburController;
use App\Http\Controllers\Operator\LogsheetController;
use App\Http\Controllers\Operator\LogsheetCorrectionController;
use App\Http\Controllers\Operator\LogsheetReviewController;
use App\Http\Controllers\Operator\LogsheetTemplateController;
use App\Http\Controllers\Operator\MutasiController;
use App\Http\Controllers\Operator\OpnameController;
use App\Http\Controllers\Operator\PengajuanController;
use App\Http\Controllers\Operator\PresensiController;
use App\Http\Controllers\Operator\ResumeController;
use App\Http\Controllers\Operator\StartStopController;
use App\Services\Operasi\LogsheetAggregator;
use Illuminate\Support\Facades\Route;

/**
 * Modul OPERATOR — layer input lapangan oleh operator (logsheet harian &
 * jadwal/absensi shift). Modul tersendiri, terpisah dari OPERASI. Setiap route
 * dijaga di controller-nya dengan permission (operator.*) + cek scope unit.
 *
 * OPERASI dapat menarik data dari modul ini nanti (lihat
 * {@see LogsheetAggregator}) — hook disiapkan, belum aktif.
 */
Route::middleware(['auth', 'verified'])
    ->prefix('operator')
    ->name('operator.')
    ->group(function (): void {
        Route::get('logsheet', [LogsheetController::class, 'index'])->name('logsheet.index');
        Route::post('logsheet', [LogsheetController::class, 'store'])->name('logsheet.store');
        Route::post('logsheet/lembar', [LogsheetController::class, 'storeSheet'])->name('logsheet.sheet');
        // Status mesin (OPS / RSH / FO / MO / PO / MB) per machine per day, every lembar (user, 2026-12-02).
        Route::post('logsheet/status-mesin', [LogsheetController::class, 'status'])->name('logsheet.status');
        // Langkah 1: every machine's status confirmed and sent at once (user, 2026-12-22).
        Route::post('logsheet/status-mesin/semua', [LogsheetController::class, 'statuses'])->name('logsheet.statuses');
        // Daily review: Koordinator Operasi, then TL Operasi (user, 2026-12-11).
        Route::post('logsheet/review', [LogsheetReviewController::class, 'store'])->name('logsheet.review');
        // Mode koreksi for every unit at once, Super Admin only.
        Route::put('logsheet/mode-koreksi', [LogsheetCorrectionController::class, 'update'])->name('logsheet.correction');
        Route::get('logsheet/pdf', [LogsheetController::class, 'pdf'])->name('logsheet.pdf');
        Route::get('logsheet/export-data', [LogsheetController::class, 'exportData'])->name('logsheet.export-data');
        // Template Form Mesin: logsheet (& patrol check) per jenis mesin — Super Admin edits, Master Operasi reads.
        Route::get('template-logsheet', [LogsheetTemplateController::class, 'index'])->name('logsheet-template.index');
        Route::post('template-logsheet', [LogsheetTemplateController::class, 'store'])->name('logsheet-template.store');
        Route::put('template-logsheet/{template}', [LogsheetTemplateController::class, 'update'])->whereNumber('template')->name('logsheet-template.update');
        Route::delete('template-logsheet/{template}', [LogsheetTemplateController::class, 'destroy'])->whereNumber('template')->name('logsheet-template.destroy');

        // Start Stop Engine: start, CBG on/off and stop of each run per mesin; gangguan stops feed Jumlah Kali Gangguan.
        Route::get('start-stop', [StartStopController::class, 'index'])->name('start-stop.index');
        Route::post('start-stop', [StartStopController::class, 'sync'])->name('start-stop.sync');
        Route::get('start-stop/pdf', [StartStopController::class, 'pdf'])->name('start-stop.pdf');

        // Opname BBM, Opname Pelumas and Opname kWh: one daily sheet each per unit.
        foreach (['bbm', 'pelumas', 'kwh'] as $opname) {
            Route::get("opname-{$opname}", [OpnameController::class, 'index'])->defaults('jenis', $opname)->name("opname-{$opname}.index");
            Route::post("opname-{$opname}", [OpnameController::class, 'store'])->defaults('jenis', $opname)->name("opname-{$opname}.store");
            Route::get("opname-{$opname}/pdf", [OpnameController::class, 'pdf'])->defaults('jenis', $opname)->name("opname-{$opname}.pdf");
        }

        Route::get('absensi', [AbsensiController::class, 'index'])->name('absensi.index');
        Route::post('absensi', [AbsensiController::class, 'store'])->name('absensi.store');
        Route::post('absensi/generate', [AbsensiController::class, 'generate'])->name('absensi.generate');
        Route::post('absensi/reset', [AbsensiController::class, 'reset'])->name('absensi.reset');
        Route::post('absensi/presence', [AbsensiController::class, 'updatePresence'])->name('absensi.presence');
        Route::post('absensi/presence/batch', [AbsensiController::class, 'updatePresenceBatch'])->name('absensi.presence-batch');
        Route::get('absensi/pdf', [AbsensiController::class, 'pdf'])->name('absensi.pdf');

        Route::get('mutasi', [MutasiController::class, 'index'])->name('mutasi.index');
        Route::post('mutasi', [MutasiController::class, 'store'])->name('mutasi.store');
        Route::post('mutasi/{mutasi}/terima', [MutasiController::class, 'terima'])->name('mutasi.terima');
        Route::get('mutasi/{mutasi}/preview', [MutasiController::class, 'preview'])->name('mutasi.preview');
        Route::get('mutasi/{mutasi}/pdf', [MutasiController::class, 'pdf'])->name('mutasi.pdf');

        Route::get('presensi', [PresensiController::class, 'index'])->name('presensi.index');
        Route::post('presensi/masuk', [PresensiController::class, 'checkIn'])->name('presensi.check-in');
        Route::post('presensi/pulang', [PresensiController::class, 'checkOut'])->name('presensi.check-out');

        // Pengajuan Absensi: izin, sakit, cuti & tukar shift (pengganti → persetujuan → Jadwal Shift).
        Route::get('pengajuan', [PengajuanController::class, 'index'])->name('pengajuan.index');
        Route::post('pengajuan', [PengajuanController::class, 'store'])->name('pengajuan.store');
        Route::post('pengajuan/{attendanceRequest}/jawab', [PengajuanController::class, 'respond'])->name('pengajuan.respond');
        Route::post('pengajuan/{attendanceRequest}/setujui', [PengajuanController::class, 'approve'])->name('pengajuan.approve');
        Route::post('pengajuan/{attendanceRequest}/tolak', [PengajuanController::class, 'reject'])->name('pengajuan.reject');
        Route::post('pengajuan/{attendanceRequest}/batal', [PengajuanController::class, 'cancel'])->name('pengajuan.cancel');
        Route::get('pengajuan/{attendanceRequest}/lampiran', [PengajuanController::class, 'attachment'])->name('pengajuan.attachment');

        // Form lembur (SPKL) on the same page: Koordinator → hasil pekerjaan → Team Leader → Manager UL.
        Route::post('pengajuan/lembur', [LemburController::class, 'store'])->name('lembur.store');
        Route::post('pengajuan/lembur/{overtimeOrder}/hasil', [LemburController::class, 'result'])->name('lembur.result');
        Route::post('pengajuan/lembur/{overtimeOrder}/setujui', [LemburController::class, 'approve'])->name('lembur.approve');
        Route::post('pengajuan/lembur/{overtimeOrder}/tolak', [LemburController::class, 'reject'])->name('lembur.reject');
        Route::post('pengajuan/lembur/{overtimeOrder}/batal', [LemburController::class, 'cancel'])->name('lembur.cancel');
        Route::get('pengajuan/lembur/{overtimeOrder}/pdf', [LemburController::class, 'pdf'])->name('lembur.pdf');

        // Resume Statistik: realisasi shift harian & pekerjaan per operator.
        Route::get('resume', [ResumeController::class, 'index'])->name('resume.index');
        // Resume per pegawai sebagai PDF (kepatuhan input jadwal, logsheet & status mesin).
        Route::get('resume/pdf', [ResumeController::class, 'pdf'])->name('resume.pdf');
        // Monitoring User: koreksi jam datang & jam pulang, khusus Super Admin (user, 2026-12-24).
        Route::put('resume/jam-kerja', [ResumeController::class, 'updateHours'])->name('resume.hours');
    });
