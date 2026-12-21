<?php

namespace App\Enums;

/**
 * The state of one broadcast message (broadcast_logs.status): waiting to be
 * sent, sent by the gateway, waiting for another try, handed to the admin to
 * paste by hand (gateway blocked / disconnected / out of retries), or pasted.
 */
enum BroadcastStatus: string
{
    case Pending = 'pending';
    case Retry = 'retry';
    case Sent = 'sent';
    case Manual = 'manual';
    case ManualDone = 'manual_done';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu dikirim',
            self::Retry => 'Dicoba ulang',
            self::Sent => 'Terkirim',
            self::Manual => 'Perlu dikirim manual',
            self::ManualDone => 'Sudah dikirim manual',
        };
    }

    /** Still to be sent by the scheduler. */
    public function isQueued(): bool
    {
        return $this === self::Pending || $this === self::Retry;
    }
}
