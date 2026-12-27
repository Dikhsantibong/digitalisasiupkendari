<?php

use App\Services\Broadcast\Bot\BotRunner;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pengingat absen & jadwal (lihat App\Services\Notifications). Server: cron `php artisan schedule:run` setiap menit.
Schedule::command('notifications:send-reminders')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('notifications:prune')->dailyAt('02:00')->timezone('Asia/Makassar');

// Logbook Mutasi Harian Tim Pemeliharaan terisi & tersimpan otomatis dari input Pemeliharaan hari itu (hari ini & kemarin).
Schedule::command('har:sync-logbook-mutasi')->hourly()->timezone('Asia/Makassar')->withoutOverlapping();

// Broadcast WhatsApp otomatis ke grup (Fonnte; cadangan nomor kedua lalu kirim manual). Lihat App\Services\Broadcast.
Schedule::command('broadcast:kirim')->everyMinute()->timezone('Asia/Makassar')->withoutOverlapping(5)->runInBackground();

// Bot WhatsApp: perintah yang belum terjawab karena proses langsungnya tidak jalan. Tanpa perintah menunggu, tidak ada proses yang dibuat.
Schedule::command('bot:jawab')->everyMinute()->when(fn (): bool => BotRunner::enabled() && rescue(fn (): bool => BotRunner::hasWaiting(), false))->runInBackground();
