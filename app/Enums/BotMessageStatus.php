<?php

namespace App\Enums;

/**
 * The state of one command sent to the bot (bot_messages.status): waiting,
 * being answered by a process, answered, not answered because of a failure, or
 * refused because the number belongs to no account (or to several).
 */
enum BotMessageStatus: string
{
    case Pending = 'pending';
    case Working = 'working';
    case Answered = 'answered';
    case Failed = 'failed';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu dijawab',
            self::Working => 'Sedang disiapkan',
            self::Answered => 'Dijawab',
            self::Failed => 'Gagal dijawab',
            self::Refused => 'Nomor ditolak',
        };
    }
}
