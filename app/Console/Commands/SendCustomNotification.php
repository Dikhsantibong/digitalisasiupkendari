<?php

namespace App\Console\Commands;

use App\Services\Notifications\CustomNotifications;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('notifications:send-custom {notification : ID notifikasi buatan sendiri}')]
#[Description('Kirim notifikasi buatan sendiri yang ditekan "Kirim sekarang" (dijalankan aplikasi, bukan dengan tangan)')]
class SendCustomNotification extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(CustomNotifications $notifications): int
    {
        $sent = $notifications->sendQueued((int) $this->argument('notification'));
        $this->info("Notifikasi terkirim ke {$sent} akun.");

        return self::SUCCESS;
    }
}
