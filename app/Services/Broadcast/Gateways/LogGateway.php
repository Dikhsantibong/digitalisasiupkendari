<?php

namespace App\Services\Broadcast\Gateways;

use Illuminate\Support\Facades\Log;

/**
 * Driver "log" (the default; local & testing): writes the message to the
 * application log instead of sending it, so no real group is reached.
 */
class LogGateway implements WhatsappGateway
{
    public function name(): string
    {
        return 'log';
    }

    public function send(string $destination, string $message, ?string $image = null): GatewayResult
    {
        Log::info('[Broadcast WA — tidak dikirim, driver log] ke '.$destination, [
            'message' => $message,
            ...($image === null ? [] : ['image_bytes' => strlen($image)]),
        ]);

        return GatewayResult::sent('log-'.now()->format('YmdHis'));
    }

    public function sendPdf(string $destination, string $message, string $pdf, string $filename): GatewayResult
    {
        Log::info('[Broadcast WA — tidak dikirim, driver log] ke '.$destination, ['message' => $message, 'file' => $filename, 'pdf_bytes' => strlen($pdf)]);

        return GatewayResult::sent('log-'.now()->format('YmdHis'));
    }
}
