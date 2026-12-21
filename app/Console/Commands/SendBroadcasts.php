<?php

namespace App\Console\Commands;

use App\Services\Broadcast\BroadcastDispatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('broadcast:kirim {--tanpa-jadwal : Hanya kirim pesan yang menunggu, tanpa menyusun jadwal baru}')]
#[Description('Broadcast WhatsApp otomatis: susun pesan jadwal yang jatuh tempo lalu kirim (utama → cadangan → manual)')]
class SendBroadcasts extends Command
{
    public function handle(BroadcastDispatcher $dispatcher): int
    {
        $now = Carbon::now(config('wa_broadcast.timezone'));

        $queued = $this->option('tanpa-jadwal') ? collect() : $dispatcher->queueDue($now);
        $result = $dispatcher->process($now);

        $this->info(sprintf('Disusun %d, terkirim %d, dicoba ulang %d, manual %d.', $queued->count(), $result['sent'], $result['retry'], $result['manual']));

        return self::SUCCESS;
    }
}
