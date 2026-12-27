<?php

namespace App\Console\Commands;

use App\Services\Broadcast\Bot\BotRunner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bot:jawab')]
#[Description('Bot WhatsApp: jawab perintah yang menunggu')]
class AnswerBotMessages extends Command
{
    public function handle(BotRunner $runner): int
    {
        if (! BotRunner::enabled()) {
            $this->info('Bot WhatsApp tidak aktif (WA_BOT_ENABLED).');

            return self::SUCCESS;
        }

        $this->info(sprintf('Dijawab: %d.', $runner->run()));

        return self::SUCCESS;
    }
}
