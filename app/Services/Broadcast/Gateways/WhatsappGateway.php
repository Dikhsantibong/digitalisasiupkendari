<?php

namespace App\Services\Broadcast\Gateways;

/**
 * A way to put a text into a WhatsApp group or number. Fonnte today; another
 * provider (WAHA, an official API, Telegram …) is one more implementation
 * chosen in config/wa_broadcast.php — templates, schedules and logs stay.
 */
interface WhatsappGateway
{
    /** Short name stored in broadcast_logs.sent_via, e.g. "utama", "cadangan", "log". */
    public function name(): string;

    public function send(string $destination, string $message): GatewayResult;
}
