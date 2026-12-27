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

    /**
     * @param  string|null  $image  a PNG; $message is then the text under it
     */
    public function send(string $destination, string $message, ?string $image = null): GatewayResult;

    /**
     * @param  string  $message  the text under the PDF
     */
    public function sendPdf(string $destination, string $message, string $pdf, string $filename): GatewayResult;
}
