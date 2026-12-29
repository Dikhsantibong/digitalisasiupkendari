<?php

namespace App\Console\Commands;

use App\Services\Notifications\AttendanceReminders;
use App\Services\Notifications\CoordinatorScheduleReminders;
use App\Services\Notifications\CustomNotifications;
use App\Services\Notifications\FlmReminders;
use App\Services\Notifications\LogsheetReminders;
use App\Services\Notifications\MutasiHandoverReminders;
use App\Services\Notifications\ReportSubmissionReminders;
use App\Services\Notifications\ScheduleReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('notifications:send-reminders')]
#[Description('Kirim pengingat absen & jadwal yang jatuh tempo (dijalankan scheduler setiap 5 menit)')]
class SendReminders extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(
        AttendanceReminders $attendance,
        ScheduleReminders $schedules,
        FlmReminders $flm,
        LogsheetReminders $logsheet,
        MutasiHandoverReminders $mutasi,
        CoordinatorScheduleReminders $coordinatorSchedules,
        ReportSubmissionReminders $reports,
        CustomNotifications $own,
    ): int {
        $now = Carbon::now();
        $absen = $attendance->run($now);
        $jadwal = $schedules->run($now);
        // FLM findings still open after a few days, to Pemeliharaan (user, 2026-11-24).
        $flmOpen = $flm->run($now);
        // Every reading hour of the Logsheet Operator, to the operators on duty (user, 2026-12-11).
        $logsheetDue = $logsheet->run($now);
        // Every operator on the shift (Leader Shift since 2026-12-11, all operators since 2026-12-21): hand over the Lembar Mutasi, from 1 hour before the shift ends.
        $mutasiDue = $mutasi->run($now);
        // Koordinator: remind when monthly schedules are still uncreated.
        $koordinatorJadwal = $coordinatorSchedules->run($now);
        // Last date of the month: the reports not diajukan yet, to the Koordinator and Staf (user, 2026-12-29).
        $laporan = $reports->run($now);
        // What the Super Admin wrote and planned himself on Pengaturan Notifikasi (user, 2026-12-29).
        $buatan = $own->run($now);

        $this->info("Pengingat terkirim — absen: {$absen}, jadwal: {$jadwal}, FLM open: {$flmOpen}, logsheet: {$logsheetDue}, mutasi: {$mutasiDue}, koordinator jadwal: {$koordinatorJadwal}, laporan belum diajukan: {$laporan}, buatan sendiri: {$buatan}.");

        return self::SUCCESS;
    }
}
