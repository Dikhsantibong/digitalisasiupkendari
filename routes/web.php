<?php

use App\Enums\ReportModule;
use App\Http\Controllers\AnnouncementBannerViewController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentAuditVerificationController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\LaporanHubController;
use App\Http\Controllers\LaporanUlController;
use App\Http\Controllers\ModuleResumeController;
use App\Http\Controllers\Monitoring\MonitoringController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\PublicMediaController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\Reports\ReportAttachmentController;
use App\Http\Controllers\Reports\ReportPdfFileController;
use App\Http\Controllers\ReportWorkflowController;
use App\Http\Controllers\RiwayatController;
use App\Http\Controllers\SignatureVerificationController;
use App\Http\Controllers\SlaController;
use App\Http\Controllers\WhatsappWebhookController;
use App\Http\Middleware\EnsureReportPeriodIsOpen;
use App\Services\Reports\ModuleResume;
use App\Services\Reports\SlaCatalog;
use App\Services\Reports\UlReport;
use Illuminate\Support\Facades\Route;

// No landing page: guests go straight to the login page, signed-in users to their dashboard.
// What a tab shows while its PDF is still being saved / made (see ShowPdfWaitingPage).
Route::view('menyiapkan-dokumen', 'reports.pdf-loading', ['url' => null, 'sentCookie' => null])->name('pdf.loading');

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

// Public QR barcode signature verification (no authentication needed when scanned on paper/PDF).
Route::get('verifikasi-ttd/qr/{ref}/{token}.png', [SignatureVerificationController::class, 'qr'])
    ->where('ref', '(?:w|ms|mt|ff|jc[kpt]|ls[kt]|lsm[0-9]+d|ba[mt][a-z]+u[0-9]+p|fm[a-z]{3}|dm|ik[hp])?[0-9]+')
    ->where('token', '[a-f0-9]+')
    ->name('signature.qr');

Route::get('verifikasi-ttd/{ref}/{token}', [SignatureVerificationController::class, 'show'])
    ->where('ref', '(?:w|ms|mt|ff|jc[kpt]|ls[kt]|lsm[0-9]+d|ba[mt][a-z]+u[0-9]+p|fm[a-z]{3}|dm|ik[hp])?[0-9]+')
    ->where('token', '[a-f0-9]+')
    ->name('signature.verify');

// Public document audit & source-data QR verification (corner barcode on all generated report PDFs).
Route::get('verifikasi-dokumen/{code}/{token}', [DocumentAuditVerificationController::class, 'show'])
    ->where('code', '[A-Z0-9-]+')
    ->where('token', '[a-f0-9]+')
    ->name('document.audit.verify');

// Bot WhatsApp: Fonnte posts the chats of the broadcast number here; no session, the secret in the address is the key.
Route::post('webhook/whatsapp/{secret}', WhatsappWebhookController::class)
    ->withoutMiddleware('web')
    ->middleware('throttle:300,1')
    ->name('whatsapp.webhook');

// Lightweight session heartbeat check (returns 200 when active, 401 JSON when expired).
Route::middleware(['auth'])->get('session/check', fn () => response()->json(['authenticated' => true]))->name('session.check');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('banner-pemberitahuan/{banner}/gambar', [AnnouncementBannerViewController::class, 'image'])
        ->name('announcements.image');
    Route::post('banner-pemberitahuan/tutup', [AnnouncementBannerViewController::class, 'dismiss'])
        ->name('announcements.dismiss');
    Route::get('media/public/{path}', PublicMediaController::class)
        ->where('path', '.*')
        ->name('media.public');

    // Portal Pemantauan (kantor induk UP Kendari & Manager UL): lihat input, status & laporan final.
    Route::prefix('pantau')->name('portal.')->group(function (): void {
        Route::get('/', [PortalController::class, 'index'])->name('index');
        Route::get('ringkasan', [PortalController::class, 'overview'])->name('overview');
        Route::get('laporan', [PortalController::class, 'laporan'])->middleware(EnsureReportPeriodIsOpen::class)->name('laporan');
        Route::get('data-input', [PortalController::class, 'input'])->name('input');
    });

    // Monitoring (Super Admin, Project Leader, Koordinator & TL bidang): kelengkapan input, kehadiran/tukar shift, patrol check, FLM, abnormal & verifikasi laporan.
    Route::prefix('monitoring')->name('monitoring.')->group(function (): void {
        Route::get('/', [MonitoringController::class, 'index'])->name('index');
        Route::get('kepatuhan', [MonitoringController::class, 'kepatuhan'])->name('kepatuhan');
        Route::get('kepatuhan/pdf', [MonitoringController::class, 'kepatuhanPdf'])->name('kepatuhan.pdf');
        Route::get('kehadiran', [MonitoringController::class, 'kehadiran'])->name('kehadiran');
        Route::get('logsheet', [MonitoringController::class, 'logsheet'])->name('logsheet');
        Route::get('patrol-check', [MonitoringController::class, 'patrolCheck'])->name('patrol-check');
        Route::get('flm', [MonitoringController::class, 'flm'])->name('flm');
        Route::get('abnormal', [MonitoringController::class, 'abnormal'])->name('abnormal');
        Route::get('kelengkapan-input', [MonitoringController::class, 'input'])->name('input');
        Route::get('verifikasi-laporan', [MonitoringController::class, 'laporan'])->name('laporan');
    });

    // Notifikasi milik akun yang login (lonceng, halaman Notifikasi, preferensi, push ke perangkat).
    Route::prefix('notifikasi')->name('notifications.')->group(function (): void {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::get('feed', [NotificationController::class, 'feed'])->name('feed');
        Route::post('baca-semua', [NotificationController::class, 'markAllRead'])->name('read-all');
        Route::patch('pengaturan', [NotificationController::class, 'updateSettings'])->name('settings.update');
        Route::post('uji', [NotificationController::class, 'test'])->middleware('throttle:6,1')->name('test');
        Route::post('push', [PushSubscriptionController::class, 'store'])->name('push.store');
        Route::delete('push', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');
        Route::get('{notification}', [NotificationController::class, 'open'])->whereUuid('notification')->name('open');
        Route::post('{notification}/baca', [NotificationController::class, 'markRead'])->whereUuid('notification')->name('read');
    });

    // Persetujuan: laporan di giliran akun (Koordinator / TL / Manager UL), pengajuan operator, laporan "Mengetahui".
    Route::get('persetujuan', [ApprovalController::class, 'index'])->name('approvals.index');

    // Riwayat: input & perubahan yang disimpan akun ini sendiri (tab footer di HP).
    Route::get('riwayat', RiwayatController::class)->name('riwayat.index');

    // Feedback & Tanggapan (Operator, Harmes, Harlist, dan seluruh Koordinator → dikelola Super Admin).
    Route::prefix('feedback')->name('feedback.')->group(function (): void {
        Route::get('/', [FeedbackController::class, 'index'])->name('index');
        Route::post('/', [FeedbackController::class, 'store'])->name('store');
        Route::post('{feedback}/balas', [FeedbackController::class, 'reply'])->name('reply');
        Route::get('{feedback}/balas/{reply}/lampiran', [FeedbackController::class, 'replyAttachment'])->name('reply.attachment');
        Route::get('{feedback}/lampiran', [FeedbackController::class, 'attachment'])->name('attachment');
        Route::delete('{feedback}', [FeedbackController::class, 'destroy'])->name('destroy');
    });

    // Resume Bulanan per modul (pratinjau, PDF; Excel diunduh dari pratinjau), dibuka dari menu Laporan tiap modul.
    Route::prefix('laporan/resume/{module}')
        ->name('laporan.resume.')
        ->whereIn('module', array_keys(ModuleResume::MODULES))
        ->group(function (): void {
            Route::get('/', [ModuleResumeController::class, 'show'])->name('show');
            Route::get('pdf', [ModuleResumeController::class, 'pdf'])->name('pdf');
        });

    // Satu menu Laporan (Project Leader): seluruh laporan per modul untuk satu unit & bulan.
    Route::get('laporan', [LaporanHubController::class, 'index'])->middleware(EnsureReportPeriodIsOpen::class)->name('laporan.hub');

    // Laporan UL (Admin UL & Super Admin): Pengusahaan Pembangkit, Logistik, K3L dari seluruh unit di bawah UL + PPT bulanan — PRD.md §8.13.
    Route::prefix('laporan-ul')->name('laporan-ul.')->middleware(EnsureReportPeriodIsOpen::class)->group(function (): void {
        Route::get('/', [LaporanUlController::class, 'index'])->name('index');
        Route::get('ppt-data', [LaporanUlController::class, 'pptData'])->name('ppt-data');
        Route::prefix('{kind}')->whereIn('kind', array_keys(UlReport::KINDS))->group(function (): void {
            // Dokumen (Teks / Excel / Pratinjau PDF), seperti Laporan Project.
            Route::get('/', [LaporanUlController::class, 'show'])->name('show');
            Route::get('pdf', [LaporanUlController::class, 'pdf'])->name('pdf');
            Route::post('dokumen', [LaporanUlController::class, 'store'])->name('store');
            Route::post('dokumen/muat-ulang', [LaporanUlController::class, 'regenerate'])->name('regenerate');
            // Persetujuan berjenjang: Admin UL ajukan → TL per bidang setujui → Manager UL sahkan.
            Route::post('ajukan', [LaporanUlController::class, 'submit'])->name('workflow.submit');
            Route::post('setujui', [LaporanUlController::class, 'approve'])->name('workflow.approve');
            Route::post('sahkan', [LaporanUlController::class, 'ratify'])->name('workflow.ratify');
            Route::post('tolak', [LaporanUlController::class, 'reject'])->name('workflow.reject');
        });
    });

    // SLA bulanan per divisi (dihitung dari inputan), PDF; Excel diunduh dari halaman — PRD.md §8.12.
    // Laporan SLA gabungan (sampul + seluruh divisi + rekapitulasi dalam 1 file).
    Route::get('sla/gabungan', [SlaController::class, 'combinedIndex'])->name('sla.combined.index');
    Route::get('sla/gabungan/pdf', [SlaController::class, 'combinedPdf'])->name('sla.combined.pdf');
    Route::get('sla/gabungan/data', [SlaController::class, 'combinedData'])->name('sla.combined.data');
    // The SLA (per divisi & gabungan) as an editable document: Simpan & Muat Ulang dari Data (user, 2026-11-19).
    Route::post('sla/dokumen', [SlaController::class, 'storeDocument'])->name('sla.document.store');
    Route::post('sla/dokumen/muat-ulang', [SlaController::class, 'regenerateDocument'])->name('sla.document.regenerate');
    Route::prefix('sla/{divisi}')
        ->name('sla.')
        ->whereIn('divisi', array_keys(SlaCatalog::DIVISI))
        ->group(function (): void {
            Route::get('/', [SlaController::class, 'show'])->name('show');
            Route::get('pdf', [SlaController::class, 'pdf'])->name('pdf');
        });

    // Workflow Laporan Project (disusun Koordinator → disetujui Project Leader → diketahui TL → diketahui Manager UL → final),
    // authorised inside ReportWorkflowService.
    Route::prefix('laporan-workflow/{module}')
        ->name('report-workflow.')
        ->whereIn('module', array_column(ReportModule::cases(), 'value'))
        ->group(function (): void {
            Route::post('ajukan', [ReportWorkflowController::class, 'submit'])->name('submit');
            Route::post('verifikasi', [ReportWorkflowController::class, 'verify'])->name('verify');
            Route::post('setujui', [ReportWorkflowController::class, 'approve'])->name('approve');
            Route::post('sahkan', [ReportWorkflowController::class, 'ratify'])->name('ratify');
            Route::post('tolak', [ReportWorkflowController::class, 'reject'])->name('reject');
        });

    // Status & finished file of a report PDF rendered in the background (signed per account, see BackgroundReportPdf).
    Route::prefix('laporan-pdf/{folder}/{key}')
        ->name('report-pdf.')
        ->where(['folder' => '[A-Za-z0-9_-]+', 'key' => '[a-f0-9]{40}'])
        ->group(function (): void {
            Route::get('status', [ReportPdfFileController::class, 'status'])->name('status');
            Route::get('berkas/{filename}', [ReportPdfFileController::class, 'show'])->name('show');
        });

    // Supporting attachments (PDF / image) per report module + unit/UL + period, auto-merged into PDF export.
    Route::prefix('report-attachments')
        ->name('report-attachments.')
        ->group(function (): void {
            Route::get('/', [ReportAttachmentController::class, 'index'])->name('index');
            Route::post('/', [ReportAttachmentController::class, 'store'])->name('store');
            Route::post('reorder', [ReportAttachmentController::class, 'reorder'])->name('reorder');
            Route::get('{reportAttachment}/file', [ReportAttachmentController::class, 'file'])->name('file');
            Route::delete('{reportAttachment}', [ReportAttachmentController::class, 'destroy'])->name('destroy');
        });
});

require __DIR__.'/admin.php';
require __DIR__.'/operator.php';
require __DIR__.'/operasi.php';
require __DIR__.'/har.php';
require __DIR__.'/k3.php';
require __DIR__.'/logistik.php';
require __DIR__.'/pdm.php';
require __DIR__.'/fuel-facility.php';
require __DIR__.'/up-kendari.php';
require __DIR__.'/project-leader.php';
require __DIR__.'/keuangan.php';
require __DIR__.'/settings.php';
