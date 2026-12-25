<?php

namespace App\Console\Commands;

use App\Services\Broadcast\BroadcastRunner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('broadcast:kirim
    {--tanpa-jadwal : Hanya kirim pesan yang menunggu, tanpa menyusun jadwal baru}
    {--dari-web : Dijalankan aplikasi sendiri, bukan penjadwal server}')]
#[Description('Broadcast WhatsApp otomatis: susun pesan jadwal yang jatuh tempo lalu kirim (utama → cadangan → manual)')]
class SendBroadcasts extends Command
{
    public function handle(BroadcastRunner $runner): int
    {
        $schedules = ! $this->option('tanpa-jadwal');

        if ($this->option('dari-web')) {
            $runner->runStarted($schedules);

            return self::SUCCESS;
        }

        $runner->beat();
        $result = $runner->run($schedules);

        $this->info($result === null
            ? 'Pengiriman lain sedang berjalan.'
            : sprintf('Disusun %d, terkirim %d, dicoba ulang %d, manual %d.', $result['queued'], $result['sent'], $result['retry'], $result['manual']));

        return self::SUCCESS;
    }
}
