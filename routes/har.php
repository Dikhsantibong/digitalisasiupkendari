<?php

use App\Http\Controllers\Har\AbnormalGangguanController;
use App\Http\Controllers\Har\AttachmentController;
use App\Http\Controllers\Har\DailyMeetingController;
use App\Http\Controllers\Har\DocumentController;
use App\Http\Controllers\Har\FlmOperasiController;
use App\Http\Controllers\Har\FormulirController;
use App\Http\Controllers\Har\InputAplikasiController;
use App\Http\Controllers\Har\InputHubController;
use App\Http\Controllers\Har\InputLogistikController;
use App\Http\Controllers\Har\InspeksiP0P5Controller;
use App\Http\Controllers\Har\InstruksiKerjaController;
use App\Http\Controllers\Har\JadwalController;
use App\Http\Controllers\Har\JadwalHarianController;
use App\Http\Controllers\Har\JadwalInventarisController;
use App\Http\Controllers\Har\JadwalMeetingPemeliharaanController;
use App\Http\Controllers\Har\JadwalP0P5Controller;
use App\Http\Controllers\Har\JadwalPatrolCheckController;
use App\Http\Controllers\Har\JadwalPembuatanIkController;
use App\Http\Controllers\Har\JadwalPiketOnCallController;
use App\Http\Controllers\Har\JadwalProgram5s5rController;
use App\Http\Controllers\Har\LaporanController;
use App\Http\Controllers\Har\LaporanGangguanController;
use App\Http\Controllers\Har\LaporanKegiatanController;
use App\Http\Controllers\Har\LaporanPengusahaanController;
use App\Http\Controllers\Har\LembarController;
use App\Http\Controllers\Har\LogbookMutasiController;
use App\Http\Controllers\Har\MasterController;
use App\Http\Controllers\Har\MaterialPeralatanController;
use App\Http\Controllers\Har\MeetingAttendanceController;
use App\Http\Controllers\Har\PatrolCheckParameterController;
use App\Http\Controllers\Har\PatrolCheckTemplateController;
use App\Http\Controllers\Har\Program5s5rController;
use App\Http\Controllers\Har\ScheduleController;
use App\Http\Controllers\Har\ServiceRequestController;
use App\Http\Controllers\Har\TabelController;
use App\Http\Controllers\Har\WorkOrderController;
use App\Http\Controllers\Pdm\FormulirHubController;
use App\Http\Controllers\PengusahaanController;
use App\Http\Middleware\EnsureReportPeriodIsOpen;
use App\Support\HarLembar\HarLembars;
use App\Support\HarTabel\HarTabels;
use Illuminate\Support\Facades\Route;

/**
 * Modul PEMELIHARAAN (HAR). Every route is additionally guarded inside its
 * controller by a permission check (har.*) and, where relevant, a unit-scope
 * check, so membership of this group is not on its own a grant.
 */
Route::middleware(['auth', 'verified'])
    ->prefix('har')
    ->name('har.')
    ->group(function (): void {
        // FLM dari Operator: the operators' Monitoring FLM findings, closed by Pemeliharaan (user, 2026-11-24).
        Route::get('flm-operasi', [FlmOperasiController::class, 'index'])->name('flm-operasi.index');
        Route::get('flm-operasi/pdf', [FlmOperasiController::class, 'pdf'])->name('flm-operasi.pdf');
        Route::post('flm-operasi/{flm}/close', [FlmOperasiController::class, 'close'])->whereNumber('flm')->name('flm-operasi.close');
        Route::get('jadwal', [JadwalController::class, 'index'])->name('jadwal.index');
        Route::get('jadwal/harian', [JadwalHarianController::class, 'index'])->name('jadwal.harian.index');
        Route::post('jadwal/harian', [JadwalHarianController::class, 'store'])->name('jadwal.harian.store');
        Route::get('jadwal/harian/pdf', [JadwalHarianController::class, 'pdf'])->name('jadwal.harian.pdf');
        Route::get('jadwal/p0-p5', [JadwalP0P5Controller::class, 'index'])->name('jadwal.p0-p5.index');
        Route::post('jadwal/p0-p5', [JadwalP0P5Controller::class, 'store'])->name('jadwal.p0-p5.store');
        Route::get('jadwal/p0-p5/pdf', [JadwalP0P5Controller::class, 'pdf'])->name('jadwal.p0-p5.pdf');
        // Jadwal Pengukuran Kualitas Air & Monitoring Pelumas = the air / pelumas sheets of Rencana & Realisasi (user, 2026-12-10).
        Route::get('jadwal/pengukuran-air', [ScheduleController::class, 'jadwal'])->defaults('scope', 'air')->name('jadwal.pengukuran-air.index');
        Route::post('jadwal/pengukuran-air', [ScheduleController::class, 'storeJadwal'])->defaults('scope', 'air')->name('jadwal.pengukuran-air.store');
        Route::get('jadwal/monitoring-pelumas', [ScheduleController::class, 'jadwal'])->defaults('scope', 'pelumas')->name('jadwal.monitoring-pelumas.index');
        Route::post('jadwal/monitoring-pelumas', [ScheduleController::class, 'storeJadwal'])->defaults('scope', 'pelumas')->name('jadwal.monitoring-pelumas.store');
        Route::get('jadwal/piket-on-call', [JadwalPiketOnCallController::class, 'index'])->name('jadwal.piket-on-call.index');
        Route::post('jadwal/piket-on-call', [JadwalPiketOnCallController::class, 'store'])->name('jadwal.piket-on-call.store');
        Route::get('jadwal/piket-on-call/pdf', [JadwalPiketOnCallController::class, 'pdf'])->name('jadwal.piket-on-call.pdf');
        Route::get('jadwal/patrol-check', [JadwalPatrolCheckController::class, 'index'])->name('jadwal.patrol-check.index');
        Route::post('jadwal/patrol-check', [JadwalPatrolCheckController::class, 'store'])->name('jadwal.patrol-check.store');
        Route::post('jadwal/patrol-check/auto-fill', [JadwalPatrolCheckController::class, 'autoFill'])->name('jadwal.patrol-check.auto-fill');
        Route::get('jadwal/patrol-check/pdf', [JadwalPatrolCheckController::class, 'pdf'])->name('jadwal.patrol-check.pdf');
        // Jadwal Inventarisasi Tools & Material per Harmes / Harlist (user, 2026-12-10); the old weekly lembar stays at jadwal/lembar/inventarisasi-tools.
        Route::get('jadwal/inventaris-tools-material', [JadwalInventarisController::class, 'index'])->name('jadwal.inventaris.index');
        Route::post('jadwal/inventaris-tools-material', [JadwalInventarisController::class, 'store'])->name('jadwal.inventaris.store');
        Route::post('jadwal/inventaris-tools-material/auto-fill', [JadwalInventarisController::class, 'autoFill'])->name('jadwal.inventaris.auto-fill');
        Route::get('jadwal/inventaris-tools-material/pdf', [JadwalInventarisController::class, 'pdf'])->name('jadwal.inventaris.pdf');
        Route::get('jadwal/meeting-pemeliharaan', [JadwalMeetingPemeliharaanController::class, 'index'])->name('jadwal.meeting-pemeliharaan.index');
        Route::post('jadwal/meeting-pemeliharaan', [JadwalMeetingPemeliharaanController::class, 'store'])->name('jadwal.meeting-pemeliharaan.store');
        Route::get('jadwal/meeting-pemeliharaan/pdf', [JadwalMeetingPemeliharaanController::class, 'pdf'])->name('jadwal.meeting-pemeliharaan.pdf');
        Route::get('jadwal/program-5s-5r', [JadwalProgram5s5rController::class, 'index'])->name('jadwal.program-5s-5r.index');
        Route::post('jadwal/program-5s-5r', [JadwalProgram5s5rController::class, 'store'])->name('jadwal.program-5s-5r.store');
        Route::get('jadwal/program-5s-5r/pdf', [JadwalProgram5s5rController::class, 'pdf'])->name('jadwal.program-5s-5r.pdf');
        Route::get('jadwal/pembuatan-ik', [JadwalPembuatanIkController::class, 'index'])->name('jadwal.pembuatan-ik.index');
        Route::post('jadwal/pembuatan-ik', [JadwalPembuatanIkController::class, 'store'])->name('jadwal.pembuatan-ik.store');
        Route::get('jadwal/pembuatan-ik/pdf', [JadwalPembuatanIkController::class, 'pdf'])->name('jadwal.pembuatan-ik.pdf');
        Route::get('jadwal/lembar/{lembar}', [LembarController::class, 'index'])->name('jadwal.lembar.index')->whereIn('lembar', HarLembars::keysFor('jadwal'));
        Route::post('jadwal/lembar/{lembar}', [LembarController::class, 'store'])->name('jadwal.lembar.store')->whereIn('lembar', HarLembars::keysFor('jadwal'));
        Route::get('jadwal/lembar/{lembar}/pdf', [LembarController::class, 'pdf'])->name('jadwal.lembar.pdf')->whereIn('lembar', HarLembars::keysFor('jadwal'));
        Route::get('input', [InputHubController::class, 'index'])->name('input.index');
        Route::get('formulir', [FormulirController::class, 'index'])->name('formulir.index');
        Route::get('formulir/daily-meeting', [DailyMeetingController::class, 'index'])->name('formulir.daily-meeting.index');
        Route::post('formulir/daily-meeting', [DailyMeetingController::class, 'store'])->name('formulir.daily-meeting.store');
        Route::delete('formulir/daily-meeting/{dailyMeeting}', [DailyMeetingController::class, 'destroy'])->name('formulir.daily-meeting.destroy');
        Route::get('formulir/daily-meeting/{dailyMeeting}/pdf', [DailyMeetingController::class, 'pdf'])->name('formulir.daily-meeting.pdf');
        Route::get('formulir/daily-meeting-pdf', [DailyMeetingController::class, 'pdfMonth'])->name('formulir.daily-meeting.pdf-bulan');
        Route::post('formulir/daily-meeting/{dailyMeeting}/absensi', [DailyMeetingController::class, 'toggleAbsensi'])->name('formulir.daily-meeting.absensi');
        Route::post('formulir/daily-meeting/{dailyMeeting}/peserta', [DailyMeetingController::class, 'storePeserta'])->name('formulir.daily-meeting.peserta.store');
        Route::delete('formulir/daily-meeting/{dailyMeeting}/peserta/{uid}', [DailyMeetingController::class, 'destroyPeserta'])->name('formulir.daily-meeting.peserta.destroy');
        Route::get('formulir/logbook-mutasi', [LogbookMutasiController::class, 'index'])->name('formulir.logbook-mutasi.index');
        Route::post('formulir/logbook-mutasi', [LogbookMutasiController::class, 'store'])->name('formulir.logbook-mutasi.store');
        Route::delete('formulir/logbook-mutasi/{logbookMutasi}', [LogbookMutasiController::class, 'destroy'])->name('formulir.logbook-mutasi.destroy');
        Route::get('formulir/logbook-mutasi/{logbookMutasi}/pdf', [LogbookMutasiController::class, 'pdf'])->name('formulir.logbook-mutasi.pdf');
        Route::get('formulir/laporan-gangguan', [LaporanGangguanController::class, 'index'])->name('formulir.laporan-gangguan.index');
        Route::post('formulir/laporan-gangguan', [LaporanGangguanController::class, 'store'])->name('formulir.laporan-gangguan.store');
        Route::delete('formulir/laporan-gangguan/{laporanGangguan}', [LaporanGangguanController::class, 'destroy'])->name('formulir.laporan-gangguan.destroy');
        Route::get('formulir/laporan-gangguan/{laporanGangguan}/pdf', [LaporanGangguanController::class, 'pdf'])->name('formulir.laporan-gangguan.pdf');
        // Akses 2 — Pengusahaan (TL & Staf): rencana & realisasi pemeliharaan rutin, pengukuran air & pelumas.
        Route::get('pengusahaan/rencana-realisasi', [ScheduleController::class, 'index'])->name('pengusahaan.rencana-realisasi.index');
        Route::get('pengusahaan/rencana-realisasi/pdf', [ScheduleController::class, 'pdf'])->name('pengusahaan.rencana-realisasi.pdf');
        Route::post('pengusahaan/rencana-realisasi', [ScheduleController::class, 'store'])->name('pengusahaan.rencana-realisasi.store');
        Route::get('pengusahaan/laporan-kegiatan', [LaporanKegiatanController::class, 'index'])->name('pengusahaan.laporan-kegiatan.index');
        Route::get('pengusahaan/laporan-kegiatan/pdf', [LaporanKegiatanController::class, 'pdf'])->name('pengusahaan.laporan-kegiatan.pdf');
        Route::post('pengusahaan/laporan-kegiatan', [LaporanKegiatanController::class, 'store'])->name('pengusahaan.laporan-kegiatan.store');
        // Akses 2 — Input Logistik (TL Pemeliharaan / TL Ophar & Staf, not the Project Leader or Koordinator).
        Route::get('pengusahaan/input-logistik', [InputLogistikController::class, 'index'])->name('pengusahaan.input-logistik.index');
        Route::post('pengusahaan/input-logistik', [InputLogistikController::class, 'store'])->name('pengusahaan.input-logistik.store');
        Route::get('pengusahaan/input-logistik/pdf', [InputLogistikController::class, 'pdf'])->name('pengusahaan.input-logistik.pdf');

        // Formulir teknis (user 2026-12-03): link lama /har/pengusahaan/{formulir} diarahkan ke halaman formulirnya sekarang.
        foreach (array_keys(FormulirHubController::CONTROLLERS) as $slug) {
            Route::permanentRedirect("pengusahaan/{$slug}", in_array($slug, FormulirHubController::HAR_SLUGS, true) ? "/har/formulir-pemeliharaan/{$slug}" : "/pdm/formulir/{$slug}");
        }

        // Formulir Pemeliharaan (user 2026-12-11): the formulir of a P1–P5 pemeliharaan (Prelube … Tegangan Baterai), same records as before.
        Route::get('formulir-pemeliharaan', [FormulirHubController::class, 'harIndex'])->name('formulir-pemeliharaan.index');
        foreach (FormulirHubController::harControllers() as $slug => $controller) {
            Route::get("formulir-pemeliharaan/{$slug}", [$controller, 'index'])->name("formulir-pemeliharaan.{$slug}.index");
            Route::post("formulir-pemeliharaan/{$slug}", [$controller, 'store'])->name("formulir-pemeliharaan.{$slug}.store");
            Route::get("formulir-pemeliharaan/{$slug}/pdf", [$controller, 'pdf'])->name("formulir-pemeliharaan.{$slug}.pdf");
            Route::delete("formulir-pemeliharaan/{$slug}/{record}", [$controller, 'destroy'])->name("formulir-pemeliharaan.{$slug}.destroy")->whereNumber('record');
        }

        // Laporan Pemeriksaan P0 - P5 (user 2026-12-02): N / T on the dates of the Jadwal P0 - P5, synced to its realisasi.
        Route::get('input/p0-p5', [InspeksiP0P5Controller::class, 'index'])->name('input.p0-p5.index');
        Route::post('input/p0-p5', [InspeksiP0P5Controller::class, 'store'])->name('input.p0-p5.store');
        Route::get('input/p0-p5/pdf', [InspeksiP0P5Controller::class, 'pdf'])->name('input.p0-p5.pdf');

        Route::get('input/work-order', [WorkOrderController::class, 'index'])->name('input.work-order.index');
        Route::get('input/work-order/pdf', [WorkOrderController::class, 'pdf'])->name('input.work-order.pdf');
        Route::post('input/work-order', [WorkOrderController::class, 'store'])->name('input.work-order.store');

        Route::get('input/service-request', [ServiceRequestController::class, 'index'])->name('input.service-request.index');
        Route::get('input/service-request/pdf', [ServiceRequestController::class, 'pdf'])->name('input.service-request.pdf');
        Route::post('input/service-request', [ServiceRequestController::class, 'store'])->name('input.service-request.store');

        // Log Kegiatan (user 2026-12-23): input ini digabung ke Laporan Kegiatan Pemeliharaan; link lama diarahkan ke sana.
        Route::get('input/activity', [LaporanKegiatanController::class, 'fromLogKegiatan'])->name('input.activity.index');

        Route::get('input/attachment', [AttachmentController::class, 'index'])->name('input.attachment.index');
        Route::post('input/attachment', [AttachmentController::class, 'store'])->name('input.attachment.store');
        Route::delete('input/attachment/{attachment}', [AttachmentController::class, 'destroy'])->name('input.attachment.destroy');

        Route::get('input/instruksi-kerja', [InstruksiKerjaController::class, 'index'])->name('input.instruksi-kerja.index');
        Route::post('input/instruksi-kerja', [InstruksiKerjaController::class, 'store'])->name('input.instruksi-kerja.store');
        Route::get('input/instruksi-kerja/pdf', [InstruksiKerjaController::class, 'pdf'])->name('input.instruksi-kerja.pdf');
        Route::post('input/instruksi-kerja/pratinjau', [InstruksiKerjaController::class, 'preview'])->name('input.instruksi-kerja.preview');
        Route::delete('input/instruksi-kerja/{instruksiKerja}', [InstruksiKerjaController::class, 'destroy'])->whereNumber('instruksiKerja')->name('input.instruksi-kerja.destroy');

        // Material & Peralatan: the Koordinator lists items & stock, Harmes / Harlist check kelengkapan.
        Route::get('input/material-peralatan', [MaterialPeralatanController::class, 'index'])->name('input.material-peralatan.index');
        Route::post('input/material-peralatan', [MaterialPeralatanController::class, 'store'])->name('input.material-peralatan.store');
        Route::post('input/material-peralatan/cek', [MaterialPeralatanController::class, 'check'])->name('input.material-peralatan.check');
        Route::get('input/material-peralatan/pdf', [MaterialPeralatanController::class, 'pdf'])->name('input.material-peralatan.pdf');
        Route::delete('input/material-peralatan/{materialPeralatan}', [MaterialPeralatanController::class, 'destroy'])->whereNumber('materialPeralatan')->name('input.material-peralatan.destroy');

        // Laporan Input Data Aplikasi Online Pemeliharaan (user, 2027-01-02).
        Route::get('input/input-aplikasi', [InputAplikasiController::class, 'index'])->name('input.input-aplikasi.index');
        Route::post('input/input-aplikasi', [InputAplikasiController::class, 'store'])->name('input.input-aplikasi.store');
        Route::get('input/input-aplikasi/pdf', [InputAplikasiController::class, 'pdf'])->name('input.input-aplikasi.pdf');

        // Laporan Kondisi Abnormal dan Gangguan Pembangkit: shared with Input Operasi → Kondisi Abnormal & Gangguan.
        Route::get('input/abnormal-gangguan', [AbnormalGangguanController::class, 'index'])->name('input.abnormal-gangguan.index');
        Route::post('input/abnormal-gangguan', [AbnormalGangguanController::class, 'store'])->name('input.abnormal-gangguan.store');
        Route::post('input/abnormal-gangguan/simpan', [AbnormalGangguanController::class, 'sync'])->name('input.abnormal-gangguan.sync');
        Route::put('input/abnormal-gangguan/{kondisiAbnormal}', [AbnormalGangguanController::class, 'update'])->whereNumber('kondisiAbnormal')->name('input.abnormal-gangguan.update');
        Route::delete('input/abnormal-gangguan/{kondisiAbnormal}', [AbnormalGangguanController::class, 'destroy'])->whereNumber('kondisiAbnormal')->name('input.abnormal-gangguan.destroy');
        Route::get('input/abnormal-gangguan/pdf', [AbnormalGangguanController::class, 'pdf'])->name('input.abnormal-gangguan.pdf');

        // Tabel input bebas (App\Support\HarTabel): Rekap Laporan Gangguan.
        foreach (HarTabels::all() as $tabel) {
            Route::get("input/{$tabel->key()}", [TabelController::class, 'index'])->name("input.{$tabel->key()}.index")->defaults('tabel', $tabel->key());
            Route::post("input/{$tabel->key()}", [TabelController::class, 'store'])->name("input.{$tabel->key()}.store")->defaults('tabel', $tabel->key());
            Route::get("input/{$tabel->key()}/pdf", [TabelController::class, 'pdf'])->name("input.{$tabel->key()}.pdf")->defaults('tabel', $tabel->key());
        }

        Route::get('input/program-5s5r', [Program5s5rController::class, 'index'])->name('input.program-5s5r.index');
        Route::post('input/program-5s5r', [Program5s5rController::class, 'store'])->name('input.program-5s5r.store');
        Route::get('input/program-5s5r/pdf', [Program5s5rController::class, 'pdf'])->name('input.program-5s5r.pdf');
        Route::get('input/patrol-check-parameter', [PatrolCheckParameterController::class, 'index'])->name('input.patrol-check-parameter.index');
        Route::post('input/patrol-check-parameter', [PatrolCheckParameterController::class, 'store'])->name('input.patrol-check-parameter.store');
        Route::get('input/patrol-check-parameter/pdf', [PatrolCheckParameterController::class, 'pdf'])->name('input.patrol-check-parameter.pdf');

        Route::get('input/lembar/{lembar}', [LembarController::class, 'index'])->name('input.lembar.index')->whereIn('lembar', HarLembars::keysFor('input'));
        Route::post('input/lembar/{lembar}', [LembarController::class, 'store'])->name('input.lembar.store')->whereIn('lembar', HarLembars::keysFor('input'));
        Route::get('input/lembar/{lembar}/pdf', [LembarController::class, 'pdf'])->name('input.lembar.pdf')->whereIn('lembar', HarLembars::keysFor('input'));

        // Akses 2 — Pengusahaan (TL & Staf): hub per menu section.
        Route::get('pengusahaan/{section}', [PengusahaanController::class, 'index'])->name('pengusahaan.index')
            ->defaults('module', 'har')->whereIn('section', array_keys(PengusahaanController::SECTIONS));
        // A month not open yet is refused here (ReportPeriodLock).
        Route::middleware(EnsureReportPeriodIsOpen::class)->group(function (): void {
            Route::get('laporan', [LaporanController::class, 'index'])->name('laporan.index');
            Route::get('laporan/bulanan', [LaporanController::class, 'monthly'])->name('laporan.monthly');

            Route::get('laporan/dokumen', [DocumentController::class, 'edit'])->name('laporan.document.edit');
            Route::post('laporan/dokumen', [DocumentController::class, 'store'])->name('laporan.document.store');
            Route::post('laporan/dokumen/muat-ulang', [DocumentController::class, 'regenerate'])->name('laporan.document.regenerate');
            Route::get('laporan/dokumen/pdf', [DocumentController::class, 'pdf'])->name('laporan.document.pdf');

            Route::get('laporan/pengusahaan', [LaporanPengusahaanController::class, 'edit'])->name('laporan.pengusahaan.edit');
            Route::post('laporan/pengusahaan', [LaporanPengusahaanController::class, 'store'])->name('laporan.pengusahaan.store');
            Route::post('laporan/pengusahaan/muat-ulang', [LaporanPengusahaanController::class, 'regenerate'])->name('laporan.pengusahaan.regenerate');
            Route::get('laporan/pengusahaan/pdf', [LaporanPengusahaanController::class, 'pdf'])->name('laporan.pengusahaan.pdf');
        });

        // Template Patrol Check PEMELIHARAAN (Master Data, user 2026-12-02): item Laporan Patrol Check Pemeliharaan per mesin.
        Route::get('template-patrol-check', [PatrolCheckTemplateController::class, 'index'])->name('patrol-check-template.index');
        Route::post('template-patrol-check', [PatrolCheckTemplateController::class, 'store'])->name('patrol-check-template.store');
        Route::put('template-patrol-check/{template}', [PatrolCheckTemplateController::class, 'update'])->whereNumber('template')->name('patrol-check-template.update');
        Route::delete('template-patrol-check/{template}', [PatrolCheckTemplateController::class, 'destroy'])->whereNumber('template')->name('patrol-check-template.destroy');

        Route::get('master/{resource}', [MasterController::class, 'index'])->name('master.index');
        Route::post('master/{resource}', [MasterController::class, 'store'])->name('master.store');
        Route::put('master/{resource}/{id}', [MasterController::class, 'update'])->name('master.update');
        Route::delete('master/{resource}/{id}', [MasterController::class, 'destroy'])->name('master.destroy');
    });

/*
 * Public QR attendance of a Daily Meeting Pemeliharaan: no login (attendees may
 * come from other companies); the meeting's secret token is the only key.
 */
Route::get('hadir/{token}', [MeetingAttendanceController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{20,40}')
    ->name('har.absensi-meeting.show');
Route::post('hadir/{token}', [MeetingAttendanceController::class, 'store'])
    ->where('token', '[A-Za-z0-9]{20,40}')
    ->middleware('throttle:30,1')
    ->name('har.absensi-meeting.store');
