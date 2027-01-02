<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AnnouncementBannerController;
use App\Http\Controllers\Admin\AttendanceLocationController;
use App\Http\Controllers\Admin\BroadcastController;
use App\Http\Controllers\Admin\CustomNotificationController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\EvidenceSettingsController;
use App\Http\Controllers\Admin\FeedbackController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\MachineController;
use App\Http\Controllers\Admin\MaintenanceModeController;
use App\Http\Controllers\Admin\MasterImportController;
use App\Http\Controllers\Admin\ReminderSettingsController;
use App\Http\Controllers\Admin\ReportSignerController;
use App\Http\Controllers\Admin\RewardController;
use App\Http\Controllers\Admin\RoleAssignmentController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\ServiceUnitController;
use App\Http\Controllers\Admin\UnitController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

/**
 * Administration area. Every route is additionally guarded by a policy check
 * inside its controller, so membership of this group is not on its own a grant.
 */
Route::middleware(['auth', 'verified'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::resource('service-units', ServiceUnitController::class)
            ->parameters(['service-units' => 'service_unit']);

        Route::patch('units/{unit}/akses', [UnitController::class, 'access'])->name('units.access');
        Route::resource('units', UnitController::class);

        Route::resource('machines', MachineController::class)->except(['show']);

        Route::get('employees/export/pdf', [EmployeeController::class, 'pdf'])->name('employees.pdf');
        Route::get('employees/export/data', [EmployeeController::class, 'exportData'])->name('employees.export-data');
        Route::get('employees/{employee}/sertifikat/{certificate}', [EmployeeController::class, 'certificate'])
            ->scopeBindings()->name('employees.certificate');
        Route::resource('employees', EmployeeController::class)->except(['show']);

        Route::get('users/export/pdf', [UserController::class, 'pdf'])->name('users.pdf');
        Route::get('users/export/data', [UserController::class, 'exportData'])->name('users.export-data');
        Route::resource('users', UserController::class);

        // Pindah Akun (Super Admin "masuk sebagai"): the rules live in App\Services\Impersonation.
        Route::get('pindah-akun/pengguna', [ImpersonationController::class, 'users'])
            ->middleware('throttle:60,1')->name('impersonation.users');
        Route::post('pindah-akun/{user}', [ImpersonationController::class, 'start'])
            ->middleware('throttle:10,1')->name('impersonation.start');

        Route::post('users/{user}/assignments', [RoleAssignmentController::class, 'store'])
            ->name('users.assignments.store');
        Route::delete('users/{user}/assignments/{assignment}', [RoleAssignmentController::class, 'destroy'])
            ->name('users.assignments.destroy');

        Route::resource('roles', RoleController::class)->except(['show']);

        Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');

        // Penanda tangan lintas unit (mis. TL Pemeliharaan PLTD Poasia juga memverifikasi PLTD Poasia Containerized).
        Route::get('penanda-tangan-laporan', [ReportSignerController::class, 'index'])->name('report-signers.index');
        Route::post('penanda-tangan-laporan', [ReportSignerController::class, 'store'])->name('report-signers.store');
        Route::delete('penanda-tangan-laporan/{delegation}', [ReportSignerController::class, 'destroy'])->name('report-signers.destroy');

        Route::get('lokasi-absensi', [AttendanceLocationController::class, 'index'])->name('attendance-locations.index');
        Route::put('lokasi-absensi/{unit}', [AttendanceLocationController::class, 'update'])->name('attendance-locations.update');

        // Setiap notifikasi bawaan: saklar, jam, saluran, narasi, penerima (panel di aplikasi, lonceng, notifikasi HP).
        Route::get('pengaturan-notifikasi', [ReminderSettingsController::class, 'index'])->name('reminder-settings.index');
        Route::put('pengaturan-notifikasi', [ReminderSettingsController::class, 'update'])->name('reminder-settings.update');
        // Notifikasi yang ditulis & dijadwalkan sendiri dari halaman yang sama.
        Route::prefix('pengaturan-notifikasi')->name('custom-notifications.')->group(function (): void {
            Route::post('penerima', [CustomNotificationController::class, 'recipients'])->middleware('throttle:60,1')->name('recipients');
            Route::post('contoh', [CustomNotificationController::class, 'sample'])->middleware('throttle:20,1')->name('sample');
            Route::post('buatan', [CustomNotificationController::class, 'store'])->name('store');
            Route::put('buatan/{notification}', [CustomNotificationController::class, 'update'])->name('update');
            Route::patch('buatan/{notification}/saklar', [CustomNotificationController::class, 'toggle'])->name('toggle');
            Route::delete('buatan/{notification}', [CustomNotificationController::class, 'destroy'])->name('destroy');
            Route::post('buatan/{notification}/kirim', [CustomNotificationController::class, 'send'])->middleware('throttle:10,1')->name('send');
        });

        // Foto eviden wajib / tidak wajib per isian (user, 2027-01-02).
        Route::get('pengaturan-eviden', [EvidenceSettingsController::class, 'index'])->name('evidence-settings.index');
        Route::put('pengaturan-eviden', [EvidenceSettingsController::class, 'update'])->name('evidence-settings.update');

        Route::get('import-master', [MasterImportController::class, 'index'])->name('master-import.index');
        Route::get('import-master/unit/{unit}', [MasterImportController::class, 'unitData'])->name('master-import.unit-data');
        Route::post('import-master/preview', [MasterImportController::class, 'preview'])->name('master-import.preview');
        Route::post('import-master/execute', [MasterImportController::class, 'execute'])->name('master-import.execute');

        Route::get('maintenance', [MaintenanceModeController::class, 'index'])->name('maintenance.index');
        Route::post('maintenance', [MaintenanceModeController::class, 'update'])->name('maintenance.update');

        Route::get('banner-pemberitahuan', [AnnouncementBannerController::class, 'index'])->name('announcements.index');
        Route::post('banner-pemberitahuan', [AnnouncementBannerController::class, 'store'])->name('announcements.store');
        Route::put('banner-pemberitahuan/{banner}', [AnnouncementBannerController::class, 'update'])->name('announcements.update');
        Route::patch('banner-pemberitahuan/{banner}/toggle', [AnnouncementBannerController::class, 'toggle'])->name('announcements.toggle');
        Route::delete('banner-pemberitahuan/{banner}', [AnnouncementBannerController::class, 'destroy'])->name('announcements.destroy');

        Route::prefix('feedback')->name('feedback.')->group(function (): void {
            Route::get('/', [FeedbackController::class, 'index'])->name('index');
            Route::post('{feedback}/balas', [FeedbackController::class, 'reply'])->name('reply');
            Route::patch('{feedback}', [FeedbackController::class, 'update'])->name('update');
            Route::delete('{feedback}', [FeedbackController::class, 'destroy'])->name('destroy');
        });

        // Reward & Ranking Pegawai (Super Admin): peringkat adil absensi, input, logsheet & kepatuhan.
        Route::prefix('reward')->name('reward.')->group(function (): void {
            Route::get('/', [RewardController::class, 'index'])->name('index');
            Route::get('pdf', [RewardController::class, 'pdf'])->name('pdf');
        });

        // Broadcast WhatsApp otomatis (Fonnte): template, tujuan grup, jadwal harian, riwayat & kirim manual.
        Route::prefix('broadcast-whatsapp')->name('broadcast.')->group(function (): void {
            Route::get('/', [BroadcastController::class, 'index'])->name('index');
            Route::get('status', [BroadcastController::class, 'status'])->name('status');
            Route::get('grup', [BroadcastController::class, 'groups'])->middleware('throttle:10,1')->name('groups');
            Route::post('pratinjau', [BroadcastController::class, 'preview'])->name('preview');
            Route::get('contoh-gambar', [BroadcastController::class, 'sampleImage'])->middleware('throttle:30,1')->name('sample-image');
            Route::post('template', [BroadcastController::class, 'storeTemplate'])->name('templates.store');
            Route::put('template/{template}', [BroadcastController::class, 'updateTemplate'])->name('templates.update');
            Route::delete('template/{template}', [BroadcastController::class, 'destroyTemplate'])->name('templates.destroy');
            Route::post('tujuan', [BroadcastController::class, 'storeTarget'])->name('targets.store');
            Route::put('tujuan/{target}', [BroadcastController::class, 'updateTarget'])->name('targets.update');
            Route::delete('tujuan/{target}', [BroadcastController::class, 'destroyTarget'])->name('targets.destroy');
            Route::post('jadwal', [BroadcastController::class, 'storeSchedule'])->name('schedules.store');
            Route::put('jadwal/{schedule}', [BroadcastController::class, 'updateSchedule'])->name('schedules.update');
            Route::delete('jadwal/{schedule}', [BroadcastController::class, 'destroySchedule'])->name('schedules.destroy');
            Route::post('jadwal/{schedule}/kirim-sekarang', [BroadcastController::class, 'runSchedule'])->middleware('throttle:6,1')->name('schedules.run');
            Route::get('riwayat/{log}/gambar', [BroadcastController::class, 'logImage'])->name('logs.image');
            Route::post('riwayat/{log}/kirim-ulang', [BroadcastController::class, 'retryLog'])->name('logs.retry');
            Route::post('riwayat/{log}/sudah-manual', [BroadcastController::class, 'markManualDone'])->name('logs.manual-done');
        });
    });

// Back to the Super Admin from a "masuk sebagai" session (any signed-in user holding one).
Route::post('pindah-akun/kembali', [ImpersonationController::class, 'stop'])
    ->middleware(['auth', 'throttle:30,1'])->name('impersonation.stop');
